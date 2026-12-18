<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The identity bridge: a store trader ↔ the ERP customer that owns its balance.
 *
 * The ERP keys orders on its own customer id (`OrderIn.CustomerId`), so an order with
 * no bound customer cannot be sent at all. Nullable because a trader can be created
 * before the ERP knows it; unique because one ERP customer must not map to two traders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('traders', function (Blueprint $table) {
            $table->string('erp_customer_id', 64)->nullable()->unique()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('traders', function (Blueprint $table) {
            $table->dropUnique(['erp_customer_id']);
            $table->dropColumn('erp_customer_id');
        });
    }
};
