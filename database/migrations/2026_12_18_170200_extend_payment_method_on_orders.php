<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bilal's payment model (١٨/١٢/٢٠٢٦): cash on delivery, Vodafone Cash, InstaPay — no card.
 * `wallet` and `credit` stay because existing rows and trader credit use them; card is
 * deferred, so it is not added yet.
 *
 * MySQL needs the enum rebuilt; Postgres stores it as varchar plus a check constraint, so
 * the constraint is swapped instead. SQLite has neither and needs nothing. The store runs on
 * MySQL and Postgres, so this migration must not assume one of them.
 */
return new class extends Migration
{
    private const ALL = ['cash', 'wallet', 'credit', 'vodafone_cash', 'instapay'];

    private const BEFORE = ['cash', 'wallet', 'credit'];

    public function up(): void
    {
        $this->setValues(self::ALL);
    }

    public function down(): void
    {
        $this->setValues(self::BEFORE);
    }

    /** @param string[] $values */
    private function setValues(array $values): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('".implode("','", $values)."') NOT NULL DEFAULT 'cash'");

            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('".implode("','", $values)."'))");
        }
    }
};
