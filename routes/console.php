<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * The ERP pushes nothing: both directions are polled. Orders that are waiting are
 * retried with the same idempotency key, and invoices are pulled for orders the store
 * has already marked delivered — the ERP invoices at delivery, not at checkout.
 *
 * Without a schedule, `nexora:sync-orders` and `nexora:sync-invoices` only run when a
 * human types them, which is not a store.
 */
Schedule::command('nexora:sync-orders')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('nexora:sync-invoices')->hourly()->withoutOverlapping();
