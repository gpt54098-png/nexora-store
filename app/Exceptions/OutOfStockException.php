<?php

namespace App\Exceptions;

use App\Models\Product;
use App\Support\Arabic;

/**
 * Thrown when an order asks for more than the stock row holds.
 * The message names the product and what is actually available, in Arabic.
 */
class OutOfStockException extends BusinessException
{
    public function __construct(
        public readonly int $productId,
        public readonly string $productName,
        public readonly float $requested,
        public readonly float $available,
        public readonly string $baseUnit,
    ) {
        parent::__construct(sprintf(
            'الكمية المطلوبة من «%s» غير متاحة. المتاح حاليًا %s فقط، والمطلوب %s.',
            $productName,
            Arabic::quantity($available, $baseUnit),
            Arabic::quantity($requested, $baseUnit),
        ), [
            'code' => 'out_of_stock',
            'product_id' => $productId,
            'requested' => $requested,
            'available' => $available,
            'base_unit' => $baseUnit,
        ]);
    }

    public function render($request)
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'out_of_stock',
            'context' => $this->context,
        ], 409);
    }
}
