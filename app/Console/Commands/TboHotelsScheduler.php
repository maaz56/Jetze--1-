<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class TboHotelsScheduler extends Command
{
    protected $signature = 'tbo-hotels:scheduler
        {action=status : start, stop or status}
        {--limit=500 : Hotels to fetch details for on each scheduled run (every 5 minutes)}
        {--stale-days=30 : Re-fetch details older than this many days, so data refreshes monthly}';

    protected $description = 'Turn the background TBO hotel data sync on or off. Needs the Laravel scheduler (schedule:run every minute) running on the server.';

    public static function path(): string
    {
        return storage_path('app/tbo-hotels-scheduler.json');
    }

    public static function state(): array
    {
        $file = static::path();
        $state = File::exists($file) ? json_decode(File::get($file), true) : null;

        return array_merge(['enabled' => false, 'limit' => 500, 'stale_days' => 30], is_array($state) ? $state : []);
    }

    public static function enabled(): bool
    {
        return (bool) static::state()['enabled'];
    }

    public function handle(): int
    {
        $action = strtolower((string) $this->argument('action'));

        if (! in_array($action, ['start', 'stop', 'status'], true)) {
            $this->error('Action must be start, stop or status.');

            return self::INVALID;
        }

        if ($action !== 'status') {
            $state = static::state();
            $state['enabled'] = $action === 'start';

            if ($action === 'start') {
                $state['limit'] = max(1, (int) $this->option('limit'));
                $state['stale_days'] = max(1, (int) $this->option('stale-days'));
                $state['started_at'] = now()->toDateTimeString();
            } else {
                $state['stopped_at'] = now()->toDateTimeString();
            }

            File::put(static::path(), json_encode($state, JSON_PRETTY_PRINT));
        }

        $state = static::state();
        $total = \App\Models\TboHotel::count();
        $pending = \App\Models\TboHotel::whereNull('details_synced_at')->count();

        $this->table(['Setting', 'Value'], [
            ['Background sync', $state['enabled'] ? 'ON' : 'OFF'],
            ['Hotels per run (every 5 min)', $state['limit']],
            ['Refresh details older than (days)', $state['stale_days']],
            ['Hotels in database', $total],
            ['Waiting for first details sync', $pending],
            ['Last started', $state['started_at'] ?? '-'],
            ['Last stopped', $state['stopped_at'] ?? '-'],
        ]);

        if ($state['enabled']) {
            $this->info('Runs through the Laravel scheduler, so `php artisan schedule:run` must be called every minute (cron) or `php artisan schedule:work` must be running.');
        }

        return self::SUCCESS;
    }
}
