<?php

namespace Tests\Feature\Integration;

use App\Models\Product;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `nexora:verify-erp` مشغّل على ERP مزيّف بيحاكي السلوك الحقيقي:
 * draft بيرجّع id، confirm بيخصم من الرصيد، والرفض 422 بحقل `error` واحد.
 * الهدف: نتأكد إن السكربت نفسه بينفّذ التلات نقاط ويقرا الأرقام صح،
 * قبل ما نديله بيانات staging الحقيقية.
 */
class VerifyErpCommandTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{qty:float,orders:array<string,array<string,mixed>>,seq:int} */
    private object $erp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->erp = (object) ['qty' => 10.0, 'orders' => [], 'seq' => 0, 'customers' => []];

        Http::fake(function (Request $request) {
            $url = $request->url();

            if ($request->method() === 'GET' && str_contains($url, '/customers/by-phone/')) {
                $phone = rawurldecode(substr($url, strrpos($url, '/') + 1));
                $customer = $this->erp->customers[$phone] ?? null;

                return $customer
                    ? Http::response(['id' => $customer['id'], 'name' => $customer['name']], 200)
                    : Http::response(['error' => 'Customer not found', 'code' => 'not_found'], 404);
            }

            if ($request->method() === 'POST' && str_ends_with($url, '/sales-orders/confirm-now')) {
                // The atomic path: create + reserve + confirm in one call.
                $body = $request->data();
                $external = (string) ($body['externalRef'] ?? '');
                $qty = 0.0;

                foreach ($body['lines'] ?? [] as $line) {
                    $qty += (float) ($line['qty'] ?? 0);
                }

                if (isset($this->erp->orders[$external])) {
                    $order = $this->erp->orders[$external];

                    return Http::response(['id' => $order['id'], 'no' => $order['no'], 'status' => $order['status'], 'total' => $order['total']], 200, ['Idempotent-Replay' => 'true']);
                }

                if ($this->erp->qty < $qty) {
                    return Http::response(['error' => 'Insufficient available stock to reserve', 'code' => 'out_of_stock'], 422);
                }

                $this->erp->qty -= $qty;
                $this->erp->seq++;
                $order = [
                    'id' => '00000000-0000-0000-0000-00000000000'.$this->erp->seq,
                    'no' => 'SO-NOW-'.$this->erp->seq,
                    'status' => 'Confirmed',
                    'qty' => $qty,
                    'total' => 100,
                ];
                $this->erp->orders[$external] = $order;

                return Http::response(['id' => $order['id'], 'no' => $order['no'], 'status' => 'Confirmed', 'total' => 100], 201);
            }

            if ($request->method() === 'POST' && str_ends_with($url, '/customers')) {
                $body = $request->data();
                $phone = (string) ($body['phone'] ?? '');

                if (isset($this->erp->customers[$phone])) {
                    return Http::response(['error' => 'Customer with this phone already exists', 'code' => 'conflict'], 409);
                }

                $this->erp->seq++;
                $customer = ['id' => 'CUST-'.$this->erp->seq, 'name' => (string) ($body['name'] ?? '')];
                $this->erp->customers[$phone] = $customer;

                return Http::response(['id' => $customer['id'], 'name' => $customer['name']], 201);
            }

            if ($request->method() === 'GET' && str_contains($url, '/stock')) {
                return Http::response([[
                    'productId' => 'G-1',
                    'warehouseId' => 'W1',
                    'qty' => $this->erp->qty,
                    'reserved' => 0,
                    'incoming' => 0,
                    'outgoing' => 0,
                    'version' => 7,
                ]], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, '/sales-orders/by-external/')) {
                $external = rawurldecode(substr($url, strrpos($url, '/') + 1));
                $order = $this->erp->orders[$external] ?? null;

                return $order
                    ? Http::response(['id' => $order['id'], 'no' => $order['no'], 'status' => $order['status'], 'total' => 100], 200)
                    : Http::response(['error' => 'not found'], 404);
            }

            if ($request->method() === 'POST' && preg_match('#/sales-orders/([^/]+)/confirm$#', $url, $m)) {
                foreach ($this->erp->orders as $external => $order) {
                    if ($order['id'] !== $m[1]) {
                        continue;
                    }

                    if ($order['status'] === 'Confirmed') {
                        return Http::response(['id' => $order['id'], 'no' => $order['no'], 'status' => 'Confirmed', 'total' => $order['total']], 200, ['Idempotent-Replay' => 'true']);
                    }

                    if ($this->erp->qty < $order['qty']) {
                        return Http::response(['error' => 'Insufficient available stock to reserve'], 422);
                    }

                    $this->erp->qty -= $order['qty'];
                    $this->erp->orders[$external]['status'] = 'Confirmed';

                    return Http::response(['id' => $order['id'], 'no' => $order['no'], 'status' => 'Confirmed', 'total' => $order['total']], 200);
                }

                return Http::response(['error' => 'order not found'], 404);
            }

            if ($request->method() === 'POST' && str_ends_with($url, '/sales-orders')) {
                $body = $request->data();
                $external = (string) ($body['externalRef'] ?? '');
                $qty = 0.0;

                foreach ($body['lines'] ?? [] as $line) {
                    $qty += (float) ($line['qty'] ?? 0);
                }

                if (isset($this->erp->orders[$external])) {
                    $order = $this->erp->orders[$external];

                    return Http::response(['id' => $order['id'], 'no' => $order['no'], 'status' => 'Draft', 'total' => 100], 201, ['Idempotent-Replay' => 'true']);
                }

                $this->erp->seq++;
                $order = [
                    'id' => '00000000-0000-0000-0000-00000000000'.$this->erp->seq,
                    'no' => 'SO-VERIFY-'.$this->erp->seq,
                    'status' => 'Draft',
                    'qty' => $qty,
                    'total' => 100,
                ];
                $this->erp->orders[$external] = $order;

                return Http::response(['id' => $order['id'], 'no' => $order['no'], 'status' => 'Draft', 'total' => 100], 201);
            }

            return Http::response(['error' => 'unexpected '.$request->method().' '.$url], 500);
        });
    }

    public function test_the_three_gate_checks_pass_against_a_working_erp(): void
    {
        config()->set('services.erp.enabled', true);
        config()->set('services.erp.order_mode', 'draft_confirm');

        $product = Product::create([
            'name' => 'شيكولاتة تحقق',
            'sale_mode' => 'piece',
            'retail_price' => 100,
            'erp_product_id' => 'G-1',
        ]);
        app(StockService::class)->setAbsolute($product, 10, 'opening');

        $this->artisan('nexora:verify-erp', [
            '--base-url' => 'https://erp.test',
            '--api-key' => 'test-key',
            '--product' => 'G-1',
            '--customer' => 'CUST-1',
            '--warehouse' => 'W1',
            '--qty' => '2',
        ])
            ->expectsOutputToContain('١) تأكيد ناجح من الأول للآخر')
            ->expectsOutputToContain('٢) رصيد مش كفاية: مفيش أوردر جزئي')
            ->expectsOutputToContain('٣) إعادة إرسال بعد رد ضايع')
            ->expectsOutputToContain('النتيجة: التلاتة نجحوا')
            ->assertExitCode(0);

        // 10 − 2 (تأكيد) − 0 (رفض) − 2 (إعادة إرسال مرة واحدة) = 6
        $this->assertSame(6.0, $this->erp->qty, 'الرفض مايخصمش، والإعادة ماتخصمش مرتين');
    }

    public function test_it_enables_the_erp_itself_and_can_create_the_store_product(): void
    {
        // .env says the ERP is off and has no key: pointing the command at one is enough.
        config()->set('services.erp.enabled', false);
        config()->set('services.erp.base_url', null);
        config()->set('services.erp.api_key', null);

        $this->assertSame(0, \App\Models\Product::query()->count(), 'داتابيز جديدة من غير أصناف');

        $this->artisan('nexora:verify-erp', [
            '--base-url' => 'https://erp.test',
            '--api-key' => 'test-key',
            '--product' => 'G-1',
            '--customer' => 'CUST-1',
            '--warehouse' => 'W1',
            '--qty' => '2',
            '--create-product' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('products', ['erp_product_id' => 'G-1']);
        $this->assertSame(6.0, $this->erp->qty);
    }

    public function test_the_gate_passes_for_a_guest_buyer_with_only_a_phone(): void
    {
        // الحالة الحقيقية: زائر عنده رقم موبايل بس. الستور لازم يعمل عميل الـERP بنفسه،
        // مرة واحدة، ويكمّل الأوردر — من غير أي تدخّل يدوي.
        config()->set('services.erp.enabled', true);

        $product = Product::create([
            'name' => 'شيكولاتة تحقق',
            'sale_mode' => 'piece',
            'retail_price' => 100,
            'erp_product_id' => 'G-1',
        ]);
        app(StockService::class)->setAbsolute($product, 10, 'opening');

        $this->artisan('nexora:verify-erp', [
            '--base-url' => 'https://erp.test',
            '--api-key' => 'test-key',
            '--product' => 'G-1',
            '--warehouse' => 'W1',
            '--guest-phone' => '01099998888',
            '--qty' => '2',
        ])
            ->expectsOutputToContain('١) تأكيد ناجح من الأول للآخر')
            ->expectsOutputToContain('النتيجة: التلاتة نجحوا')
            ->assertExitCode(0);

        $this->assertCount(1, $this->erp->customers, 'عميل ERP واحد للزائر، مش واحد لكل محاولة');
        $this->assertSame(6.0, $this->erp->qty);
    }

    public function test_the_gate_also_passes_in_confirm_now_mode(): void
    {
        // المسار الذري مختلف تمامًا: مفيش draft، الـERP بيخصم ويأكد في نداء واحد.
        config()->set('services.erp.enabled', true);

        $product = Product::create([
            'name' => 'شيكولاتة تحقق',
            'sale_mode' => 'piece',
            'retail_price' => 100,
            'erp_product_id' => 'G-1',
        ]);
        app(StockService::class)->setAbsolute($product, 10, 'opening');

        $this->artisan('nexora:verify-erp', [
            '--base-url' => 'https://erp.test',
            '--api-key' => 'test-key',
            '--product' => 'G-1',
            '--warehouse' => 'W1',
            '--guest-phone' => '01099997777',
            '--mode' => 'confirm_now',
            '--qty' => '2',
        ])
            ->expectsOutputToContain('mode: confirm_now')
            ->expectsOutputToContain('النتيجة: التلاتة نجحوا')
            ->assertExitCode(0);

        $this->assertSame(6.0, $this->erp->qty);
    }

    public function test_it_refuses_to_run_without_a_warehouse(): void
    {
        config()->set('services.erp.warehouse_id', null);

        Product::create(['name' => 'صنف', 'sale_mode' => 'piece', 'retail_price' => 100, 'erp_product_id' => 'G-1']);

        $this->artisan('nexora:verify-erp', [
            '--base-url' => 'https://erp.test',
            '--api-key' => 'k',
            '--product' => 'G-1',
            '--customer' => 'CUST-1',
        ])->assertExitCode(1);
    }

    public function test_it_refuses_to_start_when_the_product_has_less_stock_than_the_check_needs(): void
    {
        config()->set('services.erp.enabled', true);

        // رصيد أقل من المطلوب من الأول: لازم يقول إن الصنف مش صالح للاختبار بدل ما يعدّي.
        $this->erp->qty = 1.0;

        $product = Product::create([
            'name' => 'شيكولاتة تحقق',
            'sale_mode' => 'piece',
            'retail_price' => 100,
            'erp_product_id' => 'G-1',
        ]);
        app(StockService::class)->setAbsolute($product, 1, 'opening');

        $this->artisan('nexora:verify-erp', [
            '--base-url' => 'https://erp.test',
            '--api-key' => 'test-key',
            '--product' => 'G-1',
            '--customer' => 'CUST-1',
            '--warehouse' => 'W1',
            '--qty' => '5',
        ])->assertExitCode(1);
    }
}
