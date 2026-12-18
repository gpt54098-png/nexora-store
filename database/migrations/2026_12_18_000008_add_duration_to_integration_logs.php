<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_logs', function (Blueprint $table) {
            // /confirm locks every stock row of the warehouse on the ERP side, so its
            // response time is the number we watch.
            $table->unsignedInteger('duration_ms')->nullable()->after('status_code');
            $table->boolean('replayed')->default(false)->after('ok');
        });
    }

    public function down(): void
    {
        Schema::table('integration_logs', function (Blueprint $table) {
            $table->dropColumn(['duration_ms', 'replayed']);
        });
    }
};
