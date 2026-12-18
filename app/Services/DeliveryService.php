<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\ShippingZone;

/**
 * What delivery costs for a given area, and whether the order clears that area's minimum.
 *
 * The buyer sees the same numbers before committing (the zone table on the storefront),
 * so the quote here must be the one rule — not a second implementation of it.
 */
final class DeliveryService
{
    /** Occasion/event orders take a deposit: the goods are made for a date that cannot be resold. */
    public const OCCASION_DEPOSIT_PERCENT = 25;

    /**
     * @return array{zone:?ShippingZone,fee:float,free_over:?float,min_order:float,subtotal:float,shortfall:float,is_free:bool}
     */
    public function quote(?int $zoneId, float $subtotal): array
    {
        $zone = $zoneId
            ? ShippingZone::query()->where('is_active', true)->find($zoneId)
            : null;

        if (! $zone) {
            return [
                'zone' => null,
                'fee' => 0.0,
                'free_over' => null,
                'min_order' => 0.0,
                'subtotal' => round($subtotal, 2),
                'shortfall' => 0.0,
                'is_free' => false,
            ];
        }

        $freeOver = $zone->free_over !== null ? (float) $zone->free_over : null;
        $isFree = $freeOver !== null && $subtotal >= $freeOver;
        $minOrder = (float) $zone->min_order;

        return [
            'zone' => $zone,
            'fee' => $isFree ? 0.0 : round((float) $zone->fee, 2),
            'free_over' => $freeOver,
            'min_order' => $minOrder,
            'subtotal' => round($subtotal, 2),
            'shortfall' => max(0.0, round($minOrder - $subtotal, 2)),
            'is_free' => $isFree,
        ];
    }

    /** @throws BusinessException when the order is below the area's minimum */
    public function assertMinimum(array $quote): void
    {
        if ($quote['shortfall'] <= 0) {
            return;
        }

        $zone = $quote['zone'];

        throw new BusinessException(sprintf(
            'الحد الأدنى للطلب في «%s» هو %s ج.م — ناقصك %s ج.م.',
            $zone?->name ?? '',
            $this->money($quote['min_order']),
            $this->money($quote['shortfall']),
        ));
    }

    /** Occasion orders take a percentage deposit up front. */
    public function depositFor(float $total): float
    {
        return round($total * self::OCCASION_DEPOSIT_PERCENT / 100, 2);
    }

    private function money(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ','), '0'), '.');
    }
}
