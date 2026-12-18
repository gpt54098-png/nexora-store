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
        $stock = DB::table('stock')->selectRaw('COUNT(*) as products, SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock, SUM(CASE WHEN quantity > 0 AND quantity <= 5 THEN 1 ELSE 0 END) as low')->first();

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
            'products' => Product::query()->where('is_active', true)->count(),
            'demo' => \App\Models\Setting::get('demo_mode') === '1',
        ]);
    }
}
