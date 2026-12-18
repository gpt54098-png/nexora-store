<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\Trader;
use App\Services\OrderService;
use App\Services\PriceResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * حساب التاجر: يدخل بحسابه، يشوف سعره هو (مش سعر العميل)، أوردراته، وكشف حسابه.
 * كل رقم هنا محسوب على السيرفر من trader_prices أو سعر الجملة.
 */
class TraderPortalController extends Controller
{
    private function trader(Request $request): Trader
    {
        $trader = $request->user()->trader;

        abort_unless($trader && $trader->is_active, 403, 'الحساب ده مش مربوط بتاجر شغال.');

        return $trader;
    }

    public function me(Request $request)
    {
        $trader = $this->trader($request);

        return response()->json([
            'trader' => [
                'id' => $trader->id,
                'name' => $trader->name,
                'company_name' => $trader->company_name,
                'phone' => $trader->phone,
                'credit_limit' => $trader->credit_limit,
                'balance' => $trader->balance(),
                'available_credit' => $trader->availableCredit(),
            ],
        ]);
    }

    public function products(Request $request)
    {
        $trader = $this->trader($request);

        $products = Product::query()
            ->with('stock')
            ->where('is_active', true)
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            })
            ->orderBy('name')
            ->paginate($request->integer('per_page', 24));

        $ownPrices = $trader->prices()->get()->keyBy('product_id');

        $products->getCollection()->transform(function (Product $product) use ($trader, $ownPrices) {
            $own = $ownPrices->get($product->id);
            // Say where the price came from: a price agreed with this trader, or the shop's wholesale price.
            $priceSource = $own?->price !== null
                ? 'trader'
                : ($product->wholesale_price !== null ? 'wholesale' : 'retail');

            $unit = $product->sale_mode === 'weight' ? 'kilo' : 'piece';
            $available = (float) ($product->stock?->quantity ?? 0);

            $price = null;
            try {
                $price = PriceResolver::resolve($product, $unit, 1, $trader)['unit_price'];
            } catch (\Throwable) {
                $price = null;
            }

            $carton = null;
            if ($product->carton_quantity && ($product->carton_price || $trader->prices->firstWhere('product_id', $product->id)?->carton_price)) {
                try {
                    $carton = PriceResolver::resolve($product, 'carton', 1, $trader)['unit_price'];
                } catch (\Throwable) {
                    $carton = null;
                }
            }

            return [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'image_path' => $product->image_path,
                'sale_mode' => $product->sale_mode,
                'base_unit' => $product->base_unit,
                'unit' => $unit,
                'unit_label' => $product->sale_mode === 'weight' ? 'كيلو' : 'قطعة',
                'my_price' => $price,
                'price_source' => $priceSource,
                'carton_price' => $available <= 0 ? null : $carton,
                'available' => $available,
                'is_out' => $available <= 0,
            ];
        });

        return response()->json($products);
    }

    public function orders(Request $request)
    {
        $trader = $this->trader($request);

        return response()->json(
            Order::query()
                ->with('items')
                ->where('trader_id', $trader->id)
                ->latest('id')
                ->paginate(20)
        );
    }

    public function statement(Request $request)
    {
        $trader = $this->trader($request);
        $running = (float) $trader->opening_balance;

        $lines = $trader->entries()->orderBy('entry_date')->orderBy('id')->get()
            ->map(function (AccountEntry $entry) use (&$running) {
                $running = round($running + (float) $entry->debit - (float) $entry->credit, 2);

                return [
                    'date' => $entry->entry_date->toDateString(),
                    'type' => $entry->type,
                    'debit' => $entry->debit,
                    'credit' => $entry->credit,
                    'balance' => $running,
                    'order_number' => $entry->order_number,
                    'note' => $entry->note,
                ];
            });

        return response()->json([
            'opening_balance' => (float) $trader->opening_balance,
            'balance' => $trader->balance(),
            'available_credit' => $trader->availableCredit(),
            'lines' => $lines,
        ]);
    }

    public function order(Request $request, OrderService $orders)
    {
        $trader = $this->trader($request);

        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', Rule::in(['cash', 'wallet', 'credit'])],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit' => ['required', Rule::in(['kilo', 'half', 'quarter', 'gram', 'piece', 'box', 'carton'])],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:10000'],
        ]);

        // The trader can never pick another trader, another channel or a price.
        $data['channel'] = 'wholesale';
        $data['trader_id'] = $trader->id;
        $data['customer_name'] = ($data['customer_name'] ?? null) ?: $trader->name;
        $data['phone'] = ($data['phone'] ?? null) ?: $trader->phone;
        $data['payment_method'] = $data['payment_method'] ?? 'credit';

        $order = $orders->create($data, $request->user());

        return response()->json([
            'order' => [
                'number' => $order->number,
                'total' => $order->total,
                'status' => $order->status,
            ],
        ], 201);
    }
}
