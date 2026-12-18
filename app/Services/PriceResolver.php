<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Models\Trader;
use App\Models\TraderPrice;
use App\Support\Arabic;

/**
 * Prices live on the server. The browser sends a unit and a quantity; this class
 * turns them into a stock quantity in the product's base unit and a price per
 * base unit. Nothing the client sends about money is trusted.
 *
 * Price basis: products.retail_price, products.wholesale_price and trader_prices.price
 * are all quoted per KILO for weight products and per PIECE for piece products.
 * Quantities are always stored in grams (weight) or pieces (piece).
 */
final class PriceResolver
{
    /** How many base units one of the given unit holds, and its price. */
    public static function resolve(Product $product, string $unit, float $quantity, ?Trader $trader = null): array
    {
        $quantity = round($quantity, 3);

        if ($quantity <= 0) {
            throw new BusinessException('الكمية يجب أن تكون أكبر من صفر.');
        }

        $traderPrice = $trader
            ? TraderPrice::query()->where('trader_id', $trader->id)->where('product_id', $product->id)->first()
            : null;

        // Per kilo (weight) or per piece (piece).
        // A trader pays their own price, then the shop's wholesale price, then the retail one.
        // A walk-in customer pays retail.
        $bulkPrice = $traderPrice?->price ?? $product->wholesale_price ?? $product->retail_price;
        $listPrice = $trader ? $bulkPrice : $product->retail_price;

        if ($product->sale_mode === 'weight') {
            // The price is per kilo; stock is kept in grams, so every weight unit
            // is priced per gram and the fraction is carried by the quantity.
            $pricePerGram = self::require($listPrice, $product, 'كيلو') / 1000;

            [$basePerUnit, $pricePerBase] = match ($unit) {
                'kilo' => [1000.0, $pricePerGram],
                'half' => [500.0, $pricePerGram],
                'quarter' => [250.0, $pricePerGram],
                'gram' => [1.0, $pricePerGram],
                'carton' => self::carton($product, $traderPrice, true),
                'box' => self::box($product, true),
                default => throw new BusinessException('وحدة البيع غير معروفة لهذا الصنف: '.$unit),
            };
        } else {
            [$basePerUnit, $pricePerBase] = match ($unit) {
                'piece' => [1.0, self::require($listPrice, $product, 'قطعة')],
                'box' => self::box($product, false),
                'carton' => self::carton($product, $traderPrice, false),
                default => throw new BusinessException('وحدة البيع غير معروفة لهذا الصنف: '.$unit),
            };
        }

        $quantityBase = round($quantity * $basePerUnit, 3);

        return [
            'quantity_base' => $quantityBase,
            'unit_price_base' => round($pricePerBase, 4),
            'unit_price' => round($pricePerBase * $basePerUnit, 2),
            'line_total' => round($quantityBase * $pricePerBase, 2),
            'unit_code' => $unit,
            'bulk_price' => $bulkPrice,
            'label' => self::unitLabel($unit, $product),
        ];
    }

    private static function box(Product $product, bool $weight): array
    {
        if (! $product->box_quantity || $product->box_price === null) {
            throw new BusinessException('سعر البوكس غير محدد للصنف «'.$product->name.'». حدّده من شاشة الأصناف.');
        }

        return [$product->box_quantity, $product->box_price / $product->box_quantity];
    }

    private static function carton(Product $product, ?TraderPrice $traderPrice, bool $weight): array
    {
        $cartonQuantity = $product->carton_quantity;
        $cartonPrice = $traderPrice?->carton_price ?? $product->carton_price;

        if (! $cartonQuantity || $cartonPrice === null) {
            throw new BusinessException('سعر الكرتونة غير محدد للصنف «'.$product->name.'». حدّده من شاشة الأصناف.');
        }

        return [$cartonQuantity, $cartonPrice / $cartonQuantity];
    }

    private static function require(?float $price, Product $product, string $basis): float
    {
        if ($price === null) {
            throw new BusinessException('سعر «'.$product->name.'» غير محدد ('.$basis.'). حدّد السعر من شاشة الأصناف.');
        }

        return $price;
    }

    private static function unitLabel(string $unit, Product $product): string
    {
        return match ($unit) {
            'kilo' => 'كيلو',
            'half' => 'نص كيلو',
            'quarter' => 'ربع كيلو',
            'gram' => 'جرام',
            'piece' => 'قطعة',
            'box' => 'بوكس',
            'carton' => 'كرتونة',
            default => $unit,
        };
    }

    /** Arabic label for a quantity of a product, for messages and screens. */
    public static function describe(Product $product, float $quantityBase): string
    {
        return Arabic::quantity($quantityBase, $product->base_unit);
    }
}
