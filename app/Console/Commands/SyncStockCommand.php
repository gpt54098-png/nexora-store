<?php

namespace App\Console\Commands;

use App\Integration\ErpClient;
use App\Integration\ErpUnavailableException;
use App\Models\Product;
use App\Models\Stock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Refresh the store's stock copy from the ERP.
 *
 * The ERP owns stock (ADR-001). This command does not move stock: it copies the
 * ERP's quantity and its `Version` counter, so the storefront can show what is
 * really there and say when its copy is older than the ERP's.
 */
class SyncStockCommand extends Command
{
    protected $signature = 'nexora:sync-stock {--warehouse= : كود المخزن لو الـERP فيه أكتر من مخزن}';

    protected $description = 'تحديث نسخة المخزون من الـERP (كمية + Version)';

    public function handle(ErpClient $erp): int
    {
        if (! config('services.erp.enabled')) {
            $this->warn('الـERP مش مفعّل (ERP_ENABLED=false) — المخزون المحلي هو المصدر.');

            return self::SUCCESS;
        }

        try {
            $rows = $erp->stock($this->option('warehouse'));
        } catch (ErpUnavailableException $e) {
            Log::warning('stock sync failed: '.$e->getMessage());
            $this->error('مش قادر أجيب المخزون من الـERP: '.$e->getMessage());

            return self::FAILURE;
        }

        $updated = 0;
        $unmatched = 0;

        foreach ($rows as $row) {
            $product = Product::query()->where('erp_product_id', $row['product_id'])->first();

            if (! $product) {
                $unmatched++;

                continue;
            }

            Stock::query()->updateOrCreate(
                ['product_id' => $product->id],
                [
                    'quantity' => $row['available'],
                    'erp_version' => $row['version'] ?? null,
                    'erp_version_fetched_at' => now(),
                ],
            );

            $updated++;
        }

        $this->info('اتحدّث '.$updated.' صنف'.($unmatched ? '، و'.$unmatched.' صنف في الـERP مش مربوط بالستور.' : '.'));

        return self::SUCCESS;
    }
}
