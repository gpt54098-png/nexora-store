<?php

namespace Tests\Feature\Integration;

use App\Integration\ErpClient;
use App\Integration\Http\HttpErpClient;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\Trader;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\DeliveryZonesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * الشحن بيسافر للـERP في حقله (`shipping`)، مش مدسوس في سعر سطر ولا مسيبه بره.
 * اللي العميل بيشوفه = اللي الـERP بيخزنه = اللي الفاتورة بتقوله.
 */
class ShippingPayloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.erp.enabled', true);
        config()->set('services.erp.base_url', 'https://erp.test');
        config()->set('services.erp.api_key', 'k');
        config()->set('services.erp.warehouse_id', 'W1');
        $this->app->bind(ErpClient::class, fn () => HttpErpClient::fromConfig());

        $this->seed(DeliveryZonesSeeder::class);

        $user = User::create(['name' => 'عميل', 'email' => 'ship'.uniqid().'@example.test', 'password' => bcrypt('x')]);
        Trader::create(['name' => 'عميل', 'phone' => '01000000000', 'user_id' => $user->id, 'erp_customer_id' => 'CUST-1', 'is_active' => true]);
        $this->actingAs($user);
    }

    private function product(float $price = 100): Product
    {
        $product = Product::create(['name' => 'شيكولاتة', 'sale_mode' => 'piece', 'retail_price' => $price, 'erp_product_id' => 'G-1']);
        app(StockService::class)->setAbsolute($product, 100, 'opening');

        return $product;
    }

    /** @param array<string,mixed> $overrides */
    private function fakeErp(float $linesTotal, array &$captured): void
    {
        Http::fake(function (Request $request) use ($linesTotal, &$captured) {
            $url = $request->url();

            if ($request->method() === 'GET' && str_contains($url, '/stock')) {
                return Http::response([['productId' => 'G-1', 'warehouseId' => 'W1', 'qty' => 100, 'reserved' => 0, 'version' => 1]], 200);
            }

            if ($request->method() === 'POST' && str_ends_with($url, '/sales-orders')) {
                $body = $request->data();
                $captured['shipping'] = $body['shipping'] ?? null;
                $captured['externalRef'] = $body['externalRef'] ?? null;

                return Http::response(['id' => 'uuid-ship', 'no' => 'SO-1', 'status' => 'Draft', 'total' => $linesTotal + (float) ($body['shipping'] ?? 0)], 201);
            }

            if (str_contains($url, '/confirm')) {
                return Http::response(['id' => 'uuid-ship', 'no' => 'SO-1', 'status' => 'Confirmed', 'total' => $linesTotal + (float) ($captured['shipping'] ?? 0)], 200);
            }

            return Http::response(['error' => 'unexpected'], 500);
        });
    }

    public function test_the_delivery_fee_is_sent_as_shipping_and_the_totals_agree(): void
    {
        $captured = [];
        $this->fakeErp(300.0, $captured);

        $product = $this->product(100);
        $zone = ShippingZone::query()->where('name', 'الزرقا والمركز')->firstOrFail();

        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'shipping_zone_id' => $zone->id,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ])->assertStatus(201);

        $this->assertSame(30.0, (float) $captured['shipping'], 'الشحن في الحقل، مش في سطر');

        $order = Order::firstOrFail();
        $this->assertSame(300.0, $order->subtotal);
        $this->assertSame(30.0, $order->shipping_fee);
        $this->assertSame(330.0, $order->total);
        $this->assertSame(330.0, (float) $response->json('order.total'), 'العميل بيشوف ٣٣٠');
    }

    public function test_a_free_delivery_order_sends_zero_shipping_and_still_balances(): void
    {
        $captured = [];
        $this->fakeErp(500.0, $captured);

        $product = $this->product(100);
        $zone = ShippingZone::query()->where('name', 'الزرقا والمركز')->firstOrFail(); // مجاني فوق ٥٠٠

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'shipping_zone_id' => $zone->id,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 5]],
        ])->assertStatus(201);

        $this->assertSame(0.0, (float) $captured['shipping']);

        $order = Order::firstOrFail();
        $this->assertSame(0.0, $order->shipping_fee);
        $this->assertSame(500.0, $order->total);
    }

    public function test_the_atomic_path_sends_shipping_too(): void
    {
        config()->set('services.erp.order_mode', 'confirm_now');

        $captured = [];
        $body = null;

        Http::fake(function (Request $request) use (&$captured, &$body) {
            $url = $request->url();

            if ($request->method() === 'GET' && str_contains($url, '/stock')) {
                return Http::response([['productId' => 'G-1', 'warehouseId' => 'W1', 'qty' => 100, 'reserved' => 0, 'version' => 1]], 200);
            }

            if (str_contains($url, '/confirm-now')) {
                $body = $request->data();

                return Http::response(['id' => 'uuid-now', 'no' => 'SO-NOW', 'status' => 'Confirmed', 'total' => 350], 201);
            }

            return Http::response(['error' => 'unexpected '.$url], 500);
        });

        $product = $this->product(100);
        $zone = ShippingZone::query()->where('name', 'دمياط / دمياط الجديدة / رأس البر')->firstOrFail(); // ٥٠

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'shipping_zone_id' => $zone->id,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ])->assertStatus(201);

        $this->assertSame(50.0, (float) ($body['shipping'] ?? 0));
        $this->assertSame(350.0, Order::firstOrFail()->total);
    }
}
