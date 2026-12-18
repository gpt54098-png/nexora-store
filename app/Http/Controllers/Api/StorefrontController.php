<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\CheckoutService;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The public storefront. No login: a customer browses and orders.
 *
 * Prices and availability come from the same stock table the shop uses, so what
 * the page shows is what is really there. The unit prices are computed here, not
 * in the browser.
 */
class StorefrontController extends Controller
{
    public function categories()
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['products as products_count' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'image_path']);

        return response()->json(['categories' => $categories]);
    }

    public function products(Request $request)
    {
        $products = Product::query()
            ->with('stock')
            ->where('is_active', true)
            ->when($request->filled('category_id'), fn ($query) => $query->where('category_id', $request->integer('category_id')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 24));

        $products->getCollection()->transform(fn (Product $product) => $this->present($product));

        return response()->json($products);
    }

    public function show(Product $product)
    {
        abort_unless($product->is_active, 404);

        return response()->json(['product' => $this->present($product, true)]);
    }

    /** A customer places an order from the store. Same engine as the dashboard. */
    /**
     * The shop's own contact details. Anything unset comes back null and the storefront
     * renders no line at all — never a placeholder number.
     */
    public function settings()
    {
        return response()->json([
            'store' => [
                'phone' => config('store.phone') ?: null,
                'whatsapp' => config('store.whatsapp') ?: null,
                'hours' => config('store.hours') ?: null,
            ],
            'payments' => [
                'wallets_enabled' => (bool) config('services.payments.wallets_enabled'),
                'vodafone_cash' => config('services.payments.vodafone_cash') ?: null,
                'instapay' => config('services.payments.instapay') ?: null,
            ],
        ]);
    }

    /**
     * The delivery table the buyer sees before committing: every area with its fee, its
     * free-delivery threshold, its minimum order and its delivery window.
     */
    public function deliveryZones()
    {
        $zones = \App\Models\ShippingZone::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($zone) => [
                'id' => $zone->id,
                'name' => $zone->name,
                'fee' => (float) $zone->fee,
                'free_over' => $zone->free_over !== null ? (float) $zone->free_over : null,
                'min_order' => (float) $zone->min_order,
                'delivery_time' => $zone->delivery_time,
            ]);

        return response()->json(['zones' => $zones]);
    }

    /**
     * Payment methods as they really are. A method with no number behind it is returned
     * with `available: false` and its number as null — the screen shows it as not ready
     * instead of hiding it.
     */
    public function paymentMethods()
    {
        $methods = [
            ['key' => 'cash', 'label' => 'الدفع عند الاستلام', 'number' => null, 'available' => true],
        ];

        // The wallets exist only when they are switched on AND have a number. A method the
        // buyer cannot use is not shown at all: it reads as something missing on a checkout.
        if (config('services.payments.wallets_enabled')) {
            foreach (['vodafone_cash' => 'فودافون كاش', 'instapay' => 'إنستاباي'] as $key => $label) {
                $number = config('services.payments.'.$key);

                $methods[] = [
                    'key' => $key,
                    'label' => $label,
                    'number' => $number ?: null,
                    'available' => (bool) $number,
                ];
            }
        }

        return response()->json(['methods' => $methods]);
    }

    public function order(Request $request, CheckoutService $checkout)
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', Rule::in(['cash', 'vodafone_cash', 'instapay'])],
            'is_occasion' => ['nullable', 'boolean'],
            'shipping_zone_id' => ['nullable', 'integer', 'exists:shipping_zones,id'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit' => ['required', Rule::in(['kilo', 'half', 'quarter', 'gram', 'piece', 'box'])],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:500'],
        ]);

        $data['channel'] = 'online';
        $data['payment_method'] = $data['payment_method'] ?? 'cash';

        $result = $checkout->place($data, $request->user());

        return response()->json([
            'message' => $result['message'],
            'sync_state' => $result['state'],
            'order' => [
                'number' => $result['order']->number,
                'external_id' => $result['order']->external_id,
                'total' => $result['order']->total,
                'status' => $result['order']->status,
                'sync_state' => $result['order']->sync_state,
                'confirmation' => [
                    'required' => (bool) $result['order']->confirmation_required,
                    'channel' => $result['order']->confirmation_channel,
                    'status' => $result['order']->confirmation_status,
                ],
                // A deposit that cannot be collected online is an arrangement, not a payment
                // step: the percent is shown, the amount is not, because it is not payable now.
                'deposit' => $result['order']->deposit_required ? [
                    'percent' => $result['order']->deposit_percent,
                    'status' => $result['order']->deposit_status,
                    'arrangement' => 'whatsapp',
                ] : null,
                'invoice' => $result['order']->invoice_number ? [
                    'number' => $result['order']->invoice_number,
                    'status' => $result['order']->invoice_status,
                    'url' => $result['order']->invoice_url,
                ] : null,
                'items' => $result['order']->items->map(fn ($item) => [
                    'name' => $item->name_snapshot,
                    'quantity_base' => $item->quantity_base,
                    'line_total' => $item->line_total,
                ]),
            ],
        ], $result['http']);
    }

    /** متابعة الطلب للعميل برقم الأوردر ورقم الموبايل، ومعاه الفاتورة لو الـERP أصدرها. */
    public function track(Request $request, string $number)
    {
        $order = \App\Models\Order::query()
            ->with('items')
            ->where('number', $number)
            ->where('phone', $request->string('phone'))
            ->first();

        abort_if(! $order, 404, 'مفيش أوردر بالرقم ده على الموبايل ده.');

        return response()->json([
            'order' => [
                'number' => $order->number,
                'status' => $order->status,
                'sync_state' => $order->sync_state,
                'total' => (float) $order->total,
                'placed_at' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->name_snapshot,
                    'quantity_base' => (float) $item->quantity_base,
                    'line_total' => (float) $item->line_total,
                ]),
                'confirmation' => [
                    'required' => (bool) $order->confirmation_required,
                    'channel' => $order->confirmation_channel,
                    'status' => $order->confirmation_status,
                ],
                'deposit' => $order->deposit_required ? [
                    'percent' => $order->deposit_percent,
                    'status' => $order->deposit_status,
                    'arrangement' => 'whatsapp',
                ] : null,
                'invoice' => $order->invoice_number ? [
                    'number' => $order->invoice_number,
                    'status' => $order->invoice_status,
                    'url' => $order->invoice_url,
                ] : null,
            ],
        ]);
    }

    private function present(Product $product, bool $withOptions = false): array
    {
        $available = (float) ($product->stock?->quantity ?? 0);

        $payload = [
            'id' => $product->id,
            'name' => $product->name,
            'category_id' => $product->category_id,
            'brand' => $product->brand,
            'image_path' => $product->image_path,
            // main photo first, then any extra angles the client uploads
            'images' => array_values(array_filter(array_merge(
                [$product->image_path],
                $product->gallery ?? [],
            ))),
            // What the customer is buying: a kilo, a piece, or a box of N pieces.
            'package_label' => $this->packageLabel($product),
            'weight_grams' => $product->weight_grams === null ? null : (int) $product->weight_grams,
            'box' => $product->box_quantity ? [
                'quantity' => (float) $product->box_quantity,
                'price' => $product->box_price === null ? null : (float) $product->box_price,
            ] : null,
            'carton' => $product->carton_quantity ? [
                'quantity' => (float) $product->carton_quantity,
                'price' => $product->carton_price === null ? null : (float) $product->carton_price,
            ] : null,
            'sale_mode' => $product->sale_mode,
            'base_unit' => $product->base_unit,
            'retail_price' => $product->retail_price,
            'available' => $available,
            'is_out' => $available <= 0,
            'description' => $product->description,
        ];

        if ($withOptions) {
            $payload['options'] = $this->options($product);
        }

        return $payload;
    }

    private function packageLabel(Product $product): string
    {
        if ($product->sale_mode === 'weight') {
            return 'بالكيلو';
        }

        $inside = (float) ($product->box_quantity ?? 0);

        return $inside > 1 ? 'علبة '.$this->number($inside).' قطعة' : 'قطعة';
    }

    /** 250 stays 250 — only decimal zeros are trimmed (250.00 → 250, not 25). */
    private function number(float $value): string
    {
        return $this->arabicDigits(rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'));
    }

    /** Labels the customer reads carry Arabic-Indic digits, same as the front end. */
    private function arabicDigits(string $value): string
    {
        return str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            $value,
        );
    }

    /** ربع / نص / كيلو / وزن حر — كل سعر محسوب على السيرفر. */
    private function options(Product $product): array
    {
        $options = [];

        if ($product->sale_mode === 'weight') {
            foreach (['quarter' => 0.25, 'half' => 0.5, 'kilo' => 1.0] as $unit => $kilos) {
                $options[] = [
                    'unit' => $unit,
                    'label' => ['quarter' => 'ربع كيلو', 'half' => 'نص كيلو', 'kilo' => 'كيلو'][$unit],
                    'quantity' => $kilos,
                    'price' => $product->retail_price === null ? null : round($product->retail_price * $kilos, 2),
                ];
            }

            $options[] = ['unit' => 'gram', 'label' => 'وزن حر (للجرام)', 'quantity' => null, 'price' => $product->retail_price === null ? null : round($product->retail_price / 1000, 4)];
        } else {
            $options[] = ['unit' => 'piece', 'label' => 'قطعة', 'quantity' => 1, 'price' => $product->retail_price];
        }

        if ($product->box_quantity && $product->box_price !== null) {
            // "بوكس" alone says nothing; the customer needs to know what is inside.
            $inside = (float) $product->box_quantity;
            $label = 'علبة '.$this->number($inside).($product->sale_mode === 'weight' ? ' جرام' : ' قطعة');

            $options[] = ['unit' => 'box', 'label' => $label, 'quantity' => $inside, 'price' => $product->box_price];
        }

        return $options;
    }
}
