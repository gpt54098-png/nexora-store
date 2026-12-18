<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ERP identifies products with GUIDs; the store has its own integer ids. Every
 * price and stock answer from the ERP is keyed by that GUID, so the link is explicit
 * and unique instead of guessed from a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('erp_product_id', 64)->nullable()->unique()->after('sku');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['erp_product_id']);
            $table->dropColumn('erp_product_id');
        });
    }
};
