<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\AccountEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\Trader;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One order = one transaction. If any line cannot take its stock, the whole order
 * rolls back: no half-created orders, no stock taken for an order that failed.
 */
final class OrderService
{
    public function __construct(
        private readonly StockService $stock = new StockService,
        private readonly WhatsappNotifier $notifier = new WhatsappNotifier,
    ) {}

    public function create(array $payload, ?User $user = null): Order
    {
        $order = DB::transaction(function () use ($payload, $user) {
            $trader = isset($payload['trader_id']) && $payload['trader_id']
                ? Trader::query()->where('is_active', true)->findOrFail($payload['trader_id'])
                : null;

            if (($payload['channel'] ?? 'online') === 'wholesale' && ! $trader) {
                throw new BusinessException('أوردر الجملة لازم يكون مربوط بتاجر.');
            }

            $lines = collect($payload['items'])->map(fn (array $line) => $this->resolveLine($line, $trader));

            if ($lines->isEmpty()) {
                throw new BusinessException('الأوردر فاضي — ضيف صنف واحد على الأقل.');
            }

            $order = Order::create([
                'number' => 'TMP-'.Str::ulid(),
                'channel' => $payload['channel'] ?? 'online',
                'status' => 'new',
                'trader_id' => $trader?->id,
                'customer_name' => $payload['customer_name'],
                'phone' => $payload['phone'],
                'address' => $payload['address'] ?? null,
                'shipping_zone_id' => $payload['shipping_zone_id'] ?? null,
                'payment_method' => $payload['payment_method'] ?? 'cash',
                'is_occasion' => (bool) ($payload['is_occasion'] ?? false),
                'notes' => $payload['notes'] ?? null,
            ]);

            $order->update(['number' => 'SO-'.now()->format('ymd').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)]);

            // Stable lock order across products keeps two concurrent orders from deadlocking.
            foreach ($lines->sortBy('product.id')->values() as $line) {
                $this->stock->take(
                    $line['product'],
                    $line['quantity_base'],
                    'sale',
                    $order->number,
                    null,
                    $user?->id,
                );

                $order->items()->create([
                    'product_id' => $line['product']->id,
                    'name_snapshot' => $line['product']->name,
                    'unit_code' => $line['unit_code'],
                    'quantity_base' => $line['quantity_base'],
                    'unit_price_base' => $line['unit_price_base'],
                    'line_total' => $line['line_total'],
                    'meta' => ['unit_label' => $line['label'], 'unit_price' => $line['unit_price']],
                ]);
            }

            $subtotal = round((float) $order->items()->sum('line_total'), 2);
            $shipping = $this->shippingFee($payload, $subtotal);

            // The same delivery rules as the ERP path: the area's minimum is a real refusal,
            // and a cash order is not dispatched without a WhatsApp confirmation.
            $quote = app(DeliveryService::class)->quote($payload['shipping_zone_id'] ?? null, $subtotal);
            app(DeliveryService::class)->assertMinimum($quote);

            $needsConfirmation = ($payload['payment_method'] ?? 'cash') === 'cash' || (bool) ($payload['is_occasion'] ?? false);
            $order->update([
                'confirmation_required' => $needsConfirmation,
                'confirmation_channel' => $needsConfirmation ? app(StoreSettings::class)->confirmationChannel() : null,
                'confirmation_status' => $needsConfirmation ? 'pending' : 'none',
            ]);
            $discount = round((float) ($payload['discount'] ?? 0), 2);
            $total = round($subtotal + $shipping - $discount, 2);

            if ($total < 0) {
                throw new BusinessException('الخصم أكبر من قيمة الأوردر.');
            }

            $order->update([
                'subtotal' => $subtotal,
                'shipping_fee' => $shipping,
                'discount' => $discount,
                'total' => $total,
            ]);

            if ((bool) ($payload['is_occasion'] ?? false)) {
                $order->update([
                    'deposit_required' => true,
                    'deposit_percent' => DeliveryService::OCCASION_DEPOSIT_PERCENT,
                    'deposit_amount' => app(DeliveryService::class)->depositFor($total),
                    'deposit_status' => 'pending',
                ]);
            }

            if ($order->payment_method === 'credit' && $trader) {
                $this->assertCredit($trader, $total);

                AccountEntry::create([
                    'trader_id' => $trader->id,
                    'type' => 'invoice',
                    'entry_date' => now()->toDateString(),
                    'debit' => $total,
                    'order_number' => $order->number,
                    'note' => 'أوردر جملة',
                ]);
            }

            return $order->load('items');
        }, 3);

        $this->notifier->orderCreated($order);

        return $order;
    }

    public function updateStatus(Order $order, string $status, ?User $user = null): Order
    {
        if (! in_array($status, Order::STATUSES, true)) {
            throw new BusinessException('حالة الأوردر غير معروفة.');
        }

        if ($status === 'cancelled') {
            return $this->cancel($order, null, $user);
        }

        $updated = DB::transaction(function () use ($order, $status) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canMoveTo($status)) {
                throw new BusinessException(sprintf(
                    'مش مسموح تنقل الأوردر من «%s» إلى «%s».',
                    Order::LABELS[$locked->status] ?? $locked->status,
                    Order::LABELS[$status] ?? $status,
                ));
            }

            $locked->update(['status' => $status]);

            return $locked;
        }, 3);

        $this->notifier->statusChanged($updated);

        return $updated;
    }

    /**
     * Cancel returns every unit to stock exactly once. Calling it twice is safe:
     * the second call sees stock_returned_at and does nothing.
     */
    public function cancel(Order $order, ?string $reason = null, ?User $user = null): Order
    {
        $cancelled = DB::transaction(function () use ($order, $reason, $user) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'cancelled' && $locked->stock_returned_at) {
                return $locked;
            }

            if ($locked->status === 'delivered') {
                throw new BusinessException('مش ممكن تلغي أوردر تم تسليمه. اعمل مرتجع بدل كده.');
            }

            foreach ($locked->items()->with('product')->get() as $item) {
                if ($item->product) {
                    $this->stock->restore(
                        $item->product,
                        (float) $item->quantity_base,
                        'cancel_return',
                        $locked->number,
                        'إلغاء أوردر',
                        $user?->id,
                    );
                }
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'stock_returned_at' => now(),
                'cancel_reason' => $reason,
            ]);

            if ($locked->payment_method === 'credit' && $locked->trader_id) {
                AccountEntry::create([
                    'trader_id' => $locked->trader_id,
                    'type' => 'return',
                    'entry_date' => now()->toDateString(),
                    'credit' => (float) $locked->total,
                    'order_number' => $locked->number,
                    'note' => 'إلغاء أوردر جملة',
                ]);
            }

            return $locked;
        }, 3);

        $this->notifier->statusChanged($cancelled);

        return $cancelled;
    }

    /**
     * Price a basket without creating anything: used by the checkout to build the
     * ERP payload with prices the store computed, before any network call.
     */
    public function quote(array $items, ?Trader $trader = null): array
    {
        return collect($items)->map(fn (array $line) => $this->resolveLine($line, $trader))->all();
    }

    private function resolveLine(array $line, ?Trader $trader): array
    {
        $product = Product::query()->where('is_active', true)->find($line['product_id'] ?? null);

        if (! $product) {
            throw new BusinessException('الصنف المطلوب غير موجود أو موقوف.');
        }

        $resolved = PriceResolver::resolve(
            $product,
            (string) ($line['unit'] ?? ($product->sale_mode === 'weight' ? 'kilo' : 'piece')),
            (float) ($line['quantity'] ?? 0),
            $trader,
        );

        return ['product' => $product] + $resolved;
    }

    private function shippingFee(array $payload, float $subtotal): float
    {
        $zone = isset($payload['shipping_zone_id']) && $payload['shipping_zone_id']
            ? ShippingZone::query()->where('is_active', true)->find($payload['shipping_zone_id'])
            : null;

        if (! $zone) {
            return 0.0;
        }

        if ($zone->free_over !== null && $subtotal >= $zone->free_over) {
            return 0.0;
        }

        return round((float) $zone->fee, 2);
    }

    private function assertCredit(Trader $trader, float $total): void
    {
        if ($trader->credit_limit <= 0) {
            return;
        }

        $after = round($trader->balance() + $total, 2);

        if ($after > $trader->credit_limit) {
            throw new BusinessException(sprintf(
                'حد الائتمان للتاجر «%s» هو %s، والمستحق بعد الأوردر هيبقى %s. لازم تحصيل قبل أوردر جديد.',
                $trader->name,
                \App\Support\Arabic::money($trader->credit_limit),
                \App\Support\Arabic::money($after),
            ));
        }
    }
}
