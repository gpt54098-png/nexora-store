<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR-004: an order must never sit in pending_sync forever. After MAX_SYNC_ATTEMPTS
 * it moves to needs_review, which needs its own value in the enum.
 */
return new class extends Migration
{
    private const STATES = [
        'local', 'pending_sync', 'confirmed',
        'rejected_out_of_stock', 'rejected_credit', 'failed_needs_review',
        'needs_review', 'cancelled',
    ];

    public function up(): void
    {
        $this->setStates(self::STATES);
    }

    public function down(): void
    {
        $states = array_values(array_diff(self::STATES, ['needs_review']));
        DB::statement("UPDATE orders SET sync_state = 'failed_needs_review' WHERE sync_state = 'needs_review'");
        $this->setStates($states);
    }

    /** @param string[] $states */
    private function setStates(array $states): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY sync_state ENUM('".implode("','", $states)."') NOT NULL DEFAULT 'local'");

            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_sync_state_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_sync_state_check CHECK (sync_state IN ('".implode("','", $states)."'))");
        }
    }
};
