<?php

namespace Tests\Feature\Integration;

use App\Integration\ErpRejectedException;
use App\Integration\ErpUnavailableException;
use App\Integration\Http\HttpErpClient;
use App\Models\IntegrationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * المحوّل الحقيقي للـERP، على شكل الـJSON اللي الـERP بيرجّعه فعلًا (camelCase):
 * - draft على /sales-orders بيرجّع {"id","no","total","status":"Draft"} → المفتاح `id`
 * - confirm على /sales-orders/{id}/confirm بيرجّع {"id","status":"Confirmed",…}
 * - الرفض 422 بحقل `error` واحد بس، مفيش `code` → fallback مؤقت على نص الرسالة
 * - إعادة التشغيل هيدرها `Idempotent-Replay: true`
 * - /stock مفيش فيه `available` → qty − reserved
 * - /customers/{id}/prices بيرجّع الأسعار الخاصة بس → لازم دمج مع /products
 */
class HttpErpClientTest extends TestCase
{
    use RefreshDatabase;

    private function client(string $orderMode = 'draft_confirm'): HttpErpClient
    {
        return new HttpErpClient('https://erp.test', 'test-key', 8, 20, 'at_confirm', $orderMode, 'W1');
    }

    private function payload(): array
    {
        return [
            'external_id' => '01JEXTERNAL0000000000000A',
            'trader_id' => null,
            'erp_customer_id' => 'CUST-1',
            'customer' => ['name' => 'عميل تجريبي', 'phone' => '01000000000'],
            'payment_method' => 'cash',
            'total' => 200.0,
            'items' => [['product_id' => 5, 'erp_product_id' => 'G-5', 'unit' => 'piece', 'quantity' => 2, 'unit_price' => 100.0, 'line_total' => 200.0]],
        ];
    }

    public function test_it_creates_a_draft_then_confirms_it(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-1', 'no' => 'SO-261218-313BFD', 'total' => 200, 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-1/confirm' => Http::response(['id' => 'uuid-1', 'no' => 'SO-261218-313BFD', 'status' => 'Confirmed', 'total' => 200, 'cogsTotal' => 0], 200),
        ]);

        $result = $this->client()->createOrder($this->payload(), '01JEXTERNAL0000000000000A');

        $this->assertSame('uuid-1', $result['erp_order_id']);
        $this->assertSame('Confirmed', $result['status']);
        $this->assertSame('SO-261218-313BFD', $result['erp_order_no']);
        $this->assertSame(200.0, $result['total']);
        $this->assertNull($result['invoice'], 'الستور مابيخترعش فاتورة — الفاتورة من الـERP');

        Http::assertSent(fn ($request) => $request->url() === 'https://erp.test/sales-orders'
            && $request->method() === 'POST'
            && $request->header('Idempotency-Key')[0] === '01JEXTERNAL0000000000000A'
            && $request['externalRef'] === '01JEXTERNAL0000000000000A'
            && $request['warehouseId'] === 'W1'
            && $request['lines'][0]['productId'] === 'G-5'
            && (float) $request['lines'][0]['qty'] === 2.0
            && (float) $request['lines'][0]['price'] === 100.0
            && $request['customerId'] === 'CUST-1'
            && ! isset($request['items']));

        Http::assertSent(fn ($request) => $request->url() === 'https://erp.test/sales-orders/uuid-1/confirm'
            && $request->header('Idempotency-Key')[0] === '01JEXTERNAL0000000000000A:confirm');
    }

    public function test_a_stock_refusal_carries_the_erp_code(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-2', 'status' => 'Draft', 'total' => 200], 201),
            'erp.test/sales-orders/uuid-2/confirm' => Http::response(['code' => 'out_of_stock', 'error' => 'Insufficient available stock to reserve'], 422),
        ]);

        try {
            $this->client()->createOrder($this->payload(), 'KEY-2');
            $this->fail('المفروض يرفض.');
        } catch (ErpRejectedException $e) {
            $this->assertSame('out_of_stock', $e->reason);
            $this->assertSame('Insufficient available stock to reserve', $e->getMessage());
        }

        $log = IntegrationLog::where('endpoint', '/sales-orders/uuid-2/confirm')->latest('id')->firstOrFail();
        $this->assertSame(422, $log->status_code);
        $this->assertSame('Insufficient available stock to reserve', $log->error, 'النص الخام محفوظ للمراجعة');
    }

    public function test_the_error_code_decides_the_reason(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-3', 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-3/confirm' => Http::response(['code' => 'credit_limit', 'error' => 'تم تجاوز حد الائتمان المسموح للعميل'], 422),
        ]);

        try {
            $this->client()->createOrder($this->payload(), 'KEY-3');
            $this->fail('المفروض يرفض.');
        } catch (ErpRejectedException $e) {
            $this->assertSame('credit_limit', $e->reason);
        }
    }

    public function test_the_code_wins_over_the_human_message(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-4', 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-4/confirm' => Http::response(['code' => 'credit_limit', 'error' => 'Insufficient available stock to reserve'], 422),
        ]);

        try {
            $this->client()->createOrder($this->payload(), 'KEY-4');
            $this->fail('المفروض يرفض.');
        } catch (ErpRejectedException $e) {
            $this->assertSame('credit_limit', $e->reason, 'الكود هو اللي بيحدد، مش النص');
        }
    }

    public function test_a_refusal_without_a_code_is_not_guessed_from_the_text(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-4b', 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-4b/confirm' => Http::response(['error' => 'Insufficient available stock to reserve'], 422),
        ]);

        try {
            $this->client()->createOrder($this->payload(), 'KEY-4B');
            $this->fail('المفروض يرفض.');
        } catch (ErpRejectedException $e) {
            $this->assertSame('client_error', $e->reason, 'رفض من غير code لسه رفض نهائي، مش عطل شبكة');
            $this->assertSame('Insufficient available stock to reserve', $e->getMessage());
        }
    }

    public function test_an_order_is_looked_up_by_the_store_reference(): void
    {
        Http::fake([
            'erp.test/sales-orders/by-external/01JEXTERNAL0000000000000A' => Http::response([
                'id' => 'uuid-9', 'no' => 'SO-9', 'status' => 'Confirmed', 'total' => 200,
            ], 200),
        ]);

        $found = $this->client()->findOrder('01JEXTERNAL0000000000000A');

        $this->assertSame('uuid-9', $found['erp_order_id']);
        $this->assertSame('Confirmed', $found['status']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sales-orders/by-external/01JEXTERNAL0000000000000A'));
    }

    public function test_an_unknown_reference_returns_null(): void
    {
        Http::fake([
            'erp.test/sales-orders/by-external/*' => Http::response(['error' => 'Not found'], 404),
        ]);

        $this->assertNull($this->client()->findOrder('NOPE'));
    }

    public function test_it_refuses_to_send_without_an_erp_customer_and_sends_nothing(): void
    {
        Http::fake();

        $payload = $this->payload();
        $payload['erp_customer_id'] = null;

        try {
            $this->client()->createOrder($payload, 'KEY-C');
            $this->fail('المفروض يرفض قبل أي اتصال.');
        } catch (ErpRejectedException $e) {
            $this->assertSame('missing_customer', $e->reason);
        }

        Http::assertNothingSent();
    }

    public function test_it_refuses_to_send_a_zero_price_line(): void
    {
        Http::fake();

        $payload = $this->payload();
        $payload['items'][0]['unit_price'] = 0.0;

        try {
            $this->client()->createOrder($payload, 'KEY-P');
            $this->fail('أوردر بسعر صفر مايتعرضش على الـERP.');
        } catch (ErpRejectedException $e) {
            $this->assertSame('invalid_price', $e->reason);
        }

        Http::assertNothingSent();
    }

    public function test_the_price_sent_is_the_unit_price_not_the_line_total(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-u', 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-u/confirm' => Http::response(['id' => 'uuid-u', 'status' => 'Confirmed', 'total' => 200], 200),
        ]);

        // qty 2 × 100 = 200. لو بعتنا 200 كسعر وحدة، إجمالي الأوردر هيبقى 400.
        $payload = $this->payload();
        unset($payload['items'][0]['unit_price']);

        $this->client()->createOrder($payload, 'KEY-U');

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sales-orders')
            && (float) $request['lines'][0]['price'] === 100.0
            && (float) $request['lines'][0]['qty'] === 2.0);
    }

    public function test_a_conflict_on_create_adopts_the_existing_erp_order(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['error' => 'duplicate', 'code' => 'conflict'], 409),
            'erp.test/sales-orders/by-external/*' => Http::response(['id' => 'uuid-x', 'no' => 'SO-X', 'status' => 'Confirmed', 'total' => 200], 200),
        ]);

        $result = $this->client()->createOrder($this->payload(), 'KEY-X');

        $this->assertSame('uuid-x', $result['erp_order_id']);
        $this->assertSame('Confirmed', $result['status']);
        // مفيش confirm تاني على أوردر متأكد أصلاً.
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/confirm'));
    }

    public function test_a_400_validation_refusal_is_terminal_not_unavailable(): void
    {
        // ده بالظبط اللي حصل على الـERP الحقيقي: 400 {"error":"…lines…","code":"validation"}.
        // لو اتعامل كـ«الـERP مش موجود» الأوردر هيفضل يتبعت للأبد وهو مرفوض من الأول.
        Http::fake([
            'erp.test/sales-orders' => Http::response(['error' => 'The lines field is required.', 'code' => 'validation'], 400),
        ]);

        try {
            $this->client()->createOrder($this->payload(), 'KEY-V');
            $this->fail('المفروض يرفض، مش يرمي «مش متاح».');
        } catch (ErpRejectedException $e) {
            $this->assertSame('validation', $e->reason);
            $this->assertStringContainsString('lines', $e->getMessage());
        }
    }

    public function test_a_409_that_carries_a_code_is_a_refusal_not_a_wait(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-9', 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-9/confirm' => Http::response(['code' => 'conflict', 'error' => 'Order already confirmed elsewhere'], 409),
        ]);

        $this->expectException(ErpRejectedException::class);

        $this->client()->createOrder($this->payload(), 'KEY-9');
    }

    public function test_a_500_is_still_retryable(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['error' => 'boom'], 500),
        ]);

        $this->expectException(ErpUnavailableException::class);

        $this->client()->createOrder($this->payload(), 'KEY-500');
    }

    public function test_409_means_still_processing_and_is_retryable(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-5', 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-5/confirm' => Http::response(['error' => 'Request still processing'], 409),
        ]);

        $this->expectException(ErpUnavailableException::class);

        $this->client()->createOrder($this->payload(), 'KEY-5');
    }

    public function test_a_replayed_answer_is_flagged_and_every_call_records_its_duration(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'uuid-6', 'status' => 'Draft'], 201),
            'erp.test/sales-orders/uuid-6/confirm' => Http::response(
                ['id' => 'uuid-6', 'status' => 'Confirmed', 'total' => 200],
                200,
                ['Idempotent-Replay' => 'true'],
            ),
        ]);

        $this->client()->createOrder($this->payload(), 'KEY-6');

        $confirm = IntegrationLog::where('endpoint', '/sales-orders/uuid-6/confirm')->firstOrFail();
        $this->assertTrue($confirm->replayed);
        $this->assertTrue($confirm->ok);
        $this->assertNotNull($confirm->duration_ms);
        $this->assertNotNull(IntegrationLog::where('endpoint', '/sales-orders')->firstOrFail()->duration_ms);
    }

    public function test_the_single_call_mode_uses_confirm_now_and_skips_the_draft(): void
    {
        Http::fake([
            'erp.test/sales-orders/confirm-now' => Http::response(['id' => 'uuid-7', 'no' => 'SO-7', 'status' => 'Confirmed', 'total' => 200], 200),
        ]);

        $result = $this->client('confirm_now')->createOrder($this->payload(), 'KEY-7');

        $this->assertSame('uuid-7', $result['erp_order_id']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://erp.test/sales-orders/confirm-now'
            && $request->header('Idempotency-Key')[0] === 'KEY-7');
    }

    public function test_prices_merge_special_prices_with_the_product_base_prices(): void
    {
        Http::fake([
            'erp.test/customers/C1/prices*' => Http::response([['productId' => 'G-1', 'price' => 125.0]], 200),
            'erp.test/products*' => Http::response(['items' => [
                ['id' => 'G-1', 'sellPrice' => 200, 'wholesalePrice' => 150],
                ['id' => 'G-2', 'sellPrice' => 300, 'wholesalePrice' => 250],
                ['id' => 'G-3', 'sellPrice' => 90, 'wholesalePrice' => null],
            ]], 200),
        ]);

        $prices = $this->client()->prices(['G-1', 'G-2', 'G-3', 'G-4'], 'C1');

        $this->assertSame(125.0, $prices['G-1']['price']);
        $this->assertSame('customer', $prices['G-1']['source']);
        $this->assertSame(250.0, $prices['G-2']['price'], 'مفيش سعر خاص → سعر الجملة');
        $this->assertSame('wholesale', $prices['G-2']['source']);
        $this->assertSame(90.0, $prices['G-3']['price'], 'مفيش جملة → سعر التجزئة');
        $this->assertNull($prices['G-4']['price']);
        $this->assertSame('missing', $prices['G-4']['source'], 'الصنف مش موجود في الـERP — بنقولها صريحة مش صفر');
    }

    public function test_stock_available_is_computed_from_qty_minus_reserved(): void
    {
        Http::fake([
            'erp.test/stock*' => Http::response(['items' => [[
                'productId' => 'G-1', 'warehouseId' => 'W-1', 'qty' => 6.0, 'reserved' => 1.5,
                'incoming' => 0, 'outgoing' => 0, 'avgCost' => 40.0, 'version' => 12,
            ]], 200]),
        ]);

        $rows = $this->client()->stock();

        $this->assertSame(4.5, $rows[0]['available']);
        $this->assertSame(6.0, $rows[0]['quantity']);
        $this->assertSame(1.5, $rows[0]['reserved']);
        $this->assertSame(12, $rows[0]['version']);
    }

    public function test_a_dead_connection_is_retryable_not_a_rejection(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->expectException(ErpUnavailableException::class);

        $this->client()->createOrder($this->payload(), 'KEY-9');
    }
}
