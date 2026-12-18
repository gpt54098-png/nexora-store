<?php

namespace App\Integration\Testing;

use App\Integration\ErpClient;
use App\Integration\ErpRejectedException;
use App\Integration\ErpUnavailableException;

/**
 * A stand-in ERP for tests. It behaves like the real one on the points that matter:
 * it remembers orders by external id (so a retry cannot duplicate), it can be down,
 * it can lose a reply after accepting the order, and it can refuse for stock or credit.
 */
class FakeErpClient implements ErpClient
{
    /** @var array<string,array> external_id => order */
    public array $orders = [];

    /** @var array<string,string> external_id => reservation_id */
    public array $reservations = [];

    /** null | 'down' | 'out_of_stock' | 'credit' */
    public ?string $failWith = null;

    /** Accept the order, then fail on the way back (the reply is lost in the network). */
    public bool $loseReply = false;

    public bool $issueInvoice = true;

    public int $calls = 0;

    /** @var array<string,array{erp_customer_id:string,name:string,phone:string}> phone => customer */
    public array $customers = [];

    /** Make customer creation fail as the ERP would when the phone already exists. */
    public bool $rejectDuplicateCustomer = true;

    public function reserve(string $externalId, array $items, int $ttlSeconds = 900): array
    {
        $this->guard();

        $this->reservations[$externalId] = 'RSV-'.substr($externalId, -6);

        return ['reservation_id' => $this->reservations[$externalId], 'status' => 'held', 'expires_at' => null];
    }

    public function createOrder(array $payload, string $idempotencyKey): array
    {
        $this->calls++;
        $this->guard();

        // Idempotency: the same key returns the same order, it never creates a second one.
        if (isset($this->orders[$idempotencyKey])) {
            return $this->orders[$idempotencyKey];
        }

        $order = [
            'erp_order_id' => 'ERP-'.str_pad((string) (count($this->orders) + 1), 5, '0', STR_PAD_LEFT),
            'status' => 'confirmed',
            'total' => (float) collect($payload['items'])->sum(fn ($item) => (float) ($item['line_total'] ?? 0))
                + (float) ($payload['shipping'] ?? 0),
            'invoice' => $this->issueInvoice
                ? ['number' => 'INV-2026-000123', 'status' => 'issued', 'url' => 'https://erp.example/invoices/INV-2026-000123.pdf']
                : null,
        ];

        $this->orders[$idempotencyKey] = $order;

        if ($this->loseReply) {
            throw new ErpUnavailableException('الرد ضاع في الشبكة بعد ما الـERP استلم الأوردر.');
        }

        return $order;
    }

    public function findOrder(string $externalId): ?array
    {
        $this->guard();

        return $this->orders[$externalId] ?? null;
    }

    public function cancelOrder(string $externalId, ?string $reason = null): array
    {
        $this->guard();

        if (isset($this->orders[$externalId])) {
            $this->orders[$externalId]['status'] = 'cancelled';
        }

        return ['status' => 'cancelled'];
    }

    /** @var array<int,array> rows returned by stock() */
    public array $stockRows = [];

    public function stock(?string $warehouseId = null): array
    {
        $this->guard();

        return $this->stockRows;
    }

    public function createCustomer(array $payload, string $idempotencyKey): array
    {
        $this->guard();

        $phone = (string) ($payload['phone'] ?? '');

        if ($this->rejectDuplicateCustomer && isset($this->customers[$phone])) {
            throw new ErpRejectedException('conflict', 'Customer with this phone already exists.');
        }

        $customer = [
            'erp_customer_id' => 'CUST-'.str_pad((string) (count($this->customers) + 1), 4, '0', STR_PAD_LEFT),
            'name' => (string) ($payload['name'] ?? ''),
            'phone' => $phone,
        ];

        $this->customers[$phone] = $customer;

        return ['erp_customer_id' => $customer['erp_customer_id'], 'name' => $customer['name']];
    }


    /** Set to make the invoice endpoint answer 403 forbidden (missing scope). */
    public bool $invoiceForbidden = false;

    /** @var array<string,string> erp_order_id => invoice number */
    public array $invoices = [];

    public function invoice(string $erpOrderId): array
    {
        $this->guard();

        if ($this->invoiceForbidden) {
            throw new ErpRejectedException('forbidden', 'Forbidden');
        }

        $number = $this->invoices[$erpOrderId] ?? null;

        return [
            'invoice_number' => $number,
            'vat_rate' => $number ? 14.0 : 0.0,
            'vat_amount' => $number ? 110.53 : 0.0,
            'total' => 900.0,
            'status' => $number ? 'Invoiced' : 'Confirmed',
        ];
    }

    public function trader(string $erpCustomerId): array
    {
        $this->guard();

        return ['erp_customer_id' => $erpCustomerId, 'name' => 'تاجر تجريبي', 'credit_limit' => 5000.0, 'balance' => 0.0];
    }

    private function guard(): void
    {
        match ($this->failWith) {
            'down' => throw new ErpUnavailableException('الـERP مش متاح دلوقتي.'),
            'out_of_stock' => throw new ErpRejectedException('out_of_stock', 'الصنف خلص في المخزن.'),
            'credit' => throw new ErpRejectedException('credit_limit', 'حد الائتمان اتعدى.'),
            default => null,
        };
    }
}
