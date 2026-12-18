<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash on delivery is 40–57% of Egyptian e-commerce and returns run 15–30%, so a COD order
 * is not dispatched on the strength of a web form: it needs a WhatsApp confirmation. An
 * occasion/event order additionally takes a 25% deposit, because it is baked or packed for
 * a date that cannot be resold.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_occasion')->default(false)->after('payment_method');
            $table->boolean('confirmation_required')->default(false)->after('is_occasion');
            $table->string('confirmation_channel', 24)->nullable()->after('confirmation_required');
            $table->enum('confirmation_status', ['none', 'pending', 'confirmed'])->default('none')->after('confirmation_channel');
            $table->boolean('deposit_required')->default(false)->after('confirmation_status');
            $table->unsignedTinyInteger('deposit_percent')->nullable()->after('deposit_required');
            $table->decimal('deposit_amount', 10, 2)->nullable()->after('deposit_percent');
            $table->enum('deposit_status', ['none', 'pending', 'paid'])->default('none')->after('deposit_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'is_occasion', 'confirmation_required', 'confirmation_channel', 'confirmation_status',
                'deposit_required', 'deposit_percent', 'deposit_amount', 'deposit_status',
            ]);
        });
    }
};
