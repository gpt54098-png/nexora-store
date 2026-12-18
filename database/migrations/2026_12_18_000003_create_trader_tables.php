<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('company_name')->nullable();
            $table->string('phone', 32);
            $table->string('email')->nullable();
            $table->decimal('credit_limit', 12, 2)->default(0);
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index('is_active');
        });

        // A trader's own price per product. Missing row = the product's default wholesale price.
        Schema::create('trader_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trader_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2);                 // per base unit
            $table->decimal('carton_price', 12, 2)->nullable();
            $table->timestamps();
            $table->unique(['trader_id', 'product_id']);
        });

        // Account statement lines (كشف حساب). Debit = what the trader owes, credit = what they paid.
        Schema::create('account_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trader_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['opening', 'invoice', 'payment', 'return', 'adjustment']);
            $table->date('entry_date');
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->string('order_number', 32)->nullable()->index();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['trader_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_entries');
        Schema::dropIfExists('trader_prices');
        Schema::dropIfExists('traders');
    }
};
