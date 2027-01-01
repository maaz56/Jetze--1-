<?php

namespace Tests\Support;

use App\Models\BookingPriceSnapshot;
use App\Models\FlightBookings;
use App\Models\FlightPassenger;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Support\Str;

/** Database fixtures shared by the Tamara feature tests. */
final class TamaraFixtures
{
    public static function user(array $overrides = []): User
    {
        return User::unguarded(fn () => User::create($overrides + [
            'name' => 'Agent',
            'email' => Str::random(8).'@example.com',
            'password' => bcrypt('secret'),
            'role' => 'customer',
        ]));
    }

    public static function booking(User $user, array $overrides = []): FlightBookings
    {
        $booking = FlightBookings::create($overrides + [
            'agent_id' => $user->id,
            'main_email' => 'mona@example.com',
            'main_phone' => '+971501234567',
            'main_country' => 'AE',
            'flight_data' => json_encode(self::flightData()),
            'pnr_response' => '{}',
            'flight_id' => 'F1',
            'agency_email' => 'agency@example.com',
            'agency_phone' => '+971500000000',
            'status' => 'booked',
            'booking_mode' => 'B2C',
            'flight_provider' => 'at',
            'payment_expires_at' => now()->addMinutes(20),
        ]);

        $snapshot = BookingPriceSnapshot::create([
            'booking_id' => $booking->id,
            'provider' => 'at',
            'provider_amount' => 100,
            'provider_currency' => 'AED',
            'provider_rate_to_aed' => 1,
            'selling_amount' => 100,
            'selling_currency' => 'AED',
            'selling_rate_to_aed' => 1,
            'aed_amount' => 100,
        ]);
        $booking->update(['price_snapshot_id' => $snapshot->id]);

        return $booking->fresh();
    }

    /**
     * Booking flight_data in the shape stored for AT and Hakimi bookings.
     *
     * @param  list<array<string, mixed>>  $flights  Overrides for each leg (outbound first).
     */
    public static function flightData(array $flights = [[]]): array
    {
        $legs = array_map(fn (array $override) => array_replace_recursive([
            'from' => ['iata' => 'DEL', 'name' => 'Indira Gandhi', 'city' => 'Delhi', 'country' => ['code' => 'IN', 'name' => 'IN']],
            'to' => ['iata' => 'BOM', 'name' => 'Mumbai', 'city' => 'Mumbai', 'country' => ['code' => 'IN', 'name' => 'IN']],
            'departure_at' => '2027-01-23T06:20:00',
            'marketing_carrier' => ['iata' => 'SG', 'name' => 'SpiceJet'],
            'segments' => [['cabin_class' => 'E']],
            'fares' => [['is_refundable' => true, 'currency' => 'AED', 'total_price' => 100]],
        ], $override), $flights);

        return [
            'leg' => ['flights' => $legs, 'trip_nature' => count($legs) > 1 ? 'return' : 'oneway'],
            'provider' => ['name' => 'AT'],
            'currencyCode' => 'AED',
        ];
    }

    public static function passenger(FlightBookings $booking, string $first = 'Mona', string $last = 'Lisa'): FlightPassenger
    {
        return FlightPassenger::create([
            'booking_id' => $booking->id,
            'type' => 'ADT',
            'title' => 'Ms',
            'first_name' => $first,
            'last_name' => $last,
            'nationality' => 'AE',
            'document_type' => 'Passport',
            'document_no' => 'P'.Str::random(7),
            'expiry_date' => '2031-01-01',
            'issue_country' => 'AE',
        ]);
    }

    public static function attempt(FlightBookings $booking, array $overrides = []): PaymentAttempt
    {
        return PaymentAttempt::create($overrides + [
            'uuid' => (string) Str::uuid(),
            'booking_id' => $booking->id,
            'price_snapshot_id' => $booking->price_snapshot_id,
            'provider' => PaymentAttempt::PROVIDER_TAMARA,
            'reference_id' => 'JETZE-FLIGHT-'.$booking->id.'-'.Str::upper(Str::random(12)),
            'status' => PaymentAttempt::STATUS_CREATED,
            'amount' => '100.00',
            'base_amount' => '100.00',
            'currency' => 'AED',
            'provider_amount' => '100.00',
            'provider_currency' => 'AED',
            'exchange_rate' => '1.000000000000',
            'provider_checkout_id' => 'checkout-'.Str::random(8),
            'provider_charge_id' => 'order-1',
            'checkout_url' => 'https://checkout-sandbox.tamara.co/x',
        ]);
    }

    /** A Tamara order body as returned by GET /orders/{id}. */
    public static function order(PaymentAttempt $attempt, string $status, array $overrides = []): array
    {
        return $overrides + [
            'order_id' => $attempt->provider_charge_id,
            'order_reference_id' => $attempt->reference_id,
            'status' => $status,
            'total_amount' => ['amount' => 100.0, 'currency' => 'AED'],
            'transactions' => ['captures' => [], 'refunds' => [], 'cancels' => []],
        ];
    }

    /** An HS256 JWT like the one Tamara sends with every webhook. */
    public static function jwt(array $claims = ['iss' => 'Tamara'], string $secret = 'test-notification-token'): string
    {
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $signingInput = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])).'.'.$encode(json_encode($claims));

        return $signingInput.'.'.$encode(hash_hmac('sha256', $signingInput, $secret, true));
    }
}
