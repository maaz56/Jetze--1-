<?php

namespace App\Services;

use App\Exceptions\TamaraCheckoutException;
use App\Models\Airport;
use App\Models\FlightBookings;
use App\Models\PaymentAttempt;
use App\Models\User;
use Carbon\Carbon;
use Throwable;

/**
 * Builds the `risk_assessment` object Tamara requires on every checkout: the
 * customer's order history plus the category block for flights.
 */
class TamaraRiskAssessmentBuilder
{
    private const CABIN_CLASSES = [
        'E' => 'Economy',
        'Y' => 'Economy',
        'ECONOMY' => 'Economy',
        'PE' => 'Premium Economy',
        'W' => 'Premium Economy',
        'PREMIUM ECONOMY' => 'Premium Economy',
        'PREMIUM_ECONOMY' => 'Premium Economy',
        'B' => 'Business',
        'C' => 'Business',
        'BUSINESS' => 'Business',
        'F' => 'First',
        'FIRST' => 'First',
    ];

    /**
     * @return array<string, mixed>
     *
     * @throws TamaraCheckoutException When the booking lacks data Tamara requires (code 422).
     */
    public function forFlight(FlightBookings $booking, User $customer): array
    {
        return $this->customerHistory($customer) + [
            'flights_itinerary' => $this->flightsItinerary($booking),
        ];
    }

    /** @return array<string, mixed> */
    private function customerHistory(User $customer): array
    {
        $paid = PaymentAttempt::query()
            ->where('status', PaymentAttempt::STATUS_PAID)
            ->whereNotNull('paid_at')
            ->whereHas('booking', fn ($query) => $query->where('agent_id', $customer->id));

        return [
            'is_premium_customer' => false,
            'account_creation_date' => $this->date($customer->created_at ?? now()),
            'total_order_count' => (clone $paid)->count(),
            'date_first_paid' => $this->nullableDate((clone $paid)->min('paid_at')),
            'date_last_paid' => $this->nullableDate((clone $paid)->max('paid_at')),
            // Tamara's guide marks a score as required for flights but does not
            // define how to compute it; a fixed value is sent until Tamara asks otherwise.
            'risk_score' => 0,
        ];
    }

    /** @return array<string, mixed> */
    private function flightsItinerary(FlightBookings $booking): array
    {
        $flightData = is_array($booking->flight_data)
            ? $booking->flight_data
            : (json_decode((string) $booking->flight_data, true) ?: []);
        $flights = array_values((array) data_get($flightData, 'leg.flights', []));

        if ($flights === []) {
            throw new TamaraCheckoutException('The booking has no flight details for Tamara.', 422);
        }

        $outbound = $flights[0];
        $origin = $this->stringOrNull(data_get($outbound, 'from.iata'));
        $destination = $this->stringOrNull(data_get($outbound, 'to.iata'));
        $departure = $this->stringOrNull(data_get($outbound, 'departure_at'));

        if ($origin === null || $destination === null || $departure === null) {
            throw new TamaraCheckoutException('The booking is missing the route or departure date Tamara requires.', 422);
        }

        $passengers = $booking->pessangers()->orderBy('id')->get();
        $names = [];
        foreach ($passengers as $index => $passenger) {
            $names['passenger'.($index + 1).'_name'] = trim($passenger->first_name.' '.$passenger->last_name);
        }

        $itinerary = [
            'origin' => $origin,
            'destination' => $destination,
            'travel_type' => $this->travelType($outbound, $origin, $destination),
            'trip_type' => match (count($flights)) {
                1 => 'OneWay',
                2 => 'Return',
                default => 'MultipleDestination',
            },
            'class' => $this->cabinClass($outbound),
            'carrier' => $this->stringOrNull(data_get($outbound, 'marketing_carrier.name')) ?? 'Unknown',
            'number_of_passengers' => max(1, $passengers->count()),
            'ticket_delivery_recipient' => (string) $booking->main_email,
            'travel_date' => $this->date(Carbon::parse($departure)),
            'is_refundable_booking' => (bool) data_get($outbound, 'fares.0.is_refundable', data_get($outbound, 'is_refundable', false)),
        ];

        if ($names !== []) {
            $itinerary['name_of_passengers'] = $names;
        }

        return $itinerary;
    }

    /** @param array<string, mixed> $outbound */
    private function travelType(array $outbound, string $origin, string $destination): string
    {
        $originCountry = $this->stringOrNull(data_get($outbound, 'from.country.code')) ?? $this->airportCountry($origin);
        $destinationCountry = $this->stringOrNull(data_get($outbound, 'to.country.code')) ?? $this->airportCountry($destination);

        return $originCountry !== null && $originCountry === $destinationCountry
            ? 'Domestic'
            : 'International';
    }

    private function airportCountry(string $iata): ?string
    {
        $country = Airport::query()->where('iata_code', $iata)->value('iata_country_code');

        return $this->stringOrNull($country === null ? null : strtoupper((string) $country));
    }

    /** @param array<string, mixed> $outbound */
    private function cabinClass(array $outbound): string
    {
        $raw = data_get($outbound, 'segments.0.cabin_class', data_get($outbound, 'fares.0.cabin_class.0'));
        $raw = $this->stringOrNull(is_array($raw) ? ($raw[0] ?? null) : $raw);

        if ($raw === null) {
            return 'Economy';
        }

        return self::CABIN_CLASSES[strtoupper($raw)] ?? $raw;
    }

    private function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return $this->date(Carbon::parse($value));
        } catch (Throwable) {
            return null;
        }
    }

    private function date(mixed $value): string
    {
        return Carbon::parse($value)->format('d-m-Y');
    }

    private function stringOrNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
