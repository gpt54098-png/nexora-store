<?php

namespace Tests\Feature\Integration;

use App\Integration\ErpClient;
use App\Integration\Http\HttpErpClient;
use App\Services\CheckoutService;
use Illuminate\Support\Facades\Http;
use App\Integration\Testing\FakeErpClient;
use App\Models\Order;
use App\Models\Trader;
use App\Models\User;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * سيناريوهات فشل الاتصال وإعادة المحاولة — مكتوبة قبل كود الربط.
 * القاعدة: الستور مايخصمش مخزون ومايعلنش «تم البيع» قبل تأكيد الـERP.
 */
class CheckoutSyncTest extends TestCase
{
    use RefreshDatabase;

    private FakeErpClient $erp;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.erp.enabled', true);
        config()->set('services.erp.warehouse_id', 'W1');
        $this->erp = new FakeErpClient;
        $this->app->instance(ErpClient::class, $this->erp);

        // الـERP مابيقبلش أوردر من غير عميل مربوط: عميل الستور = عميل الـERP.
        $user = User::create(['name' => 'عميل تجريبي', 'email' => 'c'.uniqid().'@example.test', 'password' => bcrypt('x')]);
        Trader::create(['name' => 'عميل تجريبي', 'phone' => '01000000000', 'user_id' => $user->id, 'erp_customer_id' => 'CUST-1', 'is_active' => true]);
        $this->actingAs($user);
    }

    private function product(float $stock = 10): Product
    {
        $product = Product::create(['name' => 'شيكولاتة تجريبية', 'sale_mode' => 'piece', 'retail_price' => 100]);
        app(StockService::class)->setAbsolute($product, $stock, 'opening');

        return $product;
    }

    private function order(Product $product, float $quantity = 2): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => $quantity]],
        ]);
    }

    public function test_a_validation_refusal_is_visible_and_never_retried_like_a_lost_order(): void
    {
        // الـERP رفض الـpayload نفسه (400 validation). ده مش عطل شبكة: إعادة الإرسال
        // هتترفض تاني للأبد، فالأوردر لازم يبقى فشل ظاهر محتاج مراجعة، مش pending_sync.
        config()->set('services.erp.base_url', 'https://erp.test');
        config()->set('services.erp.api_key', 'k');
        config()->set('services.erp.warehouse_id', 'W1');
        $this->app->bind(ErpClient::class, fn () => HttpErpClient::fromConfig());

        Http::fake(['erp.test/*' => Http::response(['error' => 'The lines field is required.', 'code' => 'validation'], 400)]);

        $product = $this->product(10);
        $response = $this->order($product);

        $response->assertStatus(422);

        $order = Order::firstOrFail();
        $this->assertSame('failed_needs_review', $order->sync_state);
        $this->assertNotSame('pending_sync', $order->sync_state, 'الرفض مايتعاملش كأوردر الـERP ماشافهوش');
        $this->assertStringContainsString('lines', (string) $order->last_sync_error);

        $sync = app(CheckoutService::class)->syncPending();
        $this->assertSame(0, $sync['pending'], 'مفيش إعادة محاولة لأوردر مرفوض');
        $this->assertSame('failed_needs_review', $order->fresh()->sync_state);
    }

    public function test_a_guest_gets_one_erp_customer_and_the_order_goes_through(): void
    {
        config()->set('services.erp.customer_provisioning', true);
        auth()->forgetGuards();

        $product = $this->product(10);

        $this->postJson('/api/store/orders', [
            'customer_name' => 'زائر أول مرة',
            'phone' => '01111111111',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2]],
        ])->assertStatus(201);

        $trader = Trader::query()->where('phone', '01111111111')->firstOrFail();
        $this->assertSame('CUST-0001', $trader->erp_customer_id);
        $this->assertSame(1, count($this->erp->customers), 'عميل واحد بس في الـERP');
        $this->assertSame('confirmed', Order::firstOrFail()->sync_state);
    }

    public function test_a_second_order_from_the_same_phone_reuses_the_same_erp_customer(): void
    {
        config()->set('services.erp.customer_provisioning', true);
        auth()->forgetGuards();

        $product = $this->product(10);
        $body = [
            'customer_name' => 'زائر مكرر',
            'phone' => '01222222222',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 1]],
        ];

        $this->postJson('/api/store/orders', $body)->assertStatus(201);
        $this->postJson('/api/store/orders', $body)->assertStatus(201);

        $this->assertSame(1, count($this->erp->customers), 'الإعادة مابتكررش عميل');
        $this->assertSame(1, Trader::query()->where('phone', '01222222222')->count());
        $this->assertSame(2, Order::query()->where('sync_state', 'confirmed')->count());
    }

    public function test_an_existing_unbound_trader_for_that_phone_is_reused_not_duplicated(): void
    {
        // الصف موجود بالرقم من غير Guid (طلب سابق، أو خسارة سباق): بيتبنّى، مش بيتكرر.
        config()->set('services.erp.customer_provisioning', true);
        auth()->forgetGuards();

        $existing = Trader::create(['name' => 'تاجر قديم', 'phone' => '01444444444', 'is_active' => true]);
        $product = $this->product(10);

        $this->postJson('/api/store/orders', [
            'customer_name' => 'تاجر قديم',
            'phone' => '01444444444',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 1]],
        ])->assertStatus(201);

        $this->assertSame(1, Trader::query()->where('phone', '01444444444')->count(), 'مفيش تاجر تاني بنفس الرقم');
        $this->assertSame('CUST-0001', $existing->fresh()->erp_customer_id);
        $this->assertSame(1, count($this->erp->customers));
    }

    public function test_when_customer_creation_fails_no_order_is_placed(): void
    {
        config()->set('services.erp.customer_provisioning', true);
        auth()->forgetGuards();
        $this->erp->failWith = 'down';

        $product = $this->product(10);

        $this->postJson('/api/store/orders', [
            'customer_name' => 'زائر',
            'phone' => '01333333333',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2]],
        ])->assertStatus(422);

        $this->assertSame(0, Order::query()->count(), 'مفيش أوردر اتعمل');
        $this->assertSame(10.0, app(StockService::class)->available($product->id));
    }

    public function test_a_guest_with_no_erp_customer_is_refused_before_anything_is_created(): void
    {
        // من غير عميل مربوط بالـERP مفيش أوردر يتعرض أصلاً — أحسن من أوردر يترفض بعد الدفع.
        $this->app->make(\Illuminate\Contracts\Auth\Factory::class)->forgetGuards();
        auth()->forgetGuards();

        $product = $this->product(10);
        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'زائر',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2]],
        ]);

        $response->assertStatus(422);
        $this->assertSame(0, Order::query()->count(), 'مفيش أوردر اتعمل');
        $this->assertSame(10.0, app(StockService::class)->available($product->id));
    }

    public function test_the_confirmation_message_never_mentions_an_invoice(): void
    {
        // الستور مابيعملش فاتورة وقت الشراء: بيأكد الأوردر بس، والفاتورة بتصدر من الـERP
        // بعد التسليم. رسالة التأكيد ماتذكرش رقم فاتورة — ولا حتى «—» فاضية.
        $this->erp->issueInvoice = false;

        $product = $this->product(10);
        $response = $this->order($product);

        $response->assertStatus(201);
        $message = (string) $response->json('message');

        $this->assertStringContainsString('اتأكد أوردرك', $message);
        $this->assertStringNotContainsString('فاتورة', $message);
        $this->assertStringNotContainsString('—', $message);
    }

    public function test_erp_down_leaves_the_order_pending_and_deducts_no_stock(): void
    {
        $product = $this->product(10);
        $this->erp->failWith = 'down';

        $response = $this->order($product);

        $response->assertStatus(202);
        $this->assertStringNotContainsString('تم البيع', $response->json('message'));
        $this->assertStringContainsString('تأكيد', $response->json('message'));

        $order = Order::firstOrFail();
        $this->assertSame('pending_sync', $order->sync_state);
        $this->assertSame(10.0, app(StockService::class)->available($product->id), 'مفيش خصم مخزون في الستور');
        $this->assertSame(1, $order->sync_attempts);
    }

    public function test_a_lost_reply_does_not_create_a_second_erp_order(): void
    {
        $product = $this->product(10);
        $this->erp->loseReply = true;

        $this->order($product)->assertStatus(202);
        $externalId = Order::firstOrFail()->external_id;
        $this->assertSame('pending_sync', Order::firstOrFail()->sync_state);

        // الرد ضاع → الستور بيعيد المحاولة بنفس المفتاح.
        $this->erp->loseReply = false;
        $this->artisan('nexora:sync-orders')->assertSuccessful();

        $order = Order::firstOrFail();
        $this->assertSame($externalId, $order->external_id);
        $this->assertSame('confirmed', $order->sync_state);
        $this->assertCount(1, $this->erp->orders, 'الـERP مايعملش أوردر تاني بنفس المفتاح');
    }

    public function test_erp_stock_rejection_is_final_with_a_clear_arabic_message(): void
    {
        $product = $this->product(1);
        $this->erp->failWith = 'out_of_stock';

        $response = $this->order($product);

        $response->assertStatus(409);
        $this->assertStringContainsString('خلص', $response->json('message'));

        $order = Order::firstOrFail();
        $this->assertSame('rejected_out_of_stock', $order->sync_state);
        $this->assertSame('cancelled', $order->status);
        $this->assertSame(1.0, app(StockService::class)->available($product->id));
    }

    public function test_erp_credit_rejection_is_distinct_from_a_stock_rejection(): void
    {
        $product = $this->product(50);
        $this->erp->failWith = 'credit';

        $response = $this->order($product);

        $response->assertStatus(422);
        $this->assertStringContainsString('ائتمان', $response->json('message'));

        $order = Order::firstOrFail();
        $this->assertSame('rejected_credit', $order->sync_state);
        $this->assertNotSame('rejected_out_of_stock', $order->sync_state);
    }

    public function test_the_erp_invoice_number_and_link_are_stored_and_shown_to_the_customer(): void
    {
        $product = $this->product(10);

        $this->order($product)->assertCreated();

        $order = Order::firstOrFail();
        $this->assertSame('confirmed', $order->sync_state);
        $this->assertSame('INV-2026-000123', $order->invoice_number);
        $this->assertSame('issued', $order->invoice_status);
        $this->assertStringContainsString('/invoices/', (string) $order->invoice_url);

        // العميل بيتابع طلبه برقمه وموبايله ويشوف الفاتورة.
        $this->getJson('/api/store/orders/'.$order->number.'?phone=01000000000')
            ->assertOk()
            ->assertJsonPath('order.invoice.number', 'INV-2026-000123')
            ->assertJsonPath('order.invoice.url', $order->invoice_url);
    }

    public function test_one_failed_item_rejects_the_whole_order(): void
    {
        $a = $this->product(10);
        $b = $this->product(10);
        $this->erp->failWith = 'out_of_stock';

        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [
                ['product_id' => $a->id, 'unit' => 'piece', 'quantity' => 2],
                ['product_id' => $b->id, 'unit' => 'piece', 'quantity' => 3],
            ],
        ]);

        $response->assertStatus(409);

        $order = Order::firstOrFail();
        $this->assertSame('cancelled', $order->status, 'الأوردر كله اتلغى — مفيش تأكيد جزئي');
        $this->assertSame('rejected_out_of_stock', $order->sync_state);
        $this->assertCount(2, $order->items, 'الأصناف محفوظة للمراجعة، لكن ولا واحد منها اتأكد');
        $this->assertSame(10.0, app(StockService::class)->available($a->id));
        $this->assertSame(10.0, app(StockService::class)->available($b->id));
    }

    public function test_a_rejected_order_is_never_pushed_again(): void
    {
        $product = $this->product(10);
        $this->erp->failWith = 'out_of_stock';

        $this->order($product)->assertStatus(409);
        $order = Order::firstOrFail();
        $this->assertSame('rejected_out_of_stock', $order->sync_state);

        $this->erp->failWith = null;
        $callsBefore = $this->erp->calls;

        // حتى لو حد شغّل المزامنة تاني، الأوردر الملغي مابيتبعتش.
        $this->artisan('nexora:sync-orders')->assertSuccessful();

        $this->assertSame($callsBefore, $this->erp->calls);
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_an_order_that_used_up_its_attempts_goes_to_needs_review_instead_of_hanging(): void
    {
        $product = $this->product(10);
        $this->erp->failWith = 'down';

        $this->order($product)->assertStatus(202);

        $order = Order::firstOrFail();
        $order->update(['sync_attempts' => \App\Services\CheckoutService::MAX_SYNC_ATTEMPTS]);

        $this->artisan('nexora:sync-orders')->assertSuccessful();

        $order->refresh();
        $this->assertSame('needs_review', $order->sync_state, 'مفيش أوردر بيفضل معلق للأبد');
        $this->assertSame('new', $order->status, 'الحالة ماتغيرتش لتأكيد ولا إلغاء — محتاج مراجعة بشر');
        $this->assertStringContainsString('مراجعة', (string) $order->last_sync_error);

        // ومابيتعادش تلقائيًا بعد كده.
        $calls = $this->erp->calls;
        $this->artisan('nexora:sync-orders')->assertSuccessful();
        $this->assertSame($calls, $this->erp->calls);
    }

    public function test_a_stale_stock_version_is_a_warning_and_does_not_block_a_sale(): void
    {
        $product = $this->product(10);
        $stock = \App\Models\Stock::where('product_id', $product->id)->firstOrFail();
        $stock->update(['erp_version' => 5, 'erp_version_fetched_at' => now()->subHour()]);

        $this->assertTrue($stock->versionIsStale(6), 'نسختنا أقدم من نسخة الـERP');
        $this->assertFalse($stock->versionIsStale(5));
        $this->assertFalse($stock->versionIsStale(null), 'الـERP لسه مابيبعتش Version — مش معناها قديمة');

        // والتحقق الحقيقي في الـERP وقت التأكيد: البيع المحلي مابيتقفلش بسبب النسخة.
        $this->assertSame(10.0, app(StockService::class)->available($product->id));
    }
}
