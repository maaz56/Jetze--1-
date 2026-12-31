<?php

namespace Database\Seeders;

use App\Models\Airport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds airports from database/data/airports.json (exported from the live
 * server). It makes no API calls. Re-running it updates existing airports
 * by IATA code and adds any that are missing.
 */
class AirportSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/airports.json');
        $airports = json_decode((string) file_get_contents($path), true);

        if (!is_array($airports)) {
            throw new \RuntimeException("Could not read airports from {$path}");
        }

        DB::transaction(function () use ($airports): void {
            foreach ($airports as $airport) {
                if (empty($airport['iata_code']) || empty($airport['name'])) {
                    continue;
                }

                Airport::updateOrCreate(
                    ['iata_code' => $airport['iata_code']],
                    [
                        'name' => $airport['name'],
                        'city_name' => $airport['city_name'] ?? null,
                        'iata_city_code' => $airport['iata_city_code'] ?? null,
                        'iata_country_code' => $airport['iata_country_code'] ?? null,
                        'latitude' => $airport['latitude'] ?? null,
                        'longitude' => $airport['longitude'] ?? null,
                        'time_zone' => $airport['time_zone'] ?? null,
                    ],
                );
            }
        });
    }
}
