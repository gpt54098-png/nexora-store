<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bilal's payment model (١٨/١٢/٢٠٢٦): cash on delivery, Vodafone Cash, InstaPay — no card.
 * `wallet` and `credit` stay because existing rows and trader credit use them; card is
 * deferred, so it is not added yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cash','wallet','credit','vodafone_cash','instapay') NOT NULL DEFAULT 'cash'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cash','wallet','credit') NOT NULL DEFAULT 'cash'");
    }
};
