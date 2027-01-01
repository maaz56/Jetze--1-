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

// Same safety net for Tamara (its retries stop after about 100 minutes).
Schedule::command('payments:tamara:sync-pending')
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

// Background TBO static-data sync. Switched on/off with `php artisan tbo-hotels:scheduler start|stop`.
// Every run fetches details for the next batch of hotels that have none yet, or whose details are
// older than the configured number of days, so the data also refreshes itself over time.
Schedule::call(function () {
    $state = \App\Console\Commands\TboHotelsScheduler::state();

    \Illuminate\Support\Facades\Artisan::call('tbo-hotels:sync-details', [
        '--limit' => (int) $state['limit'],
        '--stale-days' => (int) $state['stale_days'],
        '--with-rooms' => true,
        '--city' => \App\Console\Commands\TboHotelsScheduler::CITY_CODES,
    ]);
})
    ->name('tbo-hotels-details-sync')
    ->everyFiveMinutes()
    ->when(fn () => \App\Console\Commands\TboHotelsScheduler::enabled())
    ->withoutOverlapping(120)
    ->onOneServer();

// Pick up newly added cities and hotels once a month.
Schedule::command('tbo-hotels:sync', [
    '--skip-countries',
    '--skip-cities',
    ...array_map(fn ($code) => '--city='.$code, \App\Console\Commands\TboHotelsScheduler::CITY_CODES),
])
    ->monthlyOn(1, '02:00')
    ->when(fn () => \App\Console\Commands\TboHotelsScheduler::enabled())
    ->withoutOverlapping(720)
    ->runInBackground()
    ->onOneServer();
