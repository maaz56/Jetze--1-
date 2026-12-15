<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SyncTboHotelsAll extends Command
{
    protected $signature = 'tbo-hotels:sync-all
        {--country=* : Only these TBO country codes}
        {--city=* : Only these TBO city codes}
        {--limit=0 : Maximum hotels to fetch details for. 0 means no limit}
        {--force : Re-fetch details even for hotels already synced}
        {--stale-days=0 : Refresh details older than this many days}';

    protected $description = 'Full TBO static-data sync: countries, cities, hotels, then hotel details with images.';

    public function handle(): int
    {
        $scope = [];
        foreach ((array) $this->option('country') as $code) {
            $scope[] = '--country='.$code;
        }
        foreach ((array) $this->option('city') as $code) {
            $scope[] = '--city='.$code;
        }

        $this->components->info('Step 1/2: countries, cities and hotel list');
        $first = $this->call('tbo-hotels:sync', $this->toArgs($scope));

        $this->components->info('Step 2/2: hotel details and images');
        $details = $this->toArgs($scope) + [];
        $details['--limit'] = (int) $this->option('limit');
        $details['--stale-days'] = (int) $this->option('stale-days');
        if ($this->option('force')) {
            $details['--force'] = true;
        }
        $second = $this->call('tbo-hotels:sync-details', $details);

        return max($first, $second);
    }

    protected function toArgs(array $scope): array
    {
        $args = [];
        foreach ($scope as $item) {
            [$key, $value] = explode('=', $item, 2);
            $args[$key][] = $value;
        }

        return $args;
    }
}
