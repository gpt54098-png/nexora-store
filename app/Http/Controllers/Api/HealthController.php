<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * /health — the monitor pings this. 200 when the app, the database and the
 * storage all work; 503 with the failing check named, so an alert says what broke.
 */
class HealthController extends Controller
{
    public function __invoke()
    {
        $checks = [];
        $ok = true;

        try {
            DB::select('SELECT 1');
            $checks['database'] = ['ok' => true, 'migrations' => Schema::hasTable('stock')];
        } catch (Throwable $e) {
            $checks['database'] = ['ok' => false, 'error' => $e->getMessage()];
            $ok = false;
        }

        try {
            $probe = storage_path('framework/health-'.bin2hex(random_bytes(4)));
            file_put_contents($probe, 'ok');
            $checks['storage'] = ['ok' => file_exists($probe)];
            @unlink($probe);
        } catch (Throwable $e) {
            $checks['storage'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        if (! $checks['storage']['ok']) {
            $ok = false;
        }

        // Orders waiting on the ERP are counted, not treated as a failed check:
        // the monitor alerts on the number, and /health stays green for the app.
        try {
            $checks['orders'] = [
                'ok' => true,
                'pending_sync' => \App\Models\Order::query()->where('sync_state', 'pending_sync')->count(),
                'needs_review' => \App\Models\Order::query()->where('sync_state', 'needs_review')->count(),
            ];
        } catch (Throwable) {
            $checks['orders'] = ['ok' => true, 'pending_sync' => null, 'needs_review' => null];
        }

        return response()->json([
            'status' => $ok ? 'ok' : 'fail',
            'app' => 'NEXORA Store',
            'time' => now()->toIso8601String(),
            'checks' => $checks,
        ], $ok ? 200 : 503);
    }
}
