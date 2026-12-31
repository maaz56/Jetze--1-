<?php

namespace App\Support;

use App\Models\Airline;
use App\Models\Airport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Decides whether a flight falls inside a rule's targeting. Promotions and
 * coupons share it, so both read the same column names on the rule.
 */
trait MatchesFlightTargeting
{
    private ?array $airlineIdToIata = null;

    /** @var array<string, string> Airport code => country code, filled only when a provider omits it. */
    private array $airportCountries = [];

    /** Route, airlines, dates and reservation type of one flight. */
    private function flightTargetingContext(array $flight, array $airlineIdToIata): array
    {
        $segments = is_array($flight['segments'] ?? null) ? $flight['segments'] : [];
        $marketingIata = strtoupper((string) data_get($flight, 'marketing_carrier.iata', ''));
        $segmentAirlines = [];

        foreach ($segments as $segment) {
            $operatingIata = strtoupper((string) data_get($segment, 'operating_carrier.iata', ''));
            if ($operatingIata !== '') {
                $segmentAirlines[] = $operatingIata;
            }
        }

        if ($marketingIata !== '') {
            $segmentAirlines[] = $marketingIata;
        }

        $allAirlines = array_values(array_unique(array_filter($segmentAirlines)));
        $airlineIds = [];
        foreach ($airlineIdToIata as $id => $iata) {
            if (in_array($iata, $allAirlines, true)) {
                $airlineIds[] = (int) $id;
            }
        }

        $overallDepartureAt = data_get($segments, '0.departure_at') ?? data_get($flight, 'departure_at');
        $lastSegment = !empty($segments) ? end($segments) : null;
        $overallArrivalAt = data_get($lastSegment, 'arrival_at') ?? data_get($flight, 'arrival_at');

        $route = $this->routeContext($flight);
        $isInterline = count($allAirlines) > 1;
        $isCodeShare = false;

        foreach ($segments as $segment) {
            $operatingIata = strtoupper((string) data_get($segment, 'operating_carrier.iata', ''));
            // Providers here prefix the number with the carrier code (EK2030).
            $flightNumber = trim((string) data_get($segment, 'flight_number', ''));
            $hasFourDigitFlightNumber = preg_match('/^(?:[A-Z0-9]{2})?\d{4}$/i', $flightNumber) === 1;

            if ($marketingIata !== '' && $operatingIata !== '' && $operatingIata !== $marketingIata && $hasFourDigitFlightNumber) {
                $isCodeShare = true;
                break;
            }
        }

        return [
            'airline_ids' => $airlineIds,
            'travel_departure_date' => $overallDepartureAt ? Carbon::parse($overallDepartureAt)->toDateString() : null,
            'travel_arrival_date' => $overallArrivalAt ? Carbon::parse($overallArrivalAt)->toDateString() : null,
            'ticketing_date' => Carbon::today()->toDateString(),
            'reservation_type' => $this->detectReservationType(
                $route['origin_country'],
                $route['destination_country'],
                $isInterline,
                $isCodeShare,
            ),
            ...$route,
        ];
    }

    /** Airline, reservation type, route and travel dates of a promotion or coupon. */
    private function targetingMatches(Model $rule, array $context): bool
    {
        $includedAirlineIds = $this->targetAirlineIds($rule);

        if (!empty($includedAirlineIds) && empty(array_intersect($includedAirlineIds, $context['airline_ids'] ?? []))) {
            return false;
        }

        $disabledAirlineIds = array_values(array_unique(array_filter(array_map(
            'intval',
            is_array($rule->disabled_airline_ids ?? null) ? $rule->disabled_airline_ids : []
        ))));

        if (!empty($disabledAirlineIds) && !empty(array_intersect($disabledAirlineIds, $context['airline_ids'] ?? []))) {
            return false;
        }

        $reservationType = strtoupper((string) ($rule->reservation_type ?? 'ALL-SECTORS'));
        if ($reservationType !== 'ALL-SECTORS' && $reservationType !== strtoupper((string) ($context['reservation_type'] ?? ''))) {
            return false;
        }

        if (!$this->routeMatches($rule, 'departure', $context['origin_airport'] ?? '', $context['origin_country'] ?? '')
            || !$this->routeMatches($rule, 'arrival', $context['destination_airport'] ?? '', $context['destination_country'] ?? '')) {
            return false;
        }

        $travelDepartureDate = $context['travel_departure_date'] ?? null;
        $travelArrivalDate = $context['travel_arrival_date'] ?? null;

        if (!$this->isDateWithinRange($travelDepartureDate, $rule->travel_start_date ?? null, $rule->travel_end_date ?? null)) {
            return false;
        }

        if (!$this->isDateWithinRange($travelArrivalDate, $rule->travel_start_date ?? null, $rule->travel_end_date ?? null)) {
            return false;
        }

        return true;
    }

    /** First airport flown from and last airport flown to on a leg; connections are ignored. */
    private function routeContext(array $flight): array
    {
        $segments = array_values(is_array($flight['segments'] ?? null) ? $flight['segments'] : []);
        $origin = $flight['from'] ?? $segments[0]['from'] ?? [];
        $destination = $flight['to'] ?? $segments[count($segments) - 1]['to'] ?? [];
        $originAirport = strtoupper((string) data_get($origin, 'iata', ''));
        $destinationAirport = strtoupper((string) data_get($destination, 'iata', ''));

        return [
            'origin_airport' => $originAirport,
            'destination_airport' => $destinationAirport,
            'origin_country' => $this->countryOf($origin, $originAirport),
            'destination_country' => $this->countryOf($destination, $destinationAirport),
        ];
    }

    /** Prefer the provider's country code and fall back to the airports table. */
    private function countryOf(array $airport, string $airportCode): string
    {
        $country = data_get($airport, 'country.code') ?: data_get($airport, 'city.country.code');

        if (!$country && $airportCode !== '') {
            $country = $this->airportCountries[$airportCode] ??= (string) Airport::query()
                ->where('iata_code', $airportCode)
                ->value('iata_country_code');
        }

        return strtoupper((string) $country);
    }

    /** One end of the route passes when unrestricted, or when its airport or country is listed. */
    private function routeMatches(Model $rule, string $end, string $airport, string $country): bool
    {
        [$airports, $countries] = $this->routeTargets($rule, $end);

        if ($airports === [] && $countries === []) {
            return true;
        }

        return in_array($airport, $airports, true) || in_array($country, $countries, true);
    }

    /** Airport and country codes in force for one end; airport lists count only for sector rules. */
    private function routeTargets(Model $rule, string $end): array
    {
        $type = $rule->promotion_type;
        $codes = static fn (?array $values): array => array_values(array_filter(array_map('strtoupper', $values ?? [])));

        return [
            $type === 'sector' ? $codes($rule->{$end . '_airports'}) : [],
            in_array($type, ['sector', 'region'], true) ? $codes($rule->{$end . '_countries'}) : [],
        ];
    }

    private function isDateWithinRange(?string $date, $startDate, $endDate): bool
    {
        if (empty($startDate) && empty($endDate)) {
            return true;
        }

        if (empty($date)) {
            return false;
        }

        $target = Carbon::parse($date)->startOfDay();
        $start = !empty($startDate) ? Carbon::parse($startDate)->startOfDay() : null;
        $end = !empty($endDate) ? Carbon::parse($endDate)->startOfDay() : null;

        if ($start && $target->lt($start)) {
            return false;
        }

        if ($end && $target->gt($end)) {
            return false;
        }

        return true;
    }

    /** Normalize the legacy multi-airline field and the current single-airline scope. */
    private function targetAirlineIds(Model $rule): array
    {
        return array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge(
                is_array($rule->airline_ids ?? null) ? $rule->airline_ids : [],
                !is_null($rule->airline_id ?? null) ? [(int) $rule->airline_id] : [],
            ),
        ))));
    }

    /** Cache the airline lookup used by rule matching for this request. */
    private function airlineIdToIata(): array
    {
        return $this->airlineIdToIata
            ??= Airline::query()
                ->pluck('iata_code', 'id')
                ->map(fn ($iata) => strtoupper((string) $iata))
                ->toArray();
    }

    private function detectReservationType(
        string $originCountry,
        string $destinationCountry,
        bool $isInterline,
        bool $isCodeShare
    ): string {
        $originCountry = strtoupper($originCountry);
        $destinationCountry = strtoupper($destinationCountry);

        if ($isCodeShare) {
            return 'CODE-SHARE';
        }

        if ($isInterline) {
            return 'INTERLINE';
        }

        if ($originCountry === 'PK' && $destinationCountry === 'PK') {
            return 'DOMESTIC';
        }

        if ($originCountry === 'PK' && $destinationCountry !== 'PK') {
            return 'EX-PAKISTAN';
        }

        if ($originCountry !== 'PK') {
            return 'SOTO';
        }

        return 'ALL-SECTORS';
    }
}
