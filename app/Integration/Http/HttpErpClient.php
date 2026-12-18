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
 * The real ERP client — ASP.NET Core Minimal APIs, camelCase JSON.
 *
 * Shapes verified against the ERP (١٨/١٢/٢٠٢٦):
 *   POST /sales-orders            -> 201 {"id":"<uuid>","no":"SO-…","total":150,"status":"Draft"}
 *   POST /sales-orders/{id}/confirm -> 200 {"id":"<uuid>","no":"…","status":"Confirmed","total":50,"cogsTotal":0}
 *   422 refusal                    -> {"error":"Insufficient available stock to reserve"}  (single field, no code)
 *   GET  /customers/{id}/prices    -> [{"productId":"<guid>","price":125.0}]  (special prices ONLY)
 *   GET  /stock                    -> {"productId","warehouseId","qty","reserved","incoming","outgoing",…}
 *
 * Three things shape this class:
 *  1. There is no "reserve a basket" API. `POST /sales-orders` is a DRAFT with no
 *     reservation; stock is taken on `/confirm` (row locks + credit + availability).
 *  2. `/confirm` locks every stock row of the warehouse, so it gets its own timeout and
 *     its duration is logged — that number is what tells us when it starts to queue.
 *  3. `GET /stock` has no `available`: the ERP sends qty and reserved, we subtract.
 */
class HttpErpClient implements ErpClient
{
    public function __construct(
        private readonly ?string $baseUrl = null,
        private readonly ?string $apiKey = null,
        private readonly int $timeout = 8,
        private readonly int $confirmTimeout = 20,
        private readonly string $reservationMode = 'at_confirm',
        // 'draft_confirm' (default) or 'confirm_now' once the ERP ships /confirm-now.
        private readonly string $orderMode = 'draft_confirm',
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.erp.base_url'),
            config('services.erp.api_key'),
            (int) config('services.erp.timeout', 8),
            (int) config('services.erp.confirm_timeout', 20),
            (string) config('services.erp.reservation_mode', 'at_confirm'),
            (string) config('services.erp.order_mode', 'draft_confirm'),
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
            'externalId' => $externalId,
            'items' => $items,
            'ttlSeconds' => $ttlSeconds,
        ], $externalId.':reservation');

        return [
            'reservation_id' => $response['reservationId'] ?? null,
            'status' => $response['status'] ?? 'held',
            'expires_at' => $response['expiresAt'] ?? null,
        ];
    }

    public function createOrder(array $payload, string $idempotencyKey): array
    {
        $body = $this->draftPayload($payload);

        // The ERP is adding an atomic create+confirm endpoint. Until it is live the
        // default stays draft → confirm; the switch is one config value, no code change.
        if ($this->orderMode === 'confirm_now') {
            $result = $this->send('POST', '/sales-orders/confirm-now', $body, $idempotencyKey, $this->confirmTimeout);

            return $this->result($result, $payload);
        }

        // 1) Draft: the ERP records the order, reserves nothing.
        $draft = $this->send('POST', '/sales-orders', $body, $idempotencyKey);

        $erpOrderId = $draft['id'] ?? null;

        if (! $erpOrderId) {
            throw new ErpRejectedException('validation', 'الـERP رجع أوردر من غير id.');
        }

        // 2) Confirm: row locks + credit + availability. This is where stock is taken.
        $confirm = $this->send(
            'POST',
            '/sales-orders/'.$erpOrderId.'/confirm',
            [],
            $idempotencyKey.':confirm',
            $this->confirmTimeout,
        );

        return $this->result($confirm + ['id' => $erpOrderId], $payload);
    }

    /** @param array<string,mixed> $body */
    private function result(array $body, array $payload): array
    {
        return [
            'erp_order_id' => (string) ($body['id'] ?? ''),
            'erp_order_no' => $body['no'] ?? null,
            'status' => $body['status'] ?? 'Confirmed',
            'total' => (float) ($body['total'] ?? $payload['total'] ?? 0),
            // The ERP issues invoices itself; the store never invents a number (ADR-002).
            'invoice' => is_array($body['invoice'] ?? null) ? $body['invoice'] : null,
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

        if (! is_array($order) || empty($order['id'])) {
            return null;
        }

        return [
            'erp_order_id' => (string) $order['id'],
            'erp_order_no' => $order['no'] ?? null,
            'status' => $order['status'] ?? 'Confirmed',
            'total' => (float) ($order['total'] ?? 0),
            'invoice' => is_array($order['invoice'] ?? null) ? $order['invoice'] : null,
        ];
    }

    public function cancelOrder(string $externalId, ?string $reason = null): array
    {
        $response = $this->send('POST', '/sales-orders/cancel', [
            'externalId' => $externalId,
            'reason' => $reason,
        ], $externalId.':cancel');

        return ['status' => $response['status'] ?? 'Cancelled'];
    }

    public function trader(string $erpCustomerId): array
    {
        $customer = $this->send('GET', '/customers/'.$erpCustomerId, []);
        $balance = $this->send('GET', '/customers/'.$erpCustomerId.'/balance', [], null, $this->timeout, false);

        return [
            'erp_customer_id' => $erpCustomerId,
            'name' => $customer['name'] ?? '',
            'credit_limit' => (float) ($customer['creditLimit'] ?? 0),
            'balance' => (float) ($balance['balance'] ?? 0),
        ];
    }

    /**
     * Effective prices for a trader: customer price → wholesale → retail.
     *
     * `GET /customers/{id}/prices` returns ONLY special prices, so an empty answer means
     * "no special prices", not "no prices". The base prices come from `GET /products`
     * (`sellPrice` retail, `wholesalePrice`). Without this merge the trader sees zero.
     *
     * @return array<string,array{product_id:string,price:?float,source:string}>
     */
    public function prices(array $productIds, ?string $erpCustomerId = null): array
    {
        if (! $erpCustomerId) {
            return [];
        }

        $special = [];
        try {
            $rows = $this->send('GET', '/customers/'.$erpCustomerId.'/prices', [], null, $this->timeout, false);
            foreach (($rows['items'] ?? $rows) as $row) {
                if (is_array($row) && isset($row['productId'])) {
                    $special[(string) $row['productId']] = (float) ($row['price'] ?? 0);
                }
            }
        } catch (ErpUnavailableException) {
            // Fall through to base prices: a trader must never see an empty price list
            // because one endpoint was down.
        }

        $base = [];
        $products = $this->send('GET', '/products', [], null, $this->timeout, false);
        foreach (($products['items'] ?? $products) as $row) {
            if (! is_array($row) || ! isset($row['id'])) {
                continue;
            }
            $base[(string) $row['id']] = [
                'retail' => $row['sellPrice'] ?? null,
                'wholesale' => $row['wholesalePrice'] ?? null,
            ];
        }

        $out = [];
        foreach ($productIds as $id) {
            $id = (string) $id;

            if (isset($special[$id])) {
                $out[$id] = ['product_id' => $id, 'price' => $special[$id], 'source' => 'customer'];
            } elseif (isset($base[$id]['wholesale'])) {
                $out[$id] = ['product_id' => $id, 'price' => (float) $base[$id]['wholesale'], 'source' => 'wholesale'];
            } elseif (isset($base[$id]['retail'])) {
                $out[$id] = ['product_id' => $id, 'price' => (float) $base[$id]['retail'], 'source' => 'retail'];
            } else {
                $out[$id] = ['product_id' => $id, 'price' => null, 'source' => 'missing'];
            }
        }

        return $out;
    }

    /**
     * Stock as the ERP sees it, product × warehouse. There is no `available` field in
     * the ERP response — available = qty − reserved, computed here (ADR-004).
     *
     * @return array<int,array{product_id:string,warehouse_id:string,quantity:float,reserved:float,available:float,version:?int,raw:array}>
     */
    public function stock(?string $warehouseId = null): array
    {
        $response = $this->send('GET', '/stock', array_filter(['warehouseId' => $warehouseId]), null, $this->timeout, false);

        $rows = $response['items'] ?? $response;
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['productId'])) {
                continue;
            }

            $qty = (float) ($row['qty'] ?? 0);
            $reserved = (float) ($row['reserved'] ?? 0);

            $out[] = [
                'product_id' => (string) $row['productId'],
                'warehouse_id' => (string) ($row['warehouseId'] ?? ''),
                'quantity' => $qty,
                'reserved' => $reserved,
                'available' => $qty - $reserved,
                // The ERP is adding a Version column; used to detect a stale copy only.
                'version' => isset($row['version']) ? (int) $row['version'] : null,
                'raw' => $row,
            ];
        }

        return $out;
    }

    private function draftPayload(array $payload): array
    {
        return [
            'externalId' => $payload['external_id'] ?? null,
            'customerId' => $payload['trader_id'] ?? null,
            'customer' => $payload['customer'] ?? [],
            'paymentMethod' => $payload['payment_method'] ?? 'cash',
            'items' => collect($payload['items'] ?? [])->map(fn ($item) => [
                'productId' => $item['erp_product_id'] ?? $item['product_id'],
                'unit' => $item['unit'],
                'quantity' => $item['quantity'],
                'lineTotal' => $item['line_total'] ?? null,
            ])->all(),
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

        $body = $response->json() ?? [];
        $replayed = strtolower((string) $response->header('Idempotent-Replay')) === 'true';

        $this->log(
            $path,
            $idempotencyKey,
            $response->status(),
            $response->successful(),
            // The raw ERP answer is kept: with a single `error` field and no code, this
            // text is the only way to review what the ERP actually refused.
            $response->successful() ? null : $this->rawError($body, $response),
            $started,
            $replayed,
        );

        if ($response->successful()) {
            return $body;
        }

        // 409 = the same request is still being processed. Retryable, never a rejection.
        if ($response->status() === 409) {
            throw new ErpUnavailableException('الـERP لسه بيعالج نفس الطلب (409): '.$this->rawError($body, $response));
        }

        if ($response->status() === 422) {
            throw new ErpRejectedException($this->rejectionReason($body), $this->rawError($body, $response));
        }

        if ($response->status() === 404 && ! $throwOnMissing) {
            return [];
        }

        throw new ErpUnavailableException('الـERP رجّع خطأ '.$response->status().': '.substr($response->body(), 0, 200));
    }

    /**
     * The ERP sends one `error` string for every refusal — stock refusals in English,
     * credit refusals in Arabic — so there is no field to branch on.
     *
     * TODO: temporary. The ERP is adding `code` next to `error` (out_of_stock,
     * credit_limit, …). When it arrives, `code` wins and this text matching goes away.
     * Do not extend the phrase lists below in the meantime; log the raw text instead.
     */
    private function rejectionReason(array $body): string
    {
        if (! empty($body['code'])) {
            return (string) $body['code'];
        }

        $text = mb_strtolower((string) ($body['error'] ?? $body['message'] ?? ''));

        return match (true) {
            str_contains($text, 'stock'), str_contains($text, 'reserve'), str_contains($text, 'available') => 'out_of_stock',
            str_contains($text, 'credit'), str_contains($text, 'ائتمان'), str_contains($text, 'رصيد'), str_contains($text, 'مديون') => 'credit_limit',
            default => 'rejected',
        };
    }

    private function rawError(array $body, Response $response): string
    {
        $text = $body['error'] ?? $body['message'] ?? null;

        return is_string($text) && $text !== '' ? $text : substr((string) $response->body(), 0, 400);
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
                'error' => $error ? mb_substr($error, 0, 480) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('integration log failed: '.$e->getMessage());
        }
    }
}
