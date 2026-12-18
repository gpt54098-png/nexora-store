<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function act(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'owner']));
    }

    public function test_low_stock_uses_each_products_own_threshold_not_a_shared_number(): void
    {
        // Threshold 10, eight left: low by its own rule.
        $tight = Product::create(['name' => 'صنف حد التنبيه ١٠', 'sale_mode' => 'piece', 'retail_price' => 20, 'low_stock_threshold' => 10]);
        // Threshold 1, eight left: not low, even though it is below ten.
        $roomy = Product::create(['name' => 'صنف حد التنبيه ١', 'sale_mode' => 'piece', 'retail_price' => 20, 'low_stock_threshold' => 1]);
        // Threshold 0 and empty: out of stock, so it still shows.
        $empty = Product::create(['name' => 'صنف خلص', 'sale_mode' => 'piece', 'retail_price' => 20]);

        $stock = app(StockService::class);
        $stock->setAbsolute($tight, 8, 'opening');
        $stock->setAbsolute($roomy, 8, 'opening');
        $stock->setAbsolute($empty, 0, 'opening');

        $this->act();
        $response = $this->getJson('/api/dashboard')->assertOk();

        $names = collect($response->json('low_stock'))->pluck('name')->all();
        $this->assertContains('صنف حد التنبيه ١٠', $names);
        $this->assertContains('صنف خلص', $names);
        $this->assertNotContains('صنف حد التنبيه ١', $names, 'صنف فوق حد التنبيه بتاعه مش قرب يخلص');

        $this->assertSame(1, $response->json('stock.low'));
        $this->assertSame(1, $response->json('stock.out_of_stock'));

        $row = collect($response->json('low_stock'))->firstWhere('name', 'صنف حد التنبيه ١٠');
        $this->assertSame(8.0, $row['quantity']);
        $this->assertSame(10.0, $row['threshold']);
        $this->assertFalse($row['out']);
    }

    public function test_recent_orders_lists_newest_first_with_status_and_total(): void
    {
        $product = Product::create(['name' => 'صنف تجريبي', 'sale_mode' => 'piece', 'retail_price' => 30]);
        app(StockService::class)->setAbsolute($product, 20, 'opening');

        $older = Order::create([
            'number' => 'NX-OLD-1', 'channel' => 'online', 'status' => 'delivered',
            'customer_name' => 'عميل قديم', 'phone' => '01000000001', 'total' => 60,
        ]);
        $older->forceFill(['created_at' => now()->subDay()])->save();

        $newer = Order::create([
            'number' => 'NX-NEW-1', 'channel' => 'online', 'status' => 'new',
            'customer_name' => 'عميل جديد', 'phone' => '01000000002', 'total' => 30,
        ]);

        $this->act();
        $response = $this->getJson('/api/dashboard')->assertOk();

        $orders = $response->json('recent_orders');
        $this->assertSame('NX-NEW-1', $orders[0]['number']);
        $this->assertSame('new', $orders[0]['status']);
        $this->assertSame(30.0, $orders[0]['total']);
        $this->assertSame('عميل جديد', $orders[0]['customer_name']);
        $this->assertSame('NX-OLD-1', $orders[1]['number']);
        $this->assertSame('delivered', $orders[1]['status']);
        $this->assertSame(60.0, $orders[1]['total']);
        $this->assertSame($newer->id, $orders[0]['id']);
    }

    public function test_the_panels_stay_empty_on_a_fresh_install(): void
    {
        $this->act();
        $response = $this->getJson('/api/dashboard')->assertOk();

        $this->assertSame([], $response->json('recent_orders'));
        $this->assertSame([], $response->json('low_stock'));
    }
}
