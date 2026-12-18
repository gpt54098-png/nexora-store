<?php

namespace Tests\Feature\Integration;

use App\Integration\ErpClient;
use App\Models\Product;
use App\Models\Trader;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * الأوردر لازم يوصل للـERP بمعرّف الصنف بتاعه هو (GUID)، مش برقم الستور.
 * من غير كده الـERP بيرفض السطر أو — الأسوأ — يخصم من صنف غلط.
 */
class CheckoutPayloadTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int,array<string,mixed>> */
    private array $sent = [];

    private function recordingClient(): ErpClient
    {
        return new class($this->sent) implements ErpClient
        {
            /** @param array<int,array<string,mixed>> $sent */
            public function __construct(public array &$sent) {}

            public function reserve(string $externalId, array $items, int $ttlSeconds = 900): array
            {
                return ['reservation_id' => null, 'status' => 'deferred_to_confirm', 'expires_at' => null];
            }

            public function createOrder(array $payload, string $idempotencyKey): array
            {
                $this->sent[] = $payload;

                return [
                    'erp_order_id' => 'ERP-1',
                    'status' => 'Confirmed',
                    'invoice' => ['number' => 'INV-1', 'status' => 'issued', 'url' => null],
                    'total' => 200.0,
                ];
            }

            public function findOrder(string $externalId): ?array
            {
                return null;
            }

            public function cancelOrder(string $externalId, ?string $reason = null): array
            {
                return [];
            }

            public function createCustomer(array $payload, string $idempotencyKey): array
            {
                return ['erp_customer_id' => 'CUST-1', 'name' => (string) ($payload['name'] ?? '')];
            }


            public function invoice(string $erpOrderId): array
            {
                return ['invoice_number' => null, 'vat_rate' => null, 'vat_amount' => null, 'total' => null, 'status' => null];
            }

            public function trader(string $erpCustomerId): array
            {
                return ['erp_customer_id' => $erpCustomerId, 'name' => '', 'credit_limit' => 0.0, 'balance' => 0.0];
            }

            public function stock(?string $warehouseId = null): array
            {
                return [];
            }
        };
    }

    public function test_the_erp_receives_its_own_product_id_not_the_store_id(): void
    {
        config()->set('services.erp.enabled', true);
        config()->set('services.erp.warehouse_id', 'W1');
        $this->app->instance(ErpClient::class, $this->recordingClient());

        $user = User::create(['name' => 'عميل', 'email' => 'p'.uniqid().'@example.test', 'password' => bcrypt('x')]);
        Trader::create(['name' => 'عميل', 'phone' => '01000000000', 'user_id' => $user->id, 'erp_customer_id' => 'CUST-1', 'is_active' => true]);
        $this->actingAs($user);

        $product = Product::create([
            'name' => 'شيكولاتة تجريبية',
            'sale_mode' => 'piece',
            'retail_price' => 100,
            'erp_product_id' => '8f14e45f-ceea-467a-9f0b-1b2c3d4e5f60',
        ]);
        app(StockService::class)->setAbsolute($product, 10, 'opening');

        $this->postJson('/api/store/orders', [
            'customer_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2]],
        ])->assertStatus(201);

        $this->assertCount(1, $this->sent);
        $line = $this->sent[0]['items'][0];

        $this->assertSame('8f14e45f-ceea-467a-9f0b-1b2c3d4e5f60', $line['erp_product_id']);
        $this->assertSame($product->id, $line['product_id'], 'الرقم المحلي يفضل موجود للمراجعة');
        $this->assertSame(2.0, (float) $line['quantity']);
        $this->assertSame(100.0, (float) $line['unit_price'], 'سعر الوحدة اللي الـERP بيضرب فيه الكمية');
        $this->assertSame('CUST-1', $this->sent[0]['erp_customer_id']);
    }

    public function test_the_verification_command_refuses_to_run_without_erp_credentials(): void
    {
        config()->set('services.erp.base_url', null);
        config()->set('services.erp.api_key', null);

        $this->artisan('nexora:verify-erp')
            ->expectsOutputToContain('--base-url')
            ->assertExitCode(1);
    }
}
