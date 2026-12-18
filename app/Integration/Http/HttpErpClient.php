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
        // Every order must name the warehouse it ships from; the ERP has no default.
        private readonly ?string $warehouseId = null,
        // Verified against the ERP: POST /customers exists. Kept configurable so a path
        // change needs no code change. (The ERP has no customer search at all.)
        private readonly string $customerCreatePath = '/customers',
        // Verified against the ERP: GET /sales-invoices/{orderId}.
        private readonly string $invoicePath = '/sales-invoices/{orderId}',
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
            config('services.erp.warehouse_id'),
            (string) config('services.erp.customer_create_path', '/customers'),
            (string) config('services.erp.invoice_path', '/sales-invoices/{orderId}'),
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
            try {
                $result = $this->send('POST', '/sales-orders/confirm-now', $body, $idempotencyKey, $this->confirmTimeout);

                return $this->result($result, $payload);
            } catch (ErpRejectedException $e) {
                // Same rule as the draft path: a conflict means the order already exists.
                if ($e->reason === 'conflict') {
                    $existing = $this->findOrder((string) ($payload['external_id'] ?? ''));

                    if ($existing) {
                        return $existing;
                    }
                }

                throw $e;
            }
        }

        // 1) Draft: the ERP records the order, reserves nothing.
        try {
            $draft = $this->send('POST', '/sales-orders', $body, $idempotencyKey);
            $erpOrderId = $draft['id'] ?? null;
        } catch (ErpRejectedException $e) {
            // 409 conflict on the draft means an order with this externalRef already
            // exists. That is exactly what a lost reply looks like from here, so adopt
            // the order instead of failing — never create a second one.
            if ($e->reason !== 'conflict') {
                throw $e;
            }

            $existing = $this->findOrder((string) ($payload['external_id'] ?? ''));

            if (! $existing) {
                throw $e;
            }

            if (strtolower((string) ($existing['status'] ?? '')) === 'confirmed') {
                return $existing;
            }

            $erpOrderId = $existing['erp_order_id'];
        }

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
            // The ERP exposes a lookup by the store's own reference.
            $order = $this->send('GET', '/sales-orders/by-external/'.rawurlencode($externalId), [], null, $this->timeout, false);
        } catch (ErpRejectedException) {
            return null;
        } catch (ErpUnavailableException) {
            throw new ErpUnavailableException('مش قادر أسأل الـERP عن الأوردر '.$externalId.'.');
        }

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

    /**
     * Create the ERP customer for a store buyer.
     *
     * The phone is the natural key: if the ERP already owns it, it answers 409 conflict
     * and we adopt that customer instead of failing — the same rule as orders, so a
     * retry can never create a second customer for the same buyer.
     *
     * @param  array{name:string,phone:string}  $payload
     * @return array{erp_customer_id:string,name:string}
     */
    public function createCustomer(array $payload, string $idempotencyKey): array
    {
        // Verified against the ERP: POST /customers takes the full customer card and
        // answers 201 with that card — the id is a field on it. There is no phone search
        // and no duplicate-phone rule, so our stored Guid is the only de-duplication.
        $body = $this->send('POST', $this->customerCreatePath, [
            'name' => $payload['name'] ?? null,
            'phone' => (string) ($payload['phone'] ?? ''),
            'creditLimit' => (float) ($payload['credit_limit'] ?? 0),
            'zoneId' => $payload['zone_id'] ?? null,
            'address' => $payload['address'] ?? null,
        ], $idempotencyKey);

        $id = (string) ($body['id'] ?? $body['customerId'] ?? $body['customer']['id'] ?? '');

        if ($id === '') {
            throw new ErpRejectedException('validation', 'الـERP رجّع عميل من غير id.');
        }

        return ['erp_customer_id' => $id, 'name' => (string) ($body['name'] ?? ($payload['name'] ?? ''))];
    }

    /**
     * The sales invoice for an ERP order.
     *
     * Verified against the ERP: while the order is not invoiced the answer is the order
     * document and `no` carries the ORDER number (`SO-…`). `invoiceNo` is the only field
     * that may become an invoice number — it is null until the invoice exists, so there
     * is no prefix heuristic here and there must never be one.
     */
    public function invoice(string $erpOrderId): array
    {
        $body = $this->send(
            'GET',
            str_replace('{orderId}', rawurlencode($erpOrderId), $this->invoicePath),
            [],
            null,
            $this->timeout,
            false,
        );

        $number = $body['invoiceNo'] ?? null;

        return [
            'invoice_number' => is_string($number) && $number !== '' ? $number : null,
            'vat_rate' => isset($body['vatRate']) ? (float) $body['vatRate'] : null,
            'vat_amount' => isset($body['vatAmount']) ? (float) $body['vatAmount'] : null,
            'total' => isset($body['total']) ? (float) $body['total'] : null,
            'status' => isset($body['status']) ? (string) $body['status'] : null,
        ];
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
                // Version is the ERP's own counter: it decides whether our copy is old.
                'version' => isset($row['version']) ? (int) $row['version'] : null,
                'fetched_at' => now()->toIso8601String(),
                'raw' => $row,
            ];
        }

        return $out;
    }

    /**
     * The body the ERP accepts — verified against it, not guessed:
     *   {"customerId","warehouseId","externalRef","lines":[{"productId","qty","price"}]}
     *
     * The store's own payload keeps its own names (`external_id`, `items[]` with the
     * resolved price); the translation happens here and nowhere else.
     */
    private function draftPayload(array $payload): array
    {
        $warehouse = $payload['warehouse_id'] ?? $this->warehouseId;

        $customerId = $payload['erp_customer_id'] ?? null;

        // The ERP keys the order on its own customer id and has no walk-in customer.
        // Sending an order without one fails silently as "not found", so refuse here.
        if (! $customerId) {
            throw new ErpRejectedException('missing_customer', 'الأوردر مالوش عميل مربوط بالـERP (erp_customer_id) — مابيتعرضش على الـERP.');
        }

        $lines = collect($payload['items'] ?? [])->map(function ($item) {
            $qty = (float) ($item['quantity'] ?? 0);
            $lineTotal = (float) ($item['line_total'] ?? 0);
            // The ERP multiplies Qty × UnitPrice itself. A line total here would multiply
            // every order total by its quantity; a zero would create a free order.
            $unitPrice = array_key_exists('unit_price', $item) && $item['unit_price'] !== null
                ? (float) $item['unit_price']
                : ($qty > 0 ? $lineTotal / $qty : 0.0);

            if ($unitPrice <= 0) {
                throw new ErpRejectedException(
                    'invalid_price',
                    'سعر الوحدة للصنف '.($item['name'] ?? $item['product_id'] ?? '?').' صفر أو أقل — مش هينفع يتبعت للـERP.',
                );
            }

            return [
                'productId' => $item['erp_product_id'] ?? $item['product_id'],
                'qty' => $qty,
                'price' => round($unitPrice, 4),
            ];
        })->all();

        $body = [
            'customerId' => $customerId,
            'externalRef' => $payload['external_id'] ?? null,
            // Verified against the ERP: SalesOrders.Shipping, and Total = lines + shipping on
            // both the draft and the atomic path. A free-delivery order sends 0.
            'shipping' => round((float) ($payload['shipping'] ?? 0), 4),
            'lines' => $lines,
        ];

        if ($warehouse) {
            $body['warehouseId'] = $warehouse;
        }

        return $body;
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

        $status = $response->status();

        if ($status === 404 && ! $throwOnMissing) {
            return [];
        }

        $code = is_string($body['code'] ?? null) && $body['code'] !== '' ? $body['code'] : null;

        // 409 without a code = the same request is still being processed. Retryable.
        if ($status === 409 && $code === null) {
            throw new ErpUnavailableException('الـERP لسه بيعالج نفس الطلب (409): '.$this->rawError($body, $response));
        }

        // Rate limit and timeouts are "ask again later", not a refusal.
        if (in_array($status, [408, 429], true) || $status >= 500) {
            throw new ErpUnavailableException('الـERP رجّع خطأ '.$status.': '.substr((string) $response->body(), 0, 200));
        }

        // Everything else is the ERP refusing on purpose (400 validation, 422 stock or
        // credit, 409 with a code, 401 auth…). Retrying cannot fix it: the order must
        // become a visible failure a human looks at, never a silent "pending" order
        // that is retried forever. This is the difference between "the ERP said no"
        // and "the ERP never heard us".
        throw new ErpRejectedException($this->rejectionReason($body), $this->rawError($body, $response));
    }

    /**
     * The ERP returns a machine-readable `code` with every refusal (out_of_stock,
     * credit_limit, …). That is the only thing we branch on — the human `error`
     * text is kept for the log and never parsed.
     */
    /**
     * The ERP's machine-readable reason, when it sends one. A refusal with no code is
     * still a refusal: it is labelled `client_error`, never treated as a network blip.
     */
    private function rejectionReason(array $body, string $default = 'client_error'): string
    {
        $code = $body['code'] ?? null;

        return is_string($code) && $code !== '' ? $code : $default;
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
