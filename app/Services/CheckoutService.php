<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Integration\ErpClient;
use App\Integration\ErpRejectedException;
use App\Integration\ErpUnavailableException;
use App\Models\IntegrationLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Trader;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Checkout with the ERP as the owner of stock and invoices.
 *
 * When the ERP is connected the store never deducts stock and never invents an
 * invoice: it creates the order as pending_sync, asks the ERP, and mirrors the
 * answer. When no ERP is configured (a shop running standalone) it falls back to
 * the local order flow that already exists.
 */
final class CheckoutService
{
    /**
     * How many times a pending order is re-sent before a human is asked to look.
     * An order must never sit in "pending" forever: after this it becomes
     * needs_review and stops being retried automatically.
     */
    public const MAX_SYNC_ATTEMPTS = 8;

    public function __construct(
        private readonly OrderService $orders,
        private readonly ErpClient $erp,
        private readonly DeliveryService $delivery = new DeliveryService,
        private readonly StoreSettings $settings = new StoreSettings,
    ) {}

    /** @return array{order:Order,state:string,http:int,message:string} */
    public function place(array $payload, ?User $user = null): array
    {
        $this->assertPaymentMethodUsable((string) ($payload['payment_method'] ?? 'cash'));

        if (! config('services.erp.enabled')) {
            $order = $this->orders->create($payload, $user);

            return ['order' => $order, 'state' => 'local', 'http' => 201, 'message' => 'اتسجل الأوردر.'];
        }

        $trader = isset($payload['trader_id']) && $payload['trader_id']
            ? Trader::query()->find($payload['trader_id'])
            : null;

        // The agreed identity bridge: a logged-in store customer is the ERP customer
        // bound to their trader record. A guest has no ERP identity at all.
        if (! $trader && $user) {
            $trader = Trader::query()->where('user_id', $user->id)->first();
        }

        $paymentMethod = (string) ($payload['payment_method'] ?? 'cash');

        $lines = $this->orders->quote($payload['items'], $trader);

        if (empty($lines)) {
            throw new BusinessException('الأوردر فاضي — ضيف صنف واحد على الأقل.');
        }

        // The ERP has no walk-in customer: an order without a bound customer id would be
        // refused as "Customer not found" after the customer already paid. Either the
        // buyer already has an ERP identity, or we provision one now — before the order.
        if (! $trader?->erp_customer_id) {
            $trader = $this->bindErpCustomer($payload, $trader, $user);
        }

        foreach ($lines as $line) {
            if ((float) $line['unit_price_base'] <= 0) {
                throw new BusinessException('سعر «'.$line['product']->name.'» مش متسجل — مش هنبعت أوردر بسعر صفر.');
            }
        }

        $externalId = (string) Str::ulid();

        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);

        // Delivery is charged by the store: the ERP's order body carries product lines only,
        // so the fee is recorded here and shown to the buyer (see ADR-006).
        $quote = $this->delivery->quote($payload['shipping_zone_id'] ?? null, $subtotal);
        $this->delivery->assertMinimum($quote);

        $shipping = $quote['fee'];
        $total = round($subtotal + $shipping, 2);
        $isOccasion = (bool) ($payload['is_occasion'] ?? false);

        // Cash on delivery is not dispatched on the strength of a web form: it needs a
        // WhatsApp confirmation. An occasion order also takes a deposit.
        $needsConfirmation = $paymentMethod === 'cash' || $isOccasion;
        $depositAmount = $isOccasion ? $this->delivery->depositFor($total) : null;

        $order = DB::transaction(function () use ($payload, $lines, $externalId, $trader, $subtotal, $shipping, $total, $paymentMethod, $isOccasion, $needsConfirmation, $depositAmount) {
            $order = Order::create([
                'number' => 'TMP-'.$externalId,
                'external_id' => $externalId,
                'channel' => $payload['channel'] ?? 'online',
                'status' => 'new',
                'sync_state' => 'pending_sync',
                'trader_id' => $trader?->id,
                'customer_name' => $payload['customer_name'],
                'phone' => $payload['phone'],
                'address' => $payload['address'] ?? null,
                'shipping_zone_id' => $payload['shipping_zone_id'] ?? null,
                'subtotal' => $subtotal,
                'shipping_fee' => $shipping,
                'total' => $total,
                'payment_method' => $paymentMethod,
                'is_occasion' => $isOccasion,
                'confirmation_required' => $needsConfirmation,
                // The channel exists only when there is a number to use it on.
                'confirmation_channel' => $needsConfirmation ? $this->settings->confirmationChannel() : null,
                'confirmation_status' => $needsConfirmation ? 'pending' : 'none',
                'deposit_required' => $isOccasion,
                'deposit_percent' => $isOccasion ? DeliveryService::OCCASION_DEPOSIT_PERCENT : null,
                'deposit_amount' => $depositAmount,
                'deposit_status' => $isOccasion ? 'pending' : 'none',
                'notes' => $payload['notes'] ?? null,
            ]);

            $order->update(['number' => 'SO-'.now()->format('ymd').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)]);

            foreach ($lines as $line) {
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

            return $order->load('items');
        }, 3);

        return $this->push($order);
    }

    /**
     * Give the buyer an ERP customer identity, once.
     *
     * The phone number is the natural key, so a retry cannot create a second customer:
     * we look for a bound trader, then ask the ERP, and only then create — and a
     * duplicate answer from the ERP is adopted rather than treated as a failure.
     * Nothing is created when provisioning is off: the order is refused instead.
     */
    private function bindErpCustomer(array $payload, ?Trader $trader, ?User $user): Trader
    {
        $phone = trim((string) ($payload['phone'] ?? ''));
        $name = (string) ($payload['customer_name'] ?? '');

        if (! config('services.erp.customer_provisioning')) {
            throw new BusinessException('الأوردر ده محتاج عميل مربوط بنظام الحسابات. سجّل دخولك أو كلّمنا نربط حسابك الأول.');
        }

        if ($phone === '') {
            throw new BusinessException('محتاج رقم موبايل عشان نربط حسابك بنظام الحسابات.');
        }

        // The ERP has no duplicate-phone rule: send the same phone twice and it creates two
        // customers. Our stored Guid is the only de-duplication, so the phone row is the
        // single point of serialisation — the transaction and the unique index on
        // traders.phone mean two simultaneous guest checkouts cannot both provision.
        return DB::transaction(function () use ($phone, $name, $payload, $trader, $user) {
            $row = Trader::query()->where('phone', $phone)->lockForUpdate()->first();

            if ($row?->erp_customer_id) {
                return $row;
            }

            // The row exists before the ERP is called: whoever gets here first owns it, and
            // the second transaction waits on this row instead of creating a customer.
            $row = $row ?? Trader::create([
                'name' => $name ?: 'عميل',
                'phone' => $phone,
                'is_active' => true,
                'user_id' => $user?->id,
            ]);

            if ($trader && $trader->id !== $row->id) {
                $row->user_id = $row->user_id ?: $trader->user_id;
            }

            try {
                $customer = $this->erp->createCustomer([
                    'name' => $name ?: $row->name,
                    'phone' => $phone,
                    'credit_limit' => 0,
                    'address' => $payload['address'] ?? null,
                ], 'customer:'.sha1($phone));
            } catch (ErpUnavailableException|ErpRejectedException $e) {
                Log::warning('ERP customer provisioning failed for '.$phone.': '.$e->getMessage());

                // Loud, before anything is charged or created: no customer, no order.
                throw new BusinessException('مش قادرين نجهّز حسابك في نظام الحسابات دلوقتي — جرّب تاني بعد شوية أو كلّمنا.');
            }

            $erpCustomerId = $customer['erp_customer_id'] ?? null;

            if (! $erpCustomerId) {
                throw new BusinessException('نظام الحسابات مارجّعش رقم عميل — الأوردر ماتمّش.');
            }

            $row->erp_customer_id = $erpCustomerId;

            if ($user && ! $row->user_id) {
                $row->user_id = $user->id;
            }

            $row->save();

            return $row;
        }, 3);
    }

    /**
     * A payment method with no number behind it cannot take money, so it cannot take an
     * order either. The screen shows it as not ready; this is the server saying the same.
     */
    private function assertPaymentMethodUsable(string $method): void
    {
        if (! in_array($method, ['cash', 'vodafone_cash', 'instapay', 'credit'], true)) {
            throw new BusinessException('طريقة الدفع دي مش متاحة.');
        }

        if (in_array($method, ['vodafone_cash', 'instapay'], true)) {
            $usable = $this->settings->walletsEnabled() && $this->settings->get($method);

            if (! $usable) {
                throw new BusinessException('الدفع عند الاستلام بس دلوقتي — المحافظ مش متاحة.');
            }
        }
    }

    /** Send (or re-send) a pending order to the ERP. Safe to call twice. */
    public function push(Order $order): array
    {
        // Only an order that is still waiting may be pushed. A confirmed or rejected
        // order is never sent again, so a late retry cannot resurrect a cancelled order.
        if ($order->sync_state !== 'pending_sync') {
            return [
                'order' => $order,
                'state' => $order->sync_state,
                'http' => 200,
                'message' => 'الأوردر ده مش في انتظار المزامنة، مش هيتبعت تاني.',
            ];
        }

        $payload = $this->payload($order);

        try {
            $this->erp->reserve($order->external_id, $payload['items']);
            $result = $this->erp->createOrder($payload, $order->external_id);

            $this->log('to_erp', 'POST /v1/orders', $order->external_id, 200, true, $payload);

            $order->update([
                'sync_state' => 'confirmed',
                'status' => 'accepted',
                'erp_order_id' => $result['erp_order_id'] ?? null,
                'invoice_number' => $result['invoice']['number'] ?? null,
                'invoice_status' => $result['invoice']['status'] ?? null,
                'invoice_url' => $result['invoice']['url'] ?? null,
                'sync_attempts' => $order->sync_attempts + 1,
                'last_sync_error' => null,
                'last_sync_at' => now(),
            ]);

            return [
                'order' => $order->fresh('items'),
                'state' => 'confirmed',
                'http' => 201,
                // An order confirmation is not an invoice. The store confirms the order;
                // the ERP issues the invoice later in its own lifecycle (ADR-002), so this
                // message never names an invoice number — not even as an empty placeholder.
                'message' => 'اتأكد أوردرك رقم '.$order->number.'.',
            ];
        } catch (ErpRejectedException $rejection) {
            $this->log('to_erp', 'POST /v1/orders', $order->external_id, 422, false, $payload, $rejection->getMessage());

            // Whole order or nothing: the ERP confirms in one transaction, so a refusal
            // on any single item cancels the entire order. Nothing stays half-confirmed.
            [$state, $http, $message] = match ($rejection->reason) {
                'out_of_stock' => ['rejected_out_of_stock', 409, 'الصنف ده خلص قبل ما نأكد طلبك. مفيش حاجة اتخصمت، ونقدر نقترح بديل.'],
                'credit_limit' => ['rejected_credit', 422, 'الأوردر اتعدى حد الائتمان. محتاج تحصيل قبل أوردر جديد.'],
                default => ['failed_needs_review', 422, $rejection->getMessage()],
            };

            $order->update([
                'sync_state' => $state,
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => $rejection->getMessage(),
                'sync_attempts' => $order->sync_attempts + 1,
                'last_sync_error' => $rejection->getMessage(),
                'last_sync_at' => now(),
            ]);

            return ['order' => $order->fresh('items'), 'state' => $state, 'http' => $http, 'message' => $message];
        } catch (ErpUnavailableException $unavailable) {
            $this->log('to_erp', 'POST /v1/orders', $order->external_id, null, false, $payload, $unavailable->getMessage());

            $order->update([
                'sync_attempts' => $order->sync_attempts + 1,
                'last_sync_error' => $unavailable->getMessage(),
                'last_sync_at' => now(),
            ]);

            return [
                'order' => $order->fresh('items'),
                'state' => 'pending_sync',
                'http' => 202,
                'message' => 'استلمنا طلبك رقم '.$order->number.' — بانتظار تأكيد المخزن، وهنكلمك على واتساب. مفيش أي مبلغ اتخصم.',
            ];
        }
    }

    /**
     * Retry every pending order. Asks the ERP first, so an order the ERP already
     * accepted (but whose reply was lost) is confirmed instead of created twice.
     */
    public function syncPending(int $limit = 50): array
    {
        $confirmed = 0;
        $stillPending = 0;

        $pending = Order::query()
            ->where('sync_state', 'pending_sync')
            ->where('sync_attempts', '<', self::MAX_SYNC_ATTEMPTS)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($pending as $order) {
            $existing = null;

            try {
                $existing = $this->erp->findOrder($order->external_id);
            } catch (ErpUnavailableException) {
                $stillPending++;

                continue;
            }

            if ($existing) {
                $order->update([
                    'sync_state' => 'confirmed',
                    'status' => 'accepted',
                    'erp_order_id' => $existing['erp_order_id'] ?? null,
                    'invoice_number' => $existing['invoice']['number'] ?? null,
                    'invoice_status' => $existing['invoice']['status'] ?? null,
                    'invoice_url' => $existing['invoice']['url'] ?? null,
                    'last_sync_error' => null,
                    'last_sync_at' => now(),
                ]);
                $confirmed++;

                continue;
            }

            $result = $this->push($order);
            $result['state'] === 'confirmed' ? $confirmed++ : $stillPending++;
        }

        // Nothing waits forever. Orders that used up their attempts move to
        // needs_review: a human checks the ERP (the order may or may not exist there)
        // and decides. They are never auto-confirmed and never silently dropped.
        $stuck = Order::query()
            ->where('sync_state', 'pending_sync')
            ->where('sync_attempts', '>=', self::MAX_SYNC_ATTEMPTS)
            ->get();

        foreach ($stuck as $order) {
            $order->update([
                'sync_state' => 'needs_review',
                'last_sync_error' => trim(($order->last_sync_error ?? '').' | وقفت المحاولات — محتاج مراجعة يدوية.'),
            ]);

            $this->log('to_erp', 'sync/needs_review', (string) $order->external_id, null, false, [], 'تجاوز عدد المحاولات ('.self::MAX_SYNC_ATTEMPTS.').');
        }

        return ['confirmed' => $confirmed, 'pending' => $stillPending, 'needs_review' => $stuck->count()];
    }

    private function payload(Order $order): array
    {
        $erpIds = Product::query()
            ->whereIn('id', $order->items->pluck('product_id'))
            ->pluck('erp_product_id', 'id');

        return [
            'external_id' => $order->external_id,
            'trader_id' => $order->trader_id,
            'erp_customer_id' => $order->trader?->erp_customer_id,
            'customer' => [
                'name' => $order->customer_name,
                'phone' => $order->phone,
                'address' => $order->address,
            ],
            'payment_method' => $order->payment_method,
            'shipping' => (float) $order->shipping_fee,
            'total' => (float) $order->total,
            'items' => $order->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                // The ERP speaks its own product ids (GUIDs). Without this the adapter
                // would send the store's local id and the ERP would refuse the line.
                'erp_product_id' => $erpIds[$item->product_id] ?? null,
                'unit' => $item->unit_code,
                'quantity' => (float) $item->quantity_base,
                'unit_price' => (float) $item->unit_price_base,
                'line_total' => (float) $item->line_total,
            ])->all(),
        ];
    }

    private function log(string $direction, string $endpoint, string $key, ?int $status, bool $ok, array $payload, ?string $error = null): void
    {
        IntegrationLog::create([
            'direction' => $direction,
            'endpoint' => $endpoint,
            'idempotency_key' => $key,
            'status_code' => $status,
            'ok' => $ok,
            'error' => $error,
            'payload' => ['items' => count($payload['items'] ?? []), 'total' => $payload['total'] ?? null],
        ]);
    }
}
