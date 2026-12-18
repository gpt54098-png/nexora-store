<?php

namespace App\Console\Commands;

use App\Services\CheckoutService;
use Illuminate\Console\Command;

class SyncOrdersCommand extends Command
{
    protected $signature = 'nexora:sync-orders {--limit=50}';

    protected $description = 'إعادة محاولة الأوردرات المعلّقة مع الـERP (idempotent: نفس المفتاح)';

    public function handle(CheckoutService $checkout): int
    {
        $result = $checkout->syncPending((int) $this->option('limit'));

        $this->info(sprintf('اتأكد: %d · لسه معلّق: %d', $result['confirmed'], $result['pending']));

        return self::SUCCESS;
    }
}
