<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMove;
use App\Services\StockService;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    /** The stock table: every product with its quantity, straight from the stock row. */
    public function index(Request $request)
    {
        $products = Product::query()
            ->with(['stock', 'category'])
            ->where('is_active', true)
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where('name', 'like', $term);
            })
            ->when($request->boolean('low_only'), function ($query) {
                $query->whereHas('stock', fn ($stock) => $stock->whereColumn('quantity', '<=', 'products.low_stock_threshold'));
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'category' => $product->category?->name,
                'sale_mode' => $product->sale_mode,
                'base_unit' => $product->base_unit,
                'quantity' => (float) ($product->stock?->quantity ?? 0),
                'low_stock_threshold' => (float) $product->low_stock_threshold,
                'retail_price' => $product->retail_price,
                'wholesale_price' => $product->wholesale_price,
                'is_low' => $product->stock !== null
                    && (float) $product->stock->quantity <= (float) $product->low_stock_threshold,
            ]);

        return response()->json([
            'items' => $products,
            'summary' => [
                'products' => $products->count(),
                'out' => $products->where('quantity', '<=', 0)->count(),
                'low' => $products->filter(fn ($row) => $row['is_low'] && $row['quantity'] > 0)->count(),
            ],
        ]);
    }

    /** Set stock to an exact number (opening balance or a stock count). */
    public function set(Request $request, Product $product)
    {
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'in:opening,adjustment,purchase,damaged'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $quantity = $this->stock->setAbsolute(
            $product,
            (float) $data['quantity'],
            $data['reason'] ?? 'adjustment',
            $request->user()?->id,
            $data['note'] ?? null,
        );

        return response()->json(['product_id' => $product->id, 'quantity' => $quantity]);
    }

    public function moves(Request $request)
    {
        $moves = StockMove::query()
            ->with('product:id,name,base_unit')
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->integer('product_id')))
            ->when($request->filled('order_number'), fn ($query) => $query->where('order_number', $request->string('order_number')))
            ->latest('id')
            ->paginate($request->integer('per_page', 50));

        return response()->json($moves);
    }
}
