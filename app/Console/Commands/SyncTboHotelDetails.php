<?php

namespace App\Console\Commands;

use App\Models\TboHotel;
use App\Services\TboHotelService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncTboHotelDetails extends Command
{
    protected $signature = 'tbo-hotels:sync-details
        {--country=* : Only hotels in these country codes, for example --country=AE}
        {--city=* : Only hotels in these TBO city codes}
        {--hotel=* : Only these TBO hotel codes}
        {--chunk=50 : Hotel codes sent to TBO HotelDetails per request}
        {--limit=0 : Stop after this many hotels. 0 means no limit}
        {--stale-days=0 : Also refresh hotels whose details are older than this many days}
        {--force : Refresh every matching hotel, even if details were already synced}
        {--with-rooms : Ask TBO for static room details as well}
        {--sleep=200 : Milliseconds to wait between requests}';

    protected $description = 'Fetch TBO HotelDetails (images, facilities, description, policies) for hotels already in the database. Resumable: hotels already synced are skipped.';

    public function __construct(protected TboHotelService $tboHotelService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $chunk = max(1, min(100, (int) $this->option('chunk')));
        $limit = max(0, (int) $this->option('limit'));
        $sleepMs = max(0, (int) $this->option('sleep'));
        $withRooms = (bool) $this->option('with-rooms');

        $base = $this->baseQuery();
        $total = (clone $base)->count();
        $this->info("Hotels to sync details for: {$total}".($limit > 0 ? " (limit {$limit})" : ''));

        $processed = 0;
        $stored = 0;
        $missing = 0;
        $failedChunks = 0;
        $lastId = 0;

        while ($limit === 0 || $processed < $limit) {
            $take = $limit > 0 ? min($chunk, $limit - $processed) : $chunk;
            $hotels = (clone $base)->where('id', '>', $lastId)->orderBy('id')->limit($take)->get();

            if ($hotels->isEmpty()) {
                break;
            }

            $lastId = $hotels->last()->id;
            $processed += $hotels->count();
            $codes = $hotels->pluck('hotel_code')->map(fn ($code) => (string) $code)->all();

            try {
                $response = $this->fetchWithRetry($codes, $withRooms);
            } catch (Throwable $e) {
                $failedChunks++;
                Log::error('TBO hotel details sync failed', ['hotel_codes' => $codes, 'message' => $e->getMessage()]);
                $this->error('Chunk failed (will be retried on next run): '.$e->getMessage());

                continue;
            }

            $statusCode = (int) data_get($response, 'Status.Code', 500);

            // TBO answers "No Hotels Found" when none of the codes have static content. Mark them as
            // attempted so they do not sit at the front of the queue and block every later run.
            if ($statusCode === 500 && stripos((string) data_get($response, 'Status.Description'), 'No Hotels Found') !== false) {
                $this->markAttempted($hotels->pluck('id')->all());
                $missing += $hotels->count();
                $this->line("{$processed}/".($limit > 0 ? min($limit, $total) : $total)." processed, {$stored} stored, {$missing} not returned by TBO");

                continue;
            }

            if ($statusCode !== 200) {
                $failedChunks++;
                Log::warning('TBO hotel details returned a non-success status', [
                    'hotel_codes' => $codes,
                    'status' => data_get($response, 'Status'),
                ]);
                $this->warn("Chunk skipped, TBO status {$statusCode}: ".data_get($response, 'Status.Description'));

                continue;
            }

            $byCode = collect($response['HotelDetails'] ?? [])
                ->filter(fn ($row) => is_array($row) && ! empty($row['HotelCode']))
                ->keyBy(fn ($row) => (string) $row['HotelCode']);

            foreach ($hotels as $hotel) {
                $details = $byCode->get((string) $hotel->hotel_code);

                if (! is_array($details)) {
                    $missing++;
                    $this->markAttempted([$hotel->id]);

                    continue;
                }

                $this->store($hotel, $details);
                $stored++;
            }

            $this->line("{$processed}/".($limit > 0 ? min($limit, $total) : $total)." processed, {$stored} stored, {$missing} not returned by TBO");

            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        $this->info("Done. Stored: {$stored}, not returned by TBO: {$missing}, failed chunks: {$failedChunks}.");

        return $failedChunks > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function baseQuery()
    {
        $countries = collect($this->option('country'))->filter()->map(fn ($c) => strtoupper($c))->values();
        $cities = collect($this->option('city'))->filter()->map(fn ($c) => (string) $c)->values();
        $hotelCodes = collect($this->option('hotel'))->filter()->map(fn ($c) => (string) $c)->values();
        $staleDays = max(0, (int) $this->option('stale-days'));

        return TboHotel::query()
            ->when($countries->isNotEmpty(), fn ($q) => $q->whereIn('country_code', $countries))
            ->when($cities->isNotEmpty(), fn ($q) => $q->whereIn('city_code', $cities))
            ->when($hotelCodes->isNotEmpty(), fn ($q) => $q->whereIn('hotel_code', $hotelCodes))
            ->when(! $this->option('force'), function ($q) use ($staleDays) {
                $q->where(function ($inner) use ($staleDays) {
                    $inner->whereNull('details_synced_at');

                    if ($staleDays > 0) {
                        $inner->orWhere('details_synced_at', '<', now()->subDays($staleDays));
                    }
                });
            });
    }

    protected function fetchWithRetry(array $codes, bool $withRooms): array
    {
        $attempt = 0;

        while (true) {
            try {
                return $this->tboHotelService->hotelDetails($codes, 'EN', $withRooms, false);
            } catch (Throwable $e) {
                if (++$attempt >= 3) {
                    throw $e;
                }

                sleep($attempt * 2);
            }
        }
    }

    protected function store(TboHotel $hotel, array $details): void
    {
        [$latitude, $longitude] = $this->parseMap($details['Map'] ?? $hotel->map);

        $images = collect($details['Images'] ?? [])
            ->push($details['Image'] ?? null)
            ->filter(fn ($image) => is_string($image) && $image !== '')
            ->unique()
            ->values()
            ->all();

        $name = $details['HotelName'] ?? $hotel->hotel_name;
        $cityName = $details['CityName'] ?? $hotel->city_name;
        $countryName = $details['CountryName'] ?? $hotel->country_name;
        $address = $details['Address'] ?? $hotel->address;

        $hotel->forceFill([
            'hotel_name' => $name,
            'hotel_rating' => isset($details['HotelRating']) ? (string) $details['HotelRating'] : $hotel->hotel_rating,
            'address' => $address,
            'country_name' => $countryName,
            'city_name' => $cityName,
            'map' => $details['Map'] ?? $hotel->map,
            'latitude' => $latitude ?? $hotel->latitude,
            'longitude' => $longitude ?? $hotel->longitude,
            'images' => $images ?: $hotel->images,
            'facilities' => $details['HotelFacilities'] ?? $hotel->facilities,
            'description' => $details['Description'] ?? $hotel->description,
            'raw_response' => array_merge($hotel->raw_response ?? [], $details),
            'search_text' => trim(implode(' ', array_filter([$name, $cityName, $countryName, $address, $details['HotelRating'] ?? null]))),
            'details_synced_at' => now(),
        ])->save();
    }

    /** Stamp hotels TBO has no static content for; they are retried once --stale-days passes. */
    protected function markAttempted(array $ids): void
    {
        TboHotel::whereIn('id', $ids)->update(['details_synced_at' => now()]);
    }

    protected function parseMap(?string $map): array
    {
        if (! $map || ! str_contains($map, '|')) {
            return [null, null];
        }

        [$latitude, $longitude] = explode('|', $map, 2);

        return [
            is_numeric($latitude) ? (float) $latitude : null,
            is_numeric($longitude) ? (float) $longitude : null,
        ];
    }
}
