<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One store trader per phone number.
 *
 * The ERP has no duplicate-phone rule: send the same phone twice and it creates two
 * customers. Our stored Guid is the only thing stopping that, so the phone must be the
 * single point of serialisation — two guest checkouts from the same new number race here
 * and only one may create the trader (and therefore the ERP customer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('traders', function (Blueprint $table) {
            $table->unique('phone');
        });
    }

    public function down(): void
    {
        Schema::table('traders', function (Blueprint $table) {
            $table->dropUnique(['phone']);
        });
    }
};
