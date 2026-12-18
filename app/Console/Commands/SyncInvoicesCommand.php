<?php

namespace App\Console\Commands;

use App\Services\InvoiceSyncService;
use Illuminate\Console\Command;

/**
 * Fetch sales invoices for orders the ERP has already invoiced.
 *
 * Nothing happens at checkout: the ERP invoices at delivery, so this command runs later.
 */
class SyncInvoicesCommand extends Command
{
    protected $signature = 'nexora:sync-invoices {--limit=50}';

    protected $description = 'سحب أرقام فواتير الـERP للأوردرات اللي اتسلّمت';

    public function handle(InvoiceSyncService $invoices): int
    {
        if (! config('services.erp.enabled')) {
            $this->warn('الـERP مش مفعّل (ERP_ENABLED=false) — مفيش فواتير تتسحب.');

            return self::SUCCESS;
        }

        $counts = $invoices->pullDelivered((int) $this->option('limit'));

        $this->info(sprintf(
            'اتفحص: %d · اتفوتر: %d · لسه: %d · اتخطى: %d',
            $counts['checked'],
            $counts['invoiced'],
            $counts['waiting'],
            $counts['skipped'],
        ));

        return self::SUCCESS;
    }
}
