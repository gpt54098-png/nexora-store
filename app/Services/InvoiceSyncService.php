<?php

namespace App\Services;

use App\Integration\ErpClient;
use App\Integration\ErpRejectedException;
use App\Integration\ErpUnavailableException;
use App\Models\Order;
use Illuminate\Support\Facades\Log;

/**
 * Pull the sales invoice for orders the ERP has already invoiced.
 *
 * The ERP invoices when the goods are delivered (Draft → Confirmed → … → Delivered →
 * Invoiced), so there is nothing to fetch at checkout. This runs later, on the orders the
 * store has marked delivered, and stores the number the ERP issued.
 *
 * Rules, all of them from the ERP's own shape:
 *  - only `invoiceNo` may become an invoice number; it is null until an invoice exists;
 *  - `no` is never read here — it falls back to the order number, so storing it would
 *    file an order number as a tax invoice;
 *  - no invoice means nothing is stored and nothing is shown: no placeholder, no dash;
 *  - a missing scope (403) or an unreachable ERP is logged and skipped, never thrown at
 *    the buyer's receipt.
 */
final class InvoiceSyncService
{
    public function __construct(private readonly ErpClient $erp) {}

    /** @return array{checked:int,invoiced:int,waiting:int,skipped:int} */
    public function pullDelivered(int $limit = 50): array
    {
        $orders = Order::query()
            ->whereNotNull('erp_order_id')
            ->whereNull('invoice_number')
            ->where('status', 'delivered')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $counts = ['checked' => 0, 'invoiced' => 0, 'waiting' => 0, 'skipped' => 0];

        foreach ($orders as $order) {
            $counts['checked']++;
            $result = $this->pull($order);

            match ($result) {
                'invoiced' => $counts['invoiced']++,
                'waiting' => $counts['waiting']++,
                default => $counts['skipped']++,
            };
        }

        return $counts;
    }

    /** @return string invoiced|waiting|skipped */
    public function pull(Order $order): string
    {
        if (! $order->erp_order_id) {
            return 'skipped';
        }

        try {
            $invoice = $this->erp->invoice($order->erp_order_id);
        } catch (ErpRejectedException $e) {
            // 403 forbidden (missing scope) is a configuration problem, not a buyer problem.
            Log::warning('invoice lookup refused for order '.$order->number.': '.$e->getMessage());

            return 'skipped';
        } catch (ErpUnavailableException $e) {
            Log::warning('invoice lookup unavailable for order '.$order->number.': '.$e->getMessage());

            return 'skipped';
        }

        $number = $invoice['invoice_number'] ?? null;

        if (! $number) {
            // Not invoiced yet. Store nothing — an empty invoice number is a lie.
            return 'waiting';
        }

        $order->update([
            'invoice_number' => $number,
            'invoice_status' => 'issued',
            'invoice_url' => null,
        ]);

        return 'invoiced';
    }
}
