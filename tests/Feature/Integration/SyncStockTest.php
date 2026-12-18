<?php

namespace Tests\Feature\Integration;

use App\Integration\ErpClient;
use App\Integration\Testing\FakeErpClient;
use App\Models\Product;
use App\Models\Stock;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The ERP owns stock. This command copies its quantity and its Version counter so
 * the storefront shows what is really there and knows when its copy is older.
 */
class SyncStockTest extends TestCase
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

    public function test_it_copies_quantity_and_version_from_the_erp(): void
    {
        $product = Product::create([
            'name' => 'شوكولاتة داكنة', 'sale_mode' => 'weight', 'retail_price' => 480,
            'erp_product_id' => 'G-1',
        ]);
        app(StockService::class)->setAbsolute($product, 5000, 'opening');

        $this->erp->stockRows = [[
            'product_id' => 'G-1', 'warehouse_id' => 'W-1',
            'quantity' => 6.0, 'reserved' => 1.5, 'available' => 4.5, 'version' => 12,
        ]];

        $this->artisan('nexora:sync-stock')->assertSuccessful();

        $stock = Stock::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(4.5, (float) $stock->quantity, 'المتاح = qty − reserved');
        $this->assertSame(12, $stock->erp_version);
        $this->assertNotNull($stock->erp_version_fetched_at);
    }

    public function test_a_product_without_an_erp_link_is_reported_not_guessed(): void
    {
        Product::create(['name' => 'صنف محلي', 'sale_mode' => 'piece', 'retail_price' => 50]);

        $this->erp->stockRows = [[
            'product_id' => 'G-99', 'warehouse_id' => 'W-1',
            'quantity' => 1.0, 'reserved' => 0.0, 'available' => 1.0, 'version' => 3,
        ]];

        $this->artisan('nexora:sync-stock')
            ->expectsOutputToContain('مش مربوط')
            ->assertSuccessful();

        $stock = Stock::first();
        $this->assertSame(0.0, (float) ($stock->quantity ?? 0), 'مفيش تخمين بالاسم — الصنف مش هيتحدّث');
        $this->assertNull($stock->erp_version ?? null);
    }

    public function test_it_does_nothing_when_the_erp_is_off(): void
    {
        config()->set('services.erp.enabled', false);

        $this->artisan('nexora:sync-stock')->assertSuccessful();

        $this->assertSame(0, Stock::count());
    }
}
