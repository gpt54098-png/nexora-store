<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // The store's own identity for the order, sent to the ERP as the idempotency key.
            $table->ulid('external_id')->nullable()->unique()->after('number');

            // local = standalone shop, no ERP connected. The rest mirror the ERP.
            $table->enum('sync_state', [
                'local', 'pending_sync', 'confirmed',
                'rejected_out_of_stock', 'rejected_credit', 'failed_needs_review', 'cancelled',
            ])->default('local')->after('status');

            $table->string('erp_order_id', 64)->nullable()->index();
            $table->string('invoice_number', 64)->nullable();
            $table->string('invoice_status', 32)->nullable();
            $table->string('invoice_url', 512)->nullable();
            $table->unsignedTinyInteger('sync_attempts')->default(0);
            $table->string('last_sync_error', 500)->nullable();
            $table->timestamp('last_sync_at')->nullable();

            $table->index(['sync_state', 'created_at']);
        });

        // Every call to the ERP, in either direction. Auditability is a rule, not a feature.
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->enum('direction', ['to_erp', 'from_erp']);
            $table->string('endpoint', 191);
            $table->string('idempotency_key', 64)->nullable()->index();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->boolean('ok')->default(false);
            $table->string('error', 500)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->index(['direction', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['sync_state', 'created_at']);
            $table->dropColumn([
                'external_id', 'sync_state', 'erp_order_id', 'invoice_number',
                'invoice_status', 'invoice_url', 'sync_attempts', 'last_sync_error', 'last_sync_at',
            ]);
        });
    }
};
