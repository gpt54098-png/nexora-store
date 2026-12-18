<?php

namespace Tests\Feature\Integration;

use App\Integration\ErpRejectedException;
use App\Integration\ErpUnavailableException;
use App\Integration\Http\HttpErpClient;
use App\Models\IntegrationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * المحوّل الحقيقي للـERP. الاختبارات دي بتتأكد من:
 * - المسار: draft على /sales-orders ثم confirm على /sales-orders/{id}/confirm
 * - إن الـIdempotency-Key بيتبعت على الاتنين، وبيفضل نفسه في إعادة المحاولة
 * - معنى أكواد الـERP: 409 = لسه بيعالج (يتعاد)، 422 = رفض
 * - إن زمن /confirm بيتسجل، لأنه بيقفل صفوف مخزون المخزن
 */
class HttpErpClientTest extends TestCase
{
    use RefreshDatabase;

    private function client(): HttpErpClient
    {
        return new HttpErpClient('https://erp.test', 'test-key', 8, 20, 'at_confirm');
    }

    private function payload(): array
    {
        return [
            'external_id' => '01JEXTERNAL0000000000000A',
            'trader_id' => null,
            'customer' => ['name' => 'عميل تجريبي', 'phone' => '01000000000'],
            'payment_method' => 'cash',
            'total' => 200.0,
            'items' => [['product_id' => 5, 'unit' => 'piece', 'quantity' => 2, 'line_total' => 200.0]],
        ];
    }

    public function test_it_creates_a_draft_then_confirms_it(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'ERP-1', 'status' => 'draft', 'total' => 200], 201),
            'erp.test/sales-orders/ERP-1/confirm' => Http::response([
                'status' => 'confirmed',
                'total' => 200,
                'invoice' => ['number' => 'INV-9', 'status' => 'issued', 'url' => 'https://erp.test/inv/9.pdf'],
            ], 200),
        ]);

        $result = $this->client()->createOrder($this->payload(), '01JEXTERNAL0000000000000A');

        $this->assertSame('ERP-1', $result['erp_order_id']);
        $this->assertSame('confirmed', $result['status']);
        $this->assertSame('INV-9', $result['invoice']['number']);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://erp.test/sales-orders'
            && $request->method() === 'POST'
            && $request->hasHeader('Idempotency-Key', '01JEXTERNAL0000000000000A'));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://erp.test/sales-orders/ERP-1/confirm'
            && $request->hasHeader('Idempotency-Key', '01JEXTERNAL0000000000000A:confirm'));
    }

    public function test_a_409_means_still_processing_and_is_retryable(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'ERP-2', 'status' => 'draft'], 201),
            'erp.test/sales-orders/ERP-2/confirm' => Http::response(['message' => 'in progress'], 409),
        ]);

        $this->expectException(ErpUnavailableException::class);

        $this->client()->createOrder($this->payload(), 'KEY-2');
    }

    public function test_a_422_with_a_stock_code_is_a_final_rejection(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'ERP-3', 'status' => 'draft'], 201),
            'erp.test/sales-orders/ERP-3/confirm' => Http::response(['code' => 'out_of_stock', 'message' => 'not enough'], 422),
        ]);

        try {
            $this->client()->createOrder($this->payload(), 'KEY-3');
            $this->fail('لازم يرفض');
        } catch (ErpRejectedException $rejection) {
            $this->assertSame('out_of_stock', $rejection->reason);
        }
    }

    public function test_a_connection_failure_on_confirm_is_retryable(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'ERP-4', 'status' => 'draft'], 201),
            'erp.test/sales-orders/ERP-4/confirm' => fn () => throw new ConnectionException('timeout'),
        ]);

        $this->expectException(ErpUnavailableException::class);

        $this->client()->createOrder($this->payload(), 'KEY-4');
    }

    public function test_confirm_duration_and_replays_are_logged(): void
    {
        Http::fake([
            'erp.test/sales-orders' => Http::response(['id' => 'ERP-5', 'status' => 'draft'], 201),
            'erp.test/sales-orders/ERP-5/confirm' => Http::response(['status' => 'confirmed'], 200, ['Idempotency-Replayed' => 'true']),
        ]);

        $this->client()->createOrder($this->payload(), 'KEY-5');

        $confirm = IntegrationLog::where('endpoint', '/sales-orders/ERP-5/confirm')->firstOrFail();
        $this->assertNotNull($confirm->duration_ms);
        $this->assertTrue($confirm->replayed);
        $this->assertTrue($confirm->ok);
    }

    public function test_reservation_is_deferred_to_confirm_when_the_erp_has_no_reservation_api(): void
    {
        Http::fake();

        $result = $this->client()->reserve('01JEXTERNAL0000000000000A', [['product_id' => 1, 'quantity' => 1]]);

        $this->assertSame('deferred_to_confirm', $result['status']);
        $this->assertNull($result['reservation_id']);
        Http::assertNothingSent();
    }

    public function test_the_trader_price_and_balance_come_from_the_erp(): void
    {
        Http::fake([
            'erp.test/customers/TRD-77' => Http::response(['name' => 'تاجر', 'creditLimit' => 5000], 200),
            'erp.test/customers/TRD-77/balance' => Http::response(['balance' => 1200], 200),
            'erp.test/customers/TRD-77/prices*' => Http::response(['items' => [['productId' => 5, 'price' => 90]]], 200),
        ]);

        $trader = $this->client()->trader('TRD-77');
        $prices = $this->client()->prices([5], 'TRD-77');

        $this->assertSame(5000.0, $trader['credit_limit']);
        $this->assertSame(1200.0, $trader['balance']);
        $this->assertSame(90, $prices[0]['price']);
    }
}
