<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_can_order_from_the_store_without_an_account(): void
    {
        $product = Product::create(['name' => 'شيكولاتة', 'sale_mode' => 'weight', 'retail_price' => 200]);
        app(StockService::class)->setAbsolute($product, 3000, 'opening');

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'quarter', 'quantity' => 2]],
        ])
            ->assertCreated()
            ->assertJsonPath('order.total', 100)
            ->assertJsonPath('order.status', 'new');

        $this->assertSame(2500.0, app(StockService::class)->available($product->id));
    }

    public function test_the_store_refuses_an_order_bigger_than_the_stock_with_an_arabic_message(): void
    {
        $product = Product::create(['name' => 'شيكولاتة', 'sale_mode' => 'piece', 'retail_price' => 50]);
        app(StockService::class)->setAbsolute($product, 1, 'opening');

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'out_of_stock');

        $this->assertSame(1.0, app(StockService::class)->available($product->id));
    }

    public function test_the_customer_cannot_set_their_own_price(): void
    {
        $product = Product::create(['name' => 'شيكولاتة', 'sale_mode' => 'piece', 'retail_price' => 50]);
        app(StockService::class)->setAbsolute($product, 10, 'opening');

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2, 'price' => 1]],
        ])->assertCreated()->assertJsonPath('order.total', 100);
    }
}
