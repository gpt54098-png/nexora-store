<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Packaged products need a net weight to be filtered by it (٢٥٠ جم، ٥٠٠ جم، ١ كجم).
 * Products sold by weight leave it null — for them the weight is the purchase unit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('weight_grams')->nullable()->after('brand');
            $table->index(['weight_grams', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['weight_grams', 'is_active']);
            $table->dropColumn('weight_grams');
        });
    }
};
