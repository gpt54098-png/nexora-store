<?php

namespace App\Integration;

/**
 * Everything the store needs from the ERP, as an interface.
 *
 * The store never talks to the ERP directly: it asks this contract. That keeps the
 * order flow testable (a fake) and lets the real HTTP adapter change without
 * touching business rules.
 */
interface ErpClient
{
    /**
     * Hold stock in the ERP for a store order.
     *
     * @return array{reservation_id:string,status:string,expires_at:?string}
     *
     * @throws ErpUnavailableException when the ERP cannot be reached
     * @throws ErpRejectedException when the ERP refuses (stock, credit, validation)
     */
    public function reserve(string $externalId, array $items, int $ttlSeconds = 900): array;

    /**
     * Create the sales order in the ERP. Idempotent by $externalId.
     *
     * @return array{erp_order_id:string,status:string,invoice:?array{number:string,status:string,url:?string},total:float}
     */
    public function createOrder(array $payload, string $idempotencyKey): array;

    /** Look an order up by the store's external id, or null when the ERP has no such order. */
    public function findOrder(string $externalId): ?array;

    public function cancelOrder(string $externalId, ?string $reason = null): array;

    /**
     * The sales invoice for an ERP order, once the ERP has issued one.
     *
     * The ERP answers with the order document while the order is not invoiced yet, and
     * its `no` field then falls back to the order number (`SO-…`). Only `invoiceNo` may
     * ever become an invoice number: it is null until the invoice exists.
     *
     * @return array{invoice_number:?string,vat_rate:?float,vat_amount:?float,total:?float,status:?string}
     */
    public function invoice(string $erpOrderId): array;

    /**
     * Create the ERP customer for a store buyer (auto-provision at first checkout).
     *
     * Idempotent by $idempotencyKey; when the ERP already has a customer for that
     * phone it must answer with a conflict and the caller adopts the existing one.
     *
     * @param  array{name:string,phone:string}  $payload
     * @return array{erp_customer_id:string,name:string}
     *
     * @throws ErpUnavailableException when the ERP cannot be reached
     * @throws ErpRejectedException when the ERP refuses
     */
    public function createCustomer(array $payload, string $idempotencyKey): array;


    /** @return array{erp_customer_id:string,name:string,credit_limit:float,balance:float} */
    public function trader(string $erpCustomerId): array;

    /**
     * Stock as the ERP sees it: product × warehouse, with `available` already
     * computed from qty − reserved and the ERP's `version` counter.
     *
     * @return array<int,array{product_id:string,warehouse_id:string,quantity:float,reserved:float,available:float,version:?int}>
     */
    public function stock(?string $warehouseId = null): array;
}
