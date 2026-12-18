<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city')->nullable();
            $table->string('area')->nullable();
            $table->decimal('fee', 10, 2)->default(0);
            $table->decimal('free_over', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->enum('channel', ['online', 'wholesale', 'pos'])->default('online');
            // جديد → مقبول → تجهيز → خروج → تم
            $table->enum('status', ['new', 'accepted', 'preparing', 'out_for_delivery', 'delivered', 'cancelled'])
                ->default('new');
            $table->foreignId('trader_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name');
            $table->string('phone', 32);
            $table->string('address')->nullable();
            $table->foreignId('shipping_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('shipping_fee', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->enum('payment_method', ['cash', 'wallet', 'credit'])->default('cash');
            $table->text('notes')->nullable();
            $table->timestamp('stock_returned_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['trader_id', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('name_snapshot');                     // the name at the time of the order
            $table->enum('unit_code', ['kilo', 'half', 'quarter', 'gram', 'piece', 'box', 'carton']);
            $table->decimal('quantity_base', 14, 3);             // in the product's base unit
            $table->decimal('unit_price_base', 12, 2);           // price per base unit, resolved on the server
            $table->decimal('line_total', 12, 2);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('shipping_zones');
    }
};
