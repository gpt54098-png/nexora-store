<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function summary()
    {
        // Low stock is the ERP's own field, per product: a product is low when its
        // quantity has reached the threshold that was set for that product, not a
        // number shared by the whole catalogue. Quantity 0 always counts.
        $stock = DB::table('stock')
            ->join('products', 'products.id', '=', 'stock.product_id')
            ->where('products.is_active', true)
            ->selectRaw('COUNT(*) as products')
            ->selectRaw('SUM(CASE WHEN stock.quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock')
            ->selectRaw('SUM(CASE WHEN stock.quantity > 0 AND stock.quantity <= products.low_stock_threshold THEN 1 ELSE 0 END) as low')
            ->first();

        $lowStock = DB::table('stock')
            ->join('products', 'products.id', '=', 'stock.product_id')
            ->where('products.is_active', true)
            ->whereRaw('stock.quantity <= products.low_stock_threshold')
            ->orderBy('stock.quantity')
            ->orderBy('products.name')
            ->limit(6)
            ->get([
                'products.id',
                'products.name',
                'products.sku',
                'products.base_unit',
                'products.low_stock_threshold as threshold',
                'stock.quantity',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'sku' => $row->sku,
                'base_unit' => $row->base_unit,
                'quantity' => (float) $row->quantity,
                'threshold' => (float) $row->threshold,
                'out' => (float) $row->quantity <= 0,
            ])
            ->values();

        $recentOrders = Order::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'number', 'customer_name', 'status', 'channel', 'total', 'created_at'])
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'number' => $order->number,
                'customer_name' => $order->customer_name,
                'status' => $order->status,
                'channel' => $order->channel,
                'total' => (float) $order->total,
                'created_at' => $order->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'stock' => [
                'products' => (int) $stock->products,
                'out_of_stock' => (int) $stock->out_of_stock,
                'low' => (int) $stock->low,
            ],
            'orders' => [
                'today' => Order::query()->whereDate('created_at', today())->count(),
                'new' => Order::query()->where('status', 'new')->count(),
                'revenue_today' => (float) Order::query()->whereDate('created_at', today())->where('status', '!=', 'cancelled')->sum('total'),
                'pending_sync' => Order::query()->where('sync_state', 'pending_sync')->count(),
                'needs_review' => Order::query()->where('sync_state', 'needs_review')->count(),
            ],
            'recent_orders' => $recentOrders,
            'low_stock' => $lowStock,
            'products' => Product::query()->where('is_active', true)->count(),
            'demo' => \App\Models\Setting::get('demo_mode') === '1',
        ]);
    }
}
