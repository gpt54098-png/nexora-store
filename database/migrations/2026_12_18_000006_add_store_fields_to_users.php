<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['owner', 'manager', 'staff', 'trader'])->default('staff')->after('password');
            $table->string('phone', 32)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('role');
            $table->foreignId('trader_id')->nullable()->after('is_active')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trader_id');
            $table->dropColumn(['role', 'phone', 'is_active']);
        });
    }
};
