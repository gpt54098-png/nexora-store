<?php

namespace Tests\Feature;

use App\Exceptions\BusinessException;
use App\Exceptions\OutOfStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMove;
use App\Services\OrderService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_product_starts_with_an_empty_stock_row_and_no_invented_numbers(): void
    {
        $product = Product::create(['name' => 'صنف تجريبي', 'sale_mode' => 'piece']);

        $this->assertSame(0.0, app(StockService::class)->available($product->id));
        $this->assertNull($product->retail_price);
        $this->assertSame(0, StockMove::count());
    }

    public function test_order_takes_stock_and_cancel_returns_it_with_a_movement_log(): void
    {
        $product = Product::create(['name' => 'صنف تجريبي', 'sale_mode' => 'piece', 'retail_price' => 25]);
        $stock = app(StockService::class);
        $stock->setAbsolute($product, 10, 'opening');

        $order = app(OrderService::class)->create([
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ]);

        $this->assertSame(7.0, $stock->available($product->id));
        $this->assertSame(75.0, (float) $order->total);
        $this->assertSame('sale', StockMove::latest('id')->first()->reason);
        $this->assertSame($order->number, StockMove::latest('id')->first()->order_number);

        app(OrderService::class)->cancel($order, 'العميل غيّر رأيه');

        $this->assertSame(10.0, $stock->available($product->id));
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancel_return', StockMove::latest('id')->first()->reason);
        $this->assertSame($order->number, StockMove::latest('id')->first()->order_number);

        // Cancelling twice must not return the stock twice.
        app(OrderService::class)->cancel($order->fresh());
        $this->assertSame(10.0, $stock->available($product->id));
        $this->assertSame(2, StockMove::where('order_number', $order->number)->count(), 'خصم واحد + إرجاع واحد');
    }

    public function test_an_order_rolls_back_completely_when_one_line_is_out_of_stock(): void
    {
        $a = Product::create(['name' => 'صنف أ', 'sale_mode' => 'piece', 'retail_price' => 10]);
        $b = Product::create(['name' => 'صنف ب', 'sale_mode' => 'piece', 'retail_price' => 10]);
        $stock = app(StockService::class);
        $stock->setAbsolute($a, 5, 'opening');
        $stock->setAbsolute($b, 1, 'opening');

        try {
            app(OrderService::class)->create([
                'customer_name' => 'عميل تجريبي',
                'phone' => '01000000000',
                'items' => [
                    ['product_id' => $a->id, 'unit' => 'piece', 'quantity' => 2],
                    ['product_id' => $b->id, 'unit' => 'piece', 'quantity' => 4],
                ],
            ]);
            $this->fail('الأوردر كان لازم يترفض');
        } catch (OutOfStockException $e) {
            $this->assertStringContainsString('صنف ب', $e->getMessage());
        }

        $this->assertSame(0, Order::count(), 'مفيش أوردر اتحفظ');
        $this->assertSame(5.0, $stock->available($a->id), 'مخزون الصنف أ رجع زي ما كان');
        $this->assertSame(1.0, $stock->available($b->id));
    }

    public function test_weight_is_priced_on_the_server_and_stored_in_grams(): void
    {
        $product = Product::create([
            'name' => 'شيكولاتة تجريبية',
            'sale_mode' => 'weight',
            'retail_price' => 200, // per kilo
        ]);
        $stock = app(StockService::class);
        $stock->setAbsolute($product, 5000, 'opening'); // 5 kg in grams

        $order = app(OrderService::class)->create([
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'quarter', 'quantity' => 2]],
        ]);

        $this->assertSame(4500.0, $stock->available($product->id)); // 2 × 250g
        $this->assertSame(100.0, (float) $order->total);            // 2 × 50
        $this->assertSame('quarter', $order->items->first()->unit_code);
        $this->assertSame(500.0, (float) $order->items->first()->quantity_base);
    }

    public function test_a_product_without_a_price_is_refused_instead_of_selling_at_zero(): void
    {
        $product = Product::create(['name' => 'صنف بدون سعر', 'sale_mode' => 'piece']);
        app(StockService::class)->setAbsolute($product, 5, 'opening');

        $this->expectException(BusinessException::class);

        app(OrderService::class)->create([
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 1]],
        ]);
    }

    public function test_a_credit_order_over_the_limit_is_refused(): void
    {
        $trader = \App\Models\Trader::create([
            'name' => 'تاجر تجريبي', 'phone' => '01111111111', 'credit_limit' => 100,
        ]);
        $product = Product::create(['name' => 'صنف جملة', 'sale_mode' => 'piece', 'retail_price' => 60, 'wholesale_price' => 50]);
        app(StockService::class)->setAbsolute($product, 10, 'opening');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('حد الائتمان');

        app(OrderService::class)->create([
            'channel' => 'wholesale',
            'trader_id' => $trader->id,
            'payment_method' => 'credit',
            'customer_name' => $trader->name,
            'phone' => $trader->phone,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ]);
    }

    public function test_status_moves_only_forward_along_the_flow(): void
    {
        $product = Product::create(['name' => 'صنف تجريبي', 'sale_mode' => 'piece', 'retail_price' => 10]);
        app(StockService::class)->setAbsolute($product, 5, 'opening');

        $order = app(OrderService::class)->create([
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 1]],
        ]);

        $service = app(OrderService::class);
        $service->updateStatus($order, 'accepted');
        $service->updateStatus($order->fresh(), 'preparing');

        $this->expectException(BusinessException::class);
        $service->updateStatus($order->fresh(), 'delivered'); // skip خطوة
    }
}
