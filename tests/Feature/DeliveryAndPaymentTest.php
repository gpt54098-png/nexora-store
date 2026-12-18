<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Services\StockService;
use Database\Seeders\DeliveryZonesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * قواعد التوصيل والدفع اللي بلال حددها (١٨/١٢/٢٠٢٦).
 * الشاشة بتعرض نفس الأرقام دي قبل الشراء، والسيرفر بيفرضها — مصدر واحد للقاعدة.
 */
class DeliveryAndPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DeliveryZonesSeeder::class);
    }

    private function product(float $price = 100, float $stock = 50): Product
    {
        $product = Product::create(['name' => 'شيكولاتة', 'sale_mode' => 'piece', 'retail_price' => $price]);
        app(StockService::class)->setAbsolute($product, $stock, 'opening');

        return $product;
    }

    private function zone(string $name): ShippingZone
    {
        return ShippingZone::query()->where('name', $name)->firstOrFail();
    }

    public function test_the_zone_table_is_public_with_fees_thresholds_and_minimums(): void
    {
        $response = $this->getJson('/api/store/delivery-zones')->assertStatus(200);

        $zones = collect($response->json('zones'))->keyBy('name');

        $this->assertCount(4, $zones);
        $this->assertEquals(30, $zones['الزرقا والمركز']['fee']);
        $this->assertEquals(500, $zones['الزرقا والمركز']['free_over']);
        $this->assertEquals(250, $zones['الزرقا والمركز']['min_order']);
        $this->assertEquals(50, $zones['دمياط / دمياط الجديدة / رأس البر']['fee']);
        $this->assertEquals(750, $zones['دمياط / دمياط الجديدة / رأس البر']['free_over']);
        $this->assertEquals(70, $zones['الدلتا']['fee']);
        $this->assertEquals(1000, $zones['الدلتا']['free_over']);
        $this->assertEquals(500, $zones['الدلتا']['min_order']);
        $this->assertEquals(140, $zones['باقي مصر']['fee']);
        $this->assertEquals(1500, $zones['باقي مصر']['free_over']);
        $this->assertEquals(500, $zones['باقي مصر']['min_order']);
    }

    public function test_the_contact_details_have_no_placeholder_and_no_fallback(): void
    {
        // رقم وهمي في الفوتر = رقم ممكن عميل يتصل بيه. مش متسجل يعني السطر مش موجود.
        config()->set('store.phone', null);
        config()->set('store.whatsapp', null);
        config()->set('store.hours', null);

        $this->getJson('/api/store/settings')
            ->assertStatus(200)
            ->assertJsonPath('store.phone', null)
            ->assertJsonPath('store.whatsapp', null)
            ->assertJsonPath('store.hours', null);

        config()->set('store.phone', '01000000000');
        config()->set('store.whatsapp', '01000000000');

        $this->getJson('/api/store/settings')
            ->assertJsonPath('store.phone', '01000000000')
            ->assertJsonPath('store.whatsapp', '01000000000');
    }

    public function test_every_zone_carries_a_delivery_window(): void
    {
        // المواعيد الافتراضية من بلال لحد ما يأكد النهائية — الشاشة مابتعرضش «بيتأكد على واتساب».
        $zones = collect($this->getJson('/api/store/delivery-zones')->json('zones'))->keyBy('name');

        $this->assertSame('نفس اليوم', $zones['الزرقا والمركز']['delivery_time']);
        $this->assertSame('اليوم اللي بعده', $zones['دمياط / دمياط الجديدة / رأس البر']['delivery_time']);
        $this->assertSame('٢–٣ أيام', $zones['الدلتا']['delivery_time']);
        $this->assertSame('٣–٥ أيام', $zones['باقي مصر']['delivery_time']);
    }

    public function test_the_fee_is_charged_below_the_threshold_and_dropped_above_it(): void
    {
        $product = $this->product(100);
        $zone = $this->zone('الزرقا والمركز');

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'shipping_zone_id' => $zone->id,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ])->assertStatus(201);

        $this->assertSame(30.0, Order::firstOrFail()->shipping_fee);
        $this->assertSame(330.0, Order::firstOrFail()->total);

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000001',
            'shipping_zone_id' => $zone->id,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 5]],
        ])->assertStatus(201);

        $second = Order::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(0.0, $second->shipping_fee, '٥٠٠ ج.م = توصيل مجاني');
        $this->assertSame(500.0, $second->total);
    }

    public function test_an_order_below_the_area_minimum_is_refused_with_the_shortfall(): void
    {
        $product = $this->product(100);
        $zone = $this->zone('باقي مصر'); // الحد ٥٠٠

        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'shipping_zone_id' => $zone->id,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2]],
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('الحد الأدنى', (string) $response->json('message'));
        $this->assertStringContainsString('300', (string) $response->json('message'), 'ناقصك ٣٠٠');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_payment_method_without_a_number_cannot_take_an_order(): void
    {
        config()->set('services.payments.wallets_enabled', false);

        $product = $this->product(100);

        foreach (['vodafone_cash', 'instapay'] as $method) {
            $this->postJson('/api/store/orders', [
                'customer_name' => 'عميل', 'phone' => '01000000000',
                'payment_method' => $method,
                'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
            ])->assertStatus(422);
        }

        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_store_launches_with_cash_on_delivery_only(): void
    {
        // بلال مالوش حسابات محافظ: طريقة دفع مش قابلة للاستخدام على صفحة الدفع بتخسّر
        // تحويلات، فمابتظهرش خالص — لا ظاهرة ولا مقفولة.
        config()->set('services.payments.wallets_enabled', false);

        $methods = $this->getJson('/api/store/payment-methods')->assertStatus(200)->json('methods');

        $this->assertCount(1, $methods);
        $this->assertSame('cash', $methods[0]['key']);
    }

    public function test_the_wallets_come_back_with_a_toggle_and_a_number(): void
    {
        config()->set('services.payments.wallets_enabled', true);
        config()->set('services.payments.vodafone_cash', null);
        config()->set('services.payments.instapay', '01000000000');

        $methods = collect($this->getJson('/api/store/payment-methods')->json('methods'))->keyBy('key');

        $this->assertTrue($methods['cash']['available']);
        $this->assertFalse($methods['vodafone_cash']['available'], 'مفتوحة بس بدون رقم = مش جاهزة');
        $this->assertNull($methods['vodafone_cash']['number']);
        $this->assertTrue($methods['instapay']['available']);
        $this->assertSame('01000000000', $methods['instapay']['number']);
    }

    public function test_a_wallet_order_is_refused_when_the_toggle_is_off_even_with_a_number(): void
    {
        // الفلاج المخزّن هو المفتاح: رقم موجود + الفلاج مقفول = مفيش أوردر محفظة.
        \App\Models\Setting::put('payments.wallets_enabled', '0');
        config()->set('services.payments.instapay', '01000000000');

        $product = $this->product(100);

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'payment_method' => 'instapay',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ])->assertStatus(422);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_cash_on_delivery_needs_a_whatsapp_confirmation_before_dispatch(): void
    {
        $product = $this->product(100);

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'payment_method' => 'cash',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ])->assertStatus(201);

        $order = Order::firstOrFail();
        $this->assertTrue($order->confirmation_required);
        $this->assertNull($order->confirmation_channel, 'القناة قرار بلال — مفيش رقم ولا قناة مفترضة');
        $this->assertSame('pending', $order->confirmation_status);
    }

    public function test_an_occasion_order_takes_a_25_percent_deposit(): void
    {
        $product = $this->product(100);

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'payment_method' => 'cash',
            'is_occasion' => true,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 4]],
        ])->assertStatus(201);

        $order = Order::firstOrFail();
        $this->assertTrue($order->is_occasion);
        $this->assertTrue($order->deposit_required);
        $this->assertSame(25, $order->deposit_percent);
        $this->assertSame(100.0, $order->deposit_amount, '٢٥٪ من ٤٠٠');
        $this->assertSame('pending', $order->deposit_status);
        $this->assertTrue($order->confirmation_required, 'المناسبات بتتأكد على واتساب كمان');
    }

    public function test_the_deposit_is_an_arrangement_not_a_payable_amount(): void
    {
        // مفيش قناة دفع أونلاين، فالمقدم بيتفق عليه على واتساب: النسبة بتظهر، والمبلغ
        // مابيتعرضش كأنه مستحق دلوقتي.
        $product = $this->product(100);

        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل', 'phone' => '01000000000',
            'payment_method' => 'cash',
            'is_occasion' => true,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2]],
        ])->assertStatus(201);

        $response->assertJsonPath('order.deposit.percent', 25);
        $response->assertJsonPath('order.deposit.arrangement', 'whatsapp');
        $this->assertArrayNotHasKey('amount', $response->json('order.deposit'));

        $this->assertTrue(Order::firstOrFail()->deposit_required, 'العلامة بتفضل على الأوردر');
    }
}
