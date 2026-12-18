<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\PriceResolver;
use Illuminate\Http\Request;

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
                $query->where('name', 'like', $term);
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

    private function present(Product $product, bool $withOptions = false): array
    {
        $available = (float) ($product->stock?->quantity ?? 0);

        $payload = [
            'id' => $product->id,
            'name' => $product->name,
            'category_id' => $product->category_id,
            'image_path' => $product->image_path,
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

            $options[] = ['unit' => 'gram', 'label' => 'وزن حر (جرام)', 'quantity' => null, 'price' => $product->retail_price === null ? null : round($product->retail_price / 1000, 4)];
        } else {
            $options[] = ['unit' => 'piece', 'label' => 'قطعة', 'quantity' => 1, 'price' => $product->retail_price];
        }

        if ($product->box_quantity && $product->box_price !== null) {
            $options[] = ['unit' => 'box', 'label' => 'بوكس', 'quantity' => $product->box_quantity, 'price' => $product->box_price];
        }

        return $options;
    }
}
