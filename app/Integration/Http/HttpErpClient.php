<?php

namespace App\Integration\Http;

use App\Integration\ErpClient;
use App\Integration\ErpRejectedException;
use App\Integration\ErpUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The real ERP client (ASP.NET Core Minimal APIs, JSON).
 *
 * Two things shape this class:
 *  1. The ERP has no "reserve a basket" API. `POST /sales-orders` creates a DRAFT with
 *     no reservation; the reservation happens on `POST /sales-orders/{id}/confirm`
 *     (row locks + credit check + availability check). So createOrder = draft, then confirm.
 *  2. `/confirm` locks every stock row of the warehouse, not one product row. Under load
 *     that queues, so confirm gets its own timeout, its own retry, and its duration is logged.
 *
 * Idempotency: the ERP stores the key with the full response for POST requests and
 * replays it with `Idempotency-Replayed: true`. The same key with a different body is a
 * 422, and a request still in flight is a 409 that is never retried by them.
 */
class HttpErpClient implements ErpClient
{
    public function __construct(
        private readonly ?string $baseUrl = null,
        private readonly ?string $apiKey = null,
        private readonly int $timeout = 8,
        private readonly int $confirmTimeout = 20,
        private readonly string $reservationMode = 'at_confirm',
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.erp.base_url'),
            config('services.erp.api_key'),
            (int) config('services.erp.timeout', 8),
            (int) config('services.erp.confirm_timeout', 20),
            (string) config('services.erp.reservation_mode', 'at_confirm'),
        );
    }

    /**
     * The ERP reserves at confirm, so there is nothing to reserve up front.
     * Kept so the store works the same way if a reservation API is added later.
     */
    public function reserve(string $externalId, array $items, int $ttlSeconds = 900): array
    {
        if ($this->reservationMode !== 'separate') {
            return ['reservation_id' => null, 'status' => 'deferred_to_confirm', 'expires_at' => null];
        }

        $response = $this->send('POST', '/reservations', [
            'external_id' => $externalId,
            'items' => $items,
            'ttl_seconds' => $ttlSeconds,
        ], $externalId.':reservation');

        return [
            'reservation_id' => $response['reservationId'] ?? $response['reservation_id'] ?? null,
            'status' => $response['status'] ?? 'held',
            'expires_at' => $response['expiresAt'] ?? $response['expires_at'] ?? null,
        ];
    }

    public function createOrder(array $payload, string $idempotencyKey): array
    {
        // 1) Draft: the ERP records the order but reserves nothing.
        $draft = $this->send('POST', '/sales-orders', $this->draftPayload($payload), $idempotencyKey);

        $erpOrderId = $draft['id'] ?? $draft['orderId'] ?? $draft['order_id'] ?? null;

        if (! $erpOrderId) {
            throw new ErpRejectedException('validation', 'الـERP رجع أوردر من غير رقم.');
        }

        // 2) Confirm: row locks + credit check + availability. This is where stock is taken.
        $confirm = $this->send(
            'POST',
            '/sales-orders/'.$erpOrderId.'/confirm',
            [],
            $idempotencyKey.':confirm',
            $this->confirmTimeout,
        );

        return [
            'erp_order_id' => (string) $erpOrderId,
            'status' => $confirm['status'] ?? 'confirmed',
            'total' => (float) ($confirm['total'] ?? $draft['total'] ?? $payload['total'] ?? 0),
            'invoice' => $this->invoice($confirm) ?? $this->invoice($draft),
        ];
    }

    public function findOrder(string $externalId): ?array
    {
        try {
            $response = $this->send('GET', '/sales-orders', ['externalId' => $externalId], null, $this->timeout, false);
        } catch (ErpRejectedException) {
            return null;
        }

        $order = $response['items'][0] ?? $response['orders'][0] ?? $response;

        if (! is_array($order) || empty($order['id'] ?? $order['orderId'] ?? null)) {
            return null;
        }

        return [
            'erp_order_id' => (string) ($order['id'] ?? $order['orderId']),
            'status' => $order['status'] ?? 'confirmed',
            'total' => (float) ($order['total'] ?? 0),
            'invoice' => $this->invoice($order),
        ];
    }

    public function cancelOrder(string $externalId, ?string $reason = null): array
    {
        $response = $this->send('POST', '/sales-orders/cancel', [
            'externalId' => $externalId,
            'reason' => $reason,
        ], $externalId.':cancel');

        return ['status' => $response['status'] ?? 'cancelled'];
    }

    public function trader(string $erpCustomerId): array
    {
        $customer = $this->send('GET', '/customers/'.$erpCustomerId, []);
        $balance = $this->send('GET', '/customers/'.$erpCustomerId.'/balance', [], null, $this->timeout, false);

        return [
            'erp_customer_id' => $erpCustomerId,
            'name' => $customer['name'] ?? '',
            'credit_limit' => (float) ($customer['creditLimit'] ?? $customer['credit_limit'] ?? 0),
            'balance' => (float) ($balance['balance'] ?? $balance['amount'] ?? 0),
        ];
    }

    /** The trader's effective price after customer → price list → wholesale/retail. */
    public function prices(array $productIds, ?string $erpCustomerId = null): array
    {
        if (! $erpCustomerId) {
            return [];
        }

        $response = $this->send('GET', '/customers/'.$erpCustomerId.'/prices', [
            'productIds' => implode(',', $productIds),
        ], null, $this->timeout, false);

        return $response['items'] ?? $response ?? [];
    }

    /** Stock as the ERP sees it: product × warehouse, with reserved/in/out. */
    public function stock(?string $warehouseId = null): array
    {
        $response = $this->send('GET', '/stock', array_filter(['warehouseId' => $warehouseId]), null, $this->timeout, false);

        return $response['items'] ?? $response ?? [];
    }

    private function draftPayload(array $payload): array
    {
        return [
            'externalId' => $payload['external_id'] ?? null,
            'customerId' => $payload['trader_id'] ?? null,
            'customer' => $payload['customer'] ?? [],
            'paymentMethod' => $payload['payment_method'] ?? 'cash',
            'items' => collect($payload['items'] ?? [])->map(fn ($item) => [
                'productId' => $item['product_id'],
                'unit' => $item['unit'],
                'quantity' => $item['quantity'],
                'lineTotal' => $item['line_total'] ?? null,
            ])->all(),
        ];
    }

    private function invoice(array $body): ?array
    {
        $invoice = $body['invoice'] ?? null;

        if (! is_array($invoice)) {
            $number = $body['invoiceNumber'] ?? $body['invoice_number'] ?? null;

            return $number ? ['number' => $number, 'status' => $body['invoiceStatus'] ?? 'issued', 'url' => $body['invoiceUrl'] ?? null] : null;
        }

        return [
            'number' => $invoice['number'] ?? $invoice['invoiceNumber'] ?? '',
            'status' => $invoice['status'] ?? 'issued',
            'url' => $invoice['url'] ?? $invoice['pdfUrl'] ?? null,
        ];
    }

    /**
     * One HTTP call with the ERP's idempotency and error semantics translated into
     * the two exceptions the checkout understands.
     */
    private function send(string $method, string $path, array $payload = [], ?string $idempotencyKey = null, ?int $timeout = null, bool $throwOnMissing = true): array
    {
        if (! $this->baseUrl) {
            throw new ErpUnavailableException('ERP_BASE_URL مش مضبوط.');
        }

        $started = microtime(true);

        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->acceptJson()
            ->asJson()
            ->timeout($timeout ?? $this->timeout)
            ->withHeaders(array_filter([
                'X-Api-Key' => $this->apiKey,
                'Idempotency-Key' => $idempotencyKey,
            ]));

        try {
            /** @var Response $response */
            $response = $method === 'GET'
                ? $request->get($path, $payload)
                : $request->{strtolower($method)}($path, $payload);
        } catch (ConnectionException $e) {
            $this->log($path, $idempotencyKey, null, false, $e->getMessage(), $started);

            throw new ErpUnavailableException('مش قادر أوصل للـERP: '.$e->getMessage());
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $body = $response->json() ?? [];
        $replayed = $response->header('Idempotency-Replayed') === 'true';

        $this->log($path, $idempotencyKey, $response->status(), $response->successful(), null, $started, $replayed);

        if ($response->successful()) {
            return $body;
        }

        // 409 from the ERP means "the same request is still in flight" — retryable, never a rejection.
        if ($response->status() === 409) {
            throw new ErpUnavailableException('الـERP لسه بيعالج نفس الطلب (409). هيعاد المحاولة.');
        }

        if ($response->status() === 422) {
            // Same key with a different body is a programming error, not a stock problem.
            $reason = $body['code'] ?? $body['errorCode'] ?? ($idempotencyKey && str_contains((string) ($body['message'] ?? ''), 'Idempotency') ? 'validation' : 'validation');

            throw new ErpRejectedException($reason, $body['message'] ?? 'الـERP رفض الطلب (422).');
        }

        if ($response->status() === 404 && ! $throwOnMissing) {
            return [];
        }

        throw new ErpUnavailableException('الـERP رجّع خطأ '.$response->status().': '.substr($response->body(), 0, 200));
    }

    private function log(string $path, ?string $key, ?int $status, bool $ok, ?string $error, float $started, bool $replayed = false): void
    {
        try {
            \App\Models\IntegrationLog::create([
                'direction' => 'to_erp',
                'endpoint' => $path,
                'idempotency_key' => $key,
                'status_code' => $status,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'replayed' => $replayed,
                'ok' => $ok,
                'error' => $error ? substr($error, 0, 490) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('integration log failed: '.$e->getMessage());
        }
    }
}
