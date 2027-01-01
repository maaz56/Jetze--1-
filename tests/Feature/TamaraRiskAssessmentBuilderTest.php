<?php

use App\Exceptions\TamaraCheckoutException;
use App\Models\Airport;
use App\Models\PaymentAttempt;
use App\Services\TamaraRiskAssessmentBuilder;
use Tests\Support\TamaraFixtures;

beforeEach(function () {
    $this->user = TamaraFixtures::user();
    $this->user->forceFill(['created_at' => '2024-03-05 10:00:00'])->save();
});

function tamaraBuildRisk($test, array $flights = [[]], array $bookingOverrides = [], int $passengers = 1): array
{
    $booking = TamaraFixtures::booking($test->user, $bookingOverrides + [
        'flight_data' => json_encode(TamaraFixtures::flightData($flights)),
    ]);
    for ($i = 1; $i <= $passengers; $i++) {
        TamaraFixtures::passenger($booking, 'First'.$i, 'Last'.$i);
    }

    return app(TamaraRiskAssessmentBuilder::class)->forFlight($booking->fresh(), $test->user->fresh());
}

it('builds the required customer history fields for a first-time customer', function () {
    $risk = tamaraBuildRisk($this);

    expect($risk['is_premium_customer'])->toBeFalse()
        ->and($risk['account_creation_date'])->toBe('05-03-2024')
        ->and($risk['total_order_count'])->toBe(0)
        ->and($risk['date_first_paid'])->toBeNull()
        ->and($risk['date_last_paid'])->toBeNull()
        ->and($risk['risk_score'])->toBe(0)
        ->and($risk)->not->toHaveKeys(['account_security', 'order_count_last_24h']);
});

it('counts the customer previous paid payments and reports first and last paid dates', function () {
    $earlier = TamaraFixtures::booking($this->user);
    $latest = TamaraFixtures::booking($this->user);
    TamaraFixtures::attempt($earlier, ['status' => PaymentAttempt::STATUS_PAID, 'paid_at' => '2026-06-01 09:00:00']);
    TamaraFixtures::attempt($latest, ['status' => PaymentAttempt::STATUS_PAID, 'paid_at' => '2026-11-20 18:30:00']);
    TamaraFixtures::attempt($latest, ['status' => PaymentAttempt::STATUS_FAILED]);
    $otherUser = TamaraFixtures::user();
    TamaraFixtures::attempt(TamaraFixtures::booking($otherUser), ['status' => PaymentAttempt::STATUS_PAID, 'paid_at' => '2026-12-01 00:00:00']);

    $risk = tamaraBuildRisk($this);

    expect($risk['total_order_count'])->toBe(2)
        ->and($risk['date_first_paid'])->toBe('01-06-2026')
        ->and($risk['date_last_paid'])->toBe('20-11-2026');
});

it('describes a domestic one-way flight', function () {
    $risk = tamaraBuildRisk($this, passengers: 2);

    expect($risk['flights_itinerary'])->toBe([
        'origin' => 'DEL',
        'destination' => 'BOM',
        'travel_type' => 'Domestic',
        'trip_type' => 'OneWay',
        'class' => 'Economy',
        'carrier' => 'SpiceJet',
        'number_of_passengers' => 2,
        'ticket_delivery_recipient' => 'mona@example.com',
        'travel_date' => '23-01-2027',
        'is_refundable_booking' => true,
        'name_of_passengers' => ['passenger1_name' => 'First1 Last1', 'passenger2_name' => 'First2 Last2'],
    ]);
});

it('describes an international return flight by its outbound leg', function () {
    $risk = tamaraBuildRisk($this, [
        ['from' => ['iata' => 'DXB', 'country' => ['code' => 'AE']], 'to' => ['iata' => 'LHR', 'country' => ['code' => 'GB']], 'departure_at' => '2027-02-10T23:50:00.000Z'],
        ['from' => ['iata' => 'LHR', 'country' => ['code' => 'GB']], 'to' => ['iata' => 'DXB', 'country' => ['code' => 'AE']], 'departure_at' => '2027-02-20T10:00:00'],
    ]);

    expect($risk['flights_itinerary']['origin'])->toBe('DXB')
        ->and($risk['flights_itinerary']['destination'])->toBe('LHR')
        ->and($risk['flights_itinerary']['travel_type'])->toBe('International')
        ->and($risk['flights_itinerary']['trip_type'])->toBe('Return')
        ->and($risk['flights_itinerary']['travel_date'])->toBe('10-02-2027');
});

it('falls back to the airports table, then to International, when the booking has no country', function () {
    Airport::create(['iata_code' => 'DEL', 'iata_country_code' => 'IN', 'name' => 'Delhi']);
    Airport::create(['iata_code' => 'BOM', 'iata_country_code' => 'IN', 'name' => 'Mumbai']);
    $noCountry = ['from' => ['country' => null], 'to' => ['country' => null]];

    expect(tamaraBuildRisk($this, [$noCountry])['flights_itinerary']['travel_type'])->toBe('Domestic');

    Airport::query()->delete();
    expect(tamaraBuildRisk($this, [$noCountry])['flights_itinerary']['travel_type'])->toBe('International');
});

it('maps fare cabin codes to readable classes', function (string $code, string $expected) {
    $risk = tamaraBuildRisk($this, [['segments' => [['cabin_class' => $code]]]]);

    expect($risk['flights_itinerary']['class'])->toBe($expected);
})->with([
    'economy code' => ['E', 'Economy'],
    'economy word' => ['Economy', 'Economy'],
    'business code' => ['B', 'Business'],
    'first code' => ['F', 'First'],
    'premium economy' => ['PE', 'Premium Economy'],
]);

it('defaults unknown carrier and non-refundable fares', function () {
    $risk = tamaraBuildRisk($this, [[
        'marketing_carrier' => ['name' => null],
        'fares' => [['is_refundable' => false]],
    ]]);

    expect($risk['flights_itinerary']['carrier'])->toBe('Unknown')
        ->and($risk['flights_itinerary']['is_refundable_booking'])->toBeFalse();
});

it('refuses a booking without the data Tamara requires', function (array $leg) {
    expect(fn () => tamaraBuildRisk($this, [$leg]))->toThrow(TamaraCheckoutException::class);
})->with([
    'no origin' => [['from' => ['iata' => null]]],
    'no destination' => [['to' => ['iata' => null]]],
    'no departure' => [['departure_at' => null]],
]);

it('refuses a booking with no flight legs at all', function () {
    $booking = TamaraFixtures::booking($this->user, ['flight_data' => json_encode(['leg' => ['flights' => []]])]);

    expect(fn () => app(TamaraRiskAssessmentBuilder::class)->forFlight($booking, $this->user))
        ->toThrow(TamaraCheckoutException::class);
});
