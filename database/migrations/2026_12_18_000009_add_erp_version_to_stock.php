<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-004: the ERP is adding a Version column to its stock balances. We keep the
 * version we last read, and use it only to say "our copy is older than the ERP's".
 * It never replaces the atomic local stock or the ERP's own check at confirm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock', function (Blueprint $table) {
            $table->unsignedBigInteger('erp_version')->nullable()->after('quantity');
            $table->timestamp('erp_version_fetched_at')->nullable()->after('erp_version');
        });
    }

    public function down(): void
    {
        Schema::table('stock', function (Blueprint $table) {
            $table->dropColumn(['erp_version', 'erp_version_fetched_at']);
        });
    }
};
