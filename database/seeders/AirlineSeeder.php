<?php

namespace Database\Seeders;

use App\Models\Airline;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds airlines from database/data/airlines.json (exported from the live
 * server). It makes no API calls. Logos are our own files in
 * public/images/airlines; an airline without a file gets no logo.
 * Existing margin settings on airline rows are never touched.
 */
class AirlineSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/airlines.json');
        $airlines = json_decode((string) file_get_contents($path), true);

        if (!is_array($airlines)) {
            throw new \RuntimeException("Could not read airlines from {$path}");
        }

        DB::transaction(function () use ($airlines): void {
            foreach ($airlines as $airline) {
                if (empty($airline['name'])) {
                    continue;
                }

                // IATA codes are not globally unique in AT's carrier data, so match on code + name.
                Airline::updateOrCreate(
                    [
                        'iata_code' => $airline['iata_code'] ?? null,
                        'name' => $airline['name'],
                    ],
                    [
                        'icao_code' => $airline['icao_code'] ?? null,
                        'logo_url' => $this->localLogo($airline['iata_code'] ?? null, $airline['logo_url'] ?? null),
                        'carrier_condition_url' => null,
                    ],
                );
            }
        });
    }

    /** Use our own logo file when it exists; never an external site's. */
    private function localLogo(?string $iataCode, ?string $exported): ?string
    {
        $code = strtoupper(trim((string) $iataCode));

        foreach (['png', 'svg'] as $extension) {
            if ($code !== '' && is_file(public_path("images/airlines/{$code}.{$extension}"))) {
                return "/images/airlines/{$code}.{$extension}";
            }
        }

        // Keep a local path from the export; drop any external URL.
        return $exported && str_starts_with($exported, '/images/airlines/') ? $exported : null;
    }
}
