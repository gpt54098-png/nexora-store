<?php

namespace Tests\Feature\Integration;

use App\Integration\ErpClient;
use App\Integration\Http\HttpErpClient;
use App\Integration\Testing\FakeErpClient;
use App\Models\Order;
use App\Services\InvoiceSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * الفاتورة بتتصدر من الـERP عند التسليم، مش عند الشراء.
 * القاعدة اللي بتحمي الحسابات: رقم الفاتورة هو `invoiceNo` بس — `no` بيرجع رقم الأوردر
 * لما مفيش فاتورة، فتخزينه معناه رقم أوردر مسجّل كفاتورة ضريبية.
 */
class InvoiceSyncTest extends TestCase
{
    use RefreshDatabase;

    private FakeErpClient $erp;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.erp.enabled', true);
        $this->erp = new FakeErpClient;
        $this->app->instance(ErpClient::class, $this->erp);
    }

    private function deliveredOrder(): Order
    {
        return Order::create([
            'number' => 'SO-261218-00001',
            'external_id' => '01MA0000000000000000000001',
            'channel' => 'online',
            'status' => 'delivered',
            'sync_state' => 'confirmed',
            'erp_order_id' => '01a28a04-4642-754b-87ed-06b27144c01c',
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'subtotal' => 900.0,
            'total' => 900.0,
            'payment_method' => 'cash',
        ]);
    }

    public function test_an_order_with_no_invoice_yet_stores_nothing(): void
    {
        $order = $this->deliveredOrder();

        $result = app(InvoiceSyncService::class)->pull($order);

        $this->assertSame('waiting', $result);
        $order->refresh();
        $this->assertNull($order->invoice_number, 'مفيش فاتورة = مفيش رقم، مش رقم فاضي');
        $this->assertNull($order->invoice_status);
    }

    public function test_an_invoiced_order_stores_the_erp_invoice_number_and_shows_it(): void
    {
        $order = $this->deliveredOrder();
        $this->erp->invoices[$order->erp_order_id] = 'INV-261218-A9984F';

        $this->assertSame('invoiced', app(InvoiceSyncService::class)->pull($order));

        $order->refresh();
        $this->assertSame('INV-261218-A9984F', $order->invoice_number);
        $this->assertSame('issued', $order->invoice_status);

        // وبتبان للعميل في متابعة الطلب.
        $this->getJson('/api/store/orders/SO-261218-00001?phone=01000000000')
            ->assertStatus(200)
            ->assertJsonPath('order.invoice.number', 'INV-261218-A9984F');
    }

    public function test_a_forbidden_lookup_does_not_crash_and_shows_no_invoice(): void
    {
        // scope ناقص = 403. ده مش عطل في الأوردر: بيتسجل ويتخطى، والإيصال بيفضل سليم.
        $order = $this->deliveredOrder();
        $this->erp->invoiceForbidden = true;

        $this->artisan('nexora:sync-invoices')->assertExitCode(0);

        $order->refresh();
        $this->assertNull($order->invoice_number);

        $this->getJson('/api/store/orders/SO-261218-00001?phone=01000000000')
            ->assertStatus(200)
            ->assertJsonPath('order.invoice', null);
    }

    public function test_the_order_number_is_never_used_as_an_invoice_number(): void
    {
        // الشكل الحقيقي قبل الفوترة: no فيه رقم الأوردر، وinvoiceNo فاضي.
        Http::fake([
            'erp.test/sales-invoices/*' => Http::response([
                'no' => 'SO-261218-3167BE',
                'invoiceNo' => null,
                'vatAmount' => 0,
                'vatRate' => 0,
                'status' => 'Confirmed',
            ], 200),
        ]);

        $client = new HttpErpClient('https://erp.test', 'k', 8, 20, 'at_confirm', 'draft_confirm', 'W1');
        $invoice = $client->invoice('01a28a04-4642-754b-87ed-06b27144c01c');

        $this->assertNull($invoice['invoice_number'], '`no` عمره ما يبقى رقم فاتورة');
        $this->assertSame(0.0, $invoice['vat_amount'], 'الضريبة صفر قبل الإصدار');
    }

    public function test_a_prefixed_no_without_invoice_no_is_still_not_an_invoice(): void
    {
        // ولا حتى لو `no` شكله رقم فاتورة: مفيش heuristic، الحقل الوحيد هو invoiceNo.
        Http::fake([
            'erp.test/sales-invoices/*' => Http::response(['no' => 'INV-261218-AAAAAA', 'status' => 'Invoiced'], 200),
        ]);

        $client = new HttpErpClient('https://erp.test', 'k', 8, 20, 'at_confirm', 'draft_confirm', 'W1');

        $this->assertNull($client->invoice('x')['invoice_number']);
    }

    public function test_an_invoiced_document_maps_invoice_no_and_vat(): void
    {
        Http::fake([
            'erp.test/sales-invoices/*' => Http::response([
                'no' => 'INV-261218-A9984F',
                'invoiceNo' => 'INV-261218-A9984F',
                'vatRate' => 14.0,
                'vatAmount' => 110.53,
                'total' => 900.0,
                'status' => 'Invoiced',
            ], 200),
        ]);

        $client = new HttpErpClient('https://erp.test', 'k', 8, 20, 'at_confirm', 'draft_confirm', 'W1');
        $invoice = $client->invoice('01a28a04-4642-754b-87ed-06b27144c01c');

        $this->assertSame('INV-261218-A9984F', $invoice['invoice_number']);
        $this->assertSame(14.0, $invoice['vat_rate']);
        $this->assertSame(110.53, $invoice['vat_amount']);
    }

    public function test_the_command_reports_counts_and_skips_when_the_erp_is_off(): void
    {
        config()->set('services.erp.enabled', false);

        $this->artisan('nexora:sync-invoices')
            ->expectsOutputToContain('مش مفعّل')
            ->assertExitCode(0);
    }
}
