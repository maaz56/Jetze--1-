<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// The database state is the durable outbox for paid Nomod attempts. This also
// turns an interrupted supplier request into a reviewable state rather than
// risking a duplicate StartPay call after a worker/server crash.
Schedule::command('payments:nomod:recover-at-fulfilments')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('payments:nomod:recover-tbo-fulfilments')
    ->everyMinute()
    ->withoutOverlapping();

// Safety net for Tabby payments whose webhook and customer return were both
// missed; the reconciler is idempotent, so overlap with webhooks is harmless.
Schedule::command('payments:tabby:sync-pending')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Delayed expiry jobs handle the normal path; this catches records if a worker
// was unavailable when a five-minute instant-booking payment window ended.
Schedule::command('bookings:expire-pending-flights')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('popular-routes:refresh-prices')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();
