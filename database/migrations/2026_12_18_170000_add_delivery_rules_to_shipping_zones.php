<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery rules a buyer can see before committing: fee, free-delivery threshold and the
 * minimum order for that area. The minimum is what stops an order the courier cannot
 * economically serve; the threshold is what makes the fee disappear.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipping_zones', function (Blueprint $table) {
            $table->decimal('min_order', 10, 2)->default(0)->after('free_over');
            // Left null until Bilal gives the per-area windows: a made-up delivery time is
            // worse than a visible "to be confirmed".
            $table->string('delivery_time', 64)->nullable()->after('min_order');
        });
    }

    public function down(): void
    {
        Schema::table('shipping_zones', function (Blueprint $table) {
            $table->dropColumn(['min_order', 'delivery_time']);
        });
    }
};
