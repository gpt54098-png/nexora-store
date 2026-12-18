<?php

namespace App\Integration;

/**
 * Bound when no ERP is configured. Any call fails as "unavailable", which the
 * checkout turns into a pending order instead of a lost sale.
 */
class NullErpClient implements ErpClient
{
    public function reserve(string $externalId, array $items, int $ttlSeconds = 900): array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }

    public function createOrder(array $payload, string $idempotencyKey): array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }

    public function findOrder(string $externalId): ?array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }

    public function cancelOrder(string $externalId, ?string $reason = null): array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }

    public function createCustomer(array $payload, string $idempotencyKey): array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }

    public function findCustomerByPhone(string $phone): ?array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }

    public function trader(string $erpCustomerId): array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }

    public function stock(?string $warehouseId = null): array
    {
        throw new ErpUnavailableException('مفيش ERP مربوط.');
    }
}
