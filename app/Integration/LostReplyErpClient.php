<?php

namespace App\Integration;

/**
 * A client that lets the ERP do the work but never reports back.
 *
 * Used only by `nexora:verify-erp` (ADR-005, check 3) to reproduce the worst
 * real-world failure: the ERP created and confirmed the order, the reply was lost
 * on the way to the store. The store must then retry without creating a second order.
 */
final class LostReplyErpClient implements ErpClient
{
    public function __construct(private readonly ErpClient $inner) {}

    public function reserve(string $externalId, array $items, int $ttlSeconds = 900): array
    {
        return $this->inner->reserve($externalId, $items, $ttlSeconds);
    }

    public function createOrder(array $payload, string $idempotencyKey): array
    {
        $this->inner->createOrder($payload, $idempotencyKey);

        // The order exists in the ERP at this point. The store never hears about it.
        throw new ErpUnavailableException('محاكاة رد ضايع: الـERP أنشأ الأوردر والرد مارجعش للستور.');
    }

    public function findOrder(string $externalId): ?array
    {
        return $this->inner->findOrder($externalId);
    }

    public function cancelOrder(string $externalId, ?string $reason = null): array
    {
        return $this->inner->cancelOrder($externalId, $reason);
    }

    public function createCustomer(array $payload, string $idempotencyKey): array
    {
        return $this->inner->createCustomer($payload, $idempotencyKey);
    }

    public function findCustomerByPhone(string $phone): ?array
    {
        return $this->inner->findCustomerByPhone($phone);
    }

    public function trader(string $erpCustomerId): array
    {
        return $this->inner->trader($erpCustomerId);
    }

    public function stock(?string $warehouseId = null): array
    {
        return $this->inner->stock($warehouseId);
    }
}
