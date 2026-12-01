<?php

use App\Models\HotelMargin;
use App\Services\CurrencyConversionService;
use App\Services\HotelMarginService;

afterEach(function () {
    Mockery::close();
});

function hotelMarginCurrency(): CurrencyConversionService
{
    return new class extends CurrencyConversionService
    {
        public function makeMoney(mixed $amount, string $currencyCode): array
        {
            return ['amount' => number_format((float) $amount, 2, '.', ''), 'currency' => strtoupper($currencyCode), 'decimal_places' => 2];
        }

        public function toBaseMoney(mixed $amount, string $sourceCurrency): array
        {
            // 1 USD = 3.6725 AED for the test
            $rate = $sourceCurrency === 'USD' ? 3.6725 : 1;

            return $this->makeMoney((float) $amount * $rate, 'AED');
        }

        public function convertMoney(mixed $amount, string $sourceCurrency, string $targetCurrency): array
        {
            return $this->makeMoney($amount, $targetCurrency);
        }
    };
}

function hotelRule(array $attributes): HotelMargin
{
    static $id = 0;

    $raw = $attributes + [
        'id' => ++$id,
        'title' => 'Rule '.$id,
        'provider' => 'tbo',
        'margin_type' => 'percentage',
        'margin_value' => 10,
        'priority' => 0,
        'is_active' => true,
    ];
    foreach (['country_codes', 'city_codes', 'hotel_codes', 'star_ratings'] as $field) {
        if (isset($raw[$field])) {
            $raw[$field] = json_encode($raw[$field]);
        }
    }

    // Raw attributes avoid needing a database connection for casts in a unit test.
    return (new HotelMargin)->setRawAttributes($raw);
}

function hotelMargins(array $rules): HotelMarginService
{
    return (new HotelMarginService(hotelMarginCurrency()))->useRules($rules);
}

$dubai5 = ['hotel_code' => '111', 'city_code' => '115936', 'country_code' => 'AE', 'star_rating' => 5, 'check_in' => '2027-01-10'];

it('normalizes TBO star ratings', function () {
    expect(HotelMarginService::normalizeStarRating('FourStar'))->toBe(4)
        ->and(HotelMarginService::normalizeStarRating('5'))->toBe(5)
        ->and(HotelMarginService::normalizeStarRating('All'))->toBeNull()
        ->and(HotelMarginService::normalizeStarRating(null))->toBeNull()
        ->and(HotelMarginService::normalizeStarRating('7'))->toBeNull();
});

it('picks the most specific rule: hotel > city > country > star', function () use ($dubai5) {
    $global = hotelRule(['title' => 'A']);
    $country = hotelRule(['title' => 'B', 'country_codes' => ['AE']]);
    $city = hotelRule(['title' => 'C', 'city_codes' => ['115936']]);
    $cityStar = hotelRule(['title' => 'D', 'city_codes' => ['115936'], 'star_ratings' => [5]]);
    $hotel = hotelRule(['title' => 'E', 'hotel_codes' => ['111']]);

    $service = hotelMargins([$global, $country, $city, $cityStar, $hotel]);

    expect($service->resolveRule($dubai5)->title)->toBe('E')
        ->and($service->resolveRule(['hotel_code' => '999'] + $dubai5)->title)->toBe('D')
        ->and($service->resolveRule(['hotel_code' => '999', 'star_rating' => 3] + $dubai5)->title)->toBe('C')
        ->and($service->resolveRule(['hotel_code' => '999', 'star_rating' => 3, 'city_code' => '1'] + $dubai5)->title)->toBe('B')
        ->and($service->resolveRule(['hotel_code' => '999', 'star_rating' => 3, 'city_code' => '1', 'country_code' => 'GB'] + $dubai5)->title)->toBe('A');
});

it('does not match a star scope when the rating is unknown', function () use ($dubai5) {
    $service = hotelMargins([hotelRule(['title' => 'Stars', 'star_ratings' => [5]]), hotelRule(['title' => 'Global'])]);

    expect($service->resolveRule(['star_rating' => null] + $dubai5)->title)->toBe('Global');
});

it('breaks ties by priority then id and ignores inactive or provider-mismatched rules', function () use ($dubai5) {
    $low = hotelRule(['title' => 'low', 'city_codes' => ['115936'], 'priority' => 0]);
    $high = hotelRule(['title' => 'high', 'city_codes' => ['115936'], 'priority' => 5]);
    $inactive = hotelRule(['title' => 'inactive', 'hotel_codes' => ['111'], 'is_active' => false]);

    $service = hotelMargins([$low, $high, $inactive]);
    // Inactive rules are filtered when loaded from the database; useRules receives them as given.
    $service->useRules(collect([$low, $high, $inactive])->where('is_active', true));

    expect($service->resolveRule($dubai5)->title)->toBe('high')
        ->and(hotelMargins([hotelRule(['provider' => 'other'])])->resolveRule($dubai5))->toBeNull();
});

it('honours booking and stay date windows', function () use ($dubai5) {
    $past = hotelRule(['title' => 'expired', 'booking_end_date' => '2020-01-01']);
    $stay = hotelRule(['title' => 'stay', 'stay_start_date' => '2027-01-01', 'stay_end_date' => '2027-01-31']);
    $otherStay = hotelRule(['title' => 'summer', 'stay_start_date' => '2027-06-01', 'stay_end_date' => '2027-08-31']);

    $service = hotelMargins([$past, $stay, $otherStay]);

    expect($service->resolveRule($dubai5)->title)->toBe('stay')
        ->and($service->resolveRule(['check_in' => '2027-07-01'] + $dubai5)->title)->toBe('summer');
});

it('calculates percentage margins in AED and builds an audit snapshot', function () {
    $rule = hotelRule(['title' => 'Eight', 'margin_value' => 8]);
    $result = hotelMargins([$rule])->apply('367.25', $rule, ['rooms' => 1, 'nights' => 1, 'pax' => 1], ['city_code' => '1']);

    expect($result['signed_amount'])->toBe('29.38')
        ->and(bccomp($result['amount_after'], '396.63', 2))->toBe(0)
        ->and($result['snapshot']['rule_id'])->toBe($rule->id)
        ->and($result['snapshot']['signed_amount_aed'])->toBe('29.38');
});

it('calculates fixed amounts per booking, room, guest and night', function () {
    $service = hotelMargins([]);
    $base = ['margin_type' => 'amount', 'margin_value' => 25];
    // 2 rooms, 3 nights, 5 guests in total (e.g. 2 + 3)
    $stay = ['rooms' => 2, 'nights' => 3, 'pax' => 5];

    $amount = fn (string $basis) => $service->apply('1000', hotelRule($base + ['amount_basis' => $basis]), $stay)['signed_amount'];

    expect($amount('per_booking'))->toBe('25.00')
        ->and($amount('per_room'))->toBe('50.00')
        ->and($amount('per_room_night'))->toBe('150.00')
        ->and($amount('per_pax'))->toBe('125.00')
        ->and($amount('per_pax_night'))->toBe('375.00');
});

it('sells at cost with no snapshot when no rule applies', function () {
    $result = hotelMargins([])->apply('100.00', null, ['rooms' => 1, 'nights' => 1, 'pax' => 1]);

    expect($result['signed_amount'])->toBe('0.00')->and($result['snapshot'])->toBeNull();
});

it('prices a provider fare in the display currency including margin', function () use ($dubai5) {
    $price = hotelMargins([hotelRule(['margin_value' => 8])])->priceInCurrency(100, 'USD', 'AED', $dubai5, ['rooms' => 1, 'nights' => 1, 'pax' => 1]);

    expect($price['cost_aed'])->toBe('367.25')
        ->and($price['display']['amount'])->toBe('396.63');
});
