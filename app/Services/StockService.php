<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Exceptions\OutOfStockException;
use App\Models\Product;
use App\Models\StockMove;
use Illuminate\Support\Facades\DB;

/**
 * The stock table is the only source of truth. Every change goes through here so
 * that a movement row always exists for it.
 *
 * take() is one conditional UPDATE. The row lock and the "enough left?" test are
 * the same statement, so two orders racing for the last unit cannot both win.
 */
final class StockService
{
    public function available(int $productId): float
    {
        $value = DB::table('stock')->where('product_id', $productId)->value('quantity');

        return round((float) $value, 3);
    }

    public function take(
        Product $product,
        float $quantity,
        string $reason = 'sale',
        ?string $orderNumber = null,
        ?string $note = null,
        ?int $userId = null,
    ): void {
        $quantity = round($quantity, 3);

        if ($quantity <= 0) {
            throw new BusinessException('الكمية يجب أن تكون أكبر من صفر.');
        }

        $affected = DB::update(
            'UPDATE stock SET quantity = quantity - ?, updated_at = ? WHERE product_id = ? AND quantity >= ?',
            [$quantity, now(), $product->id, $quantity],
        );

        if ($affected === 0) {
            throw new OutOfStockException(
                $product->id,
                $product->name,
                $quantity,
                $this->available($product->id),
                $product->base_unit,
            );
        }

        $this->logMove($product->id, -$quantity, $this->available($product->id), $reason, $orderNumber, $note, $userId);
    }

    public function restore(
        Product $product,
        float $quantity,
        string $reason = 'cancel_return',
        ?string $orderNumber = null,
        ?string $note = null,
        ?int $userId = null,
    ): void {
        $quantity = round($quantity, 3);

        if ($quantity <= 0) {
            return;
        }

        $affected = DB::update(
            'UPDATE stock SET quantity = quantity + ?, updated_at = ? WHERE product_id = ?',
            [$quantity, now(), $product->id],
        );

        if ($affected === 0) {
            DB::table('stock')->insert([
                'product_id' => $product->id,
                'quantity' => $quantity,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->logMove($product->id, $quantity, $this->available($product->id), $reason, $orderNumber, $note, $userId);
    }

    /**
     * Set stock to an exact number (opening balance, stock count, import).
     * Reads under a row lock, so a concurrent sale cannot be lost.
     */
    public function setAbsolute(
        Product $product,
        float $newQuantity,
        string $reason = 'adjustment',
        ?int $userId = null,
        ?string $note = null,
    ): float {
        $newQuantity = round($newQuantity, 3);

        if ($newQuantity < 0) {
            throw new BusinessException('المخزون لا يقبل قيمة سالبة.');
        }

        return DB::transaction(function () use ($product, $newQuantity, $reason, $userId, $note) {
            $current = DB::table('stock')->where('product_id', $product->id)->lockForUpdate()->first();

            if (! $current) {
                DB::table('stock')->insert([
                    'product_id' => $product->id,
                    'quantity' => $newQuantity,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $delta = $newQuantity;
            } else {
                $delta = round($newQuantity - (float) $current->quantity, 3);

                if (abs($delta) > 0.0005) {
                    DB::table('stock')->where('product_id', $product->id)
                        ->update(['quantity' => $newQuantity, 'updated_at' => now()]);
                }
            }

            if (abs($delta) > 0.0005) {
                $this->logMove($product->id, $delta, $newQuantity, $reason, null, $note, $userId);
            }

            return $newQuantity;
        }, 3);
    }

    public function adjust(
        Product $product,
        float $delta,
        string $reason = 'adjustment',
        ?int $userId = null,
        ?string $note = null,
    ): float {
        if ($delta >= 0) {
            $this->restore($product, $delta, $reason, null, $note, $userId);

            return $this->available($product->id);
        }

        $this->take($product, abs($delta), $reason, null, $note, $userId);

        return $this->available($product->id);
    }

    private function logMove(
        int $productId,
        float $delta,
        float $quantityAfter,
        string $reason,
        ?string $orderNumber,
        ?string $note,
        ?int $userId,
    ): void {
        StockMove::create([
            'product_id' => $productId,
            'delta' => round($delta, 3),
            'quantity_after' => round($quantityAfter, 3),
            'reason' => $reason,
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'note' => $note,
        ]);
    }
}
