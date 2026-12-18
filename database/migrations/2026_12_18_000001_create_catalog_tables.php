<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 64)->nullable()->unique();
            $table->string('name');
            // Arabic-normalised copy of the name, used for import matching. Never shown to users.
            $table->string('name_normalized')->index();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();

            // 'weight' = sold by kilo with ربع/نص/كيلو/free weight; 'piece' = sold by piece with boxes.
            $table->enum('sale_mode', ['weight', 'piece'])->default('piece');
            // The unit every quantity in stock / stock_moves / order_items is stored in.
            $table->enum('base_unit', ['gram', 'piece'])->default('piece');

            $table->decimal('retail_price', 12, 2)->nullable();    // per kilo (weight) or per piece (piece)
            $table->decimal('wholesale_price', 12, 2)->nullable(); // same basis, for traders
            $table->decimal('box_quantity', 12, 3)->nullable();   // base units inside one box
            $table->decimal('box_price', 12, 2)->nullable();      // retail price of one box
            $table->decimal('carton_quantity', 12, 3)->nullable(); // base units inside one wholesale carton
            $table->decimal('carton_price', 12, 2)->nullable();   // default wholesale carton price

            $table->decimal('low_stock_threshold', 12, 3)->default(0);
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
            $table->index(['category_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
