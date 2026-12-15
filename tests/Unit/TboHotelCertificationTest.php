<?php

use App\Http\Controllers\Api\HotelController;
use App\Jobs\SyncTboHotelBookingDetailJob;
use App\Models\HotelBooking;
use App\Models\HotelPrebook;
use App\Services\HotelBookingDetailSyncService;
use App\Services\TboHotelService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Testing\TestCase;

uses(TestCase::class);

function hotelControllerWithoutConstructor(): HotelController
{
    return (new ReflectionClass(HotelController::class))->newInstanceWithoutConstructor();
}

function callProtected(object $object, string $method, array $arguments = []): mixed
{
    $reflection = new ReflectionMethod($object, $method);
    $reflection->setAccessible(true);

    return $reflection->invokeArgs($object, $arguments);
}

function prebookWithFares(float $searchFare, float $finalFare, string $searchCurrency = 'USD', string $finalCurrency = 'USD'): HotelPrebook
{
    return new HotelPrebook([
        'search_room' => ['TotalFare' => $searchFare, 'Currency' => $searchCurrency, 'BookingCode' => 'X'],
        'tbo_response' => ['HotelResult' => [[
            'Currency' => $finalCurrency,
            'Rooms' => [['TotalFare' => $finalFare, 'BookingCode' => 'X']],
        ]]],
    ]);
}

it('sends the search ResponseTime as an integer', function () {
    $service = new TboHotelService();
    $payload = callProtected($service, 'normalizeSearchPayload', [['ResponseTime' => 23.0, 'HotelCodes' => '1']]);

    expect($payload['ResponseTime'])->toBeInt()->toBe(23);
    expect(json_encode($payload))->toContain('"ResponseTime":23,');
});

it('flags a fare increase above 0.5% for re-confirmation', function () {
    $controller = hotelControllerWithoutConstructor();

    $small = callProtected($controller, 'prebookPriceChange', [prebookWithFares(100.00, 100.40)]);
    expect($small['changed'])->toBeTrue()->and($small['requires_confirmation'])->toBeFalse();

    $large = callProtected($controller, 'prebookPriceChange', [prebookWithFares(100.00, 101.00)]);
    expect($large['requires_confirmation'])->toBeTrue()->and($large['direction'])->toBe('increase');

    $drop = callProtected($controller, 'prebookPriceChange', [prebookWithFares(100.00, 90.00)]);
    expect($drop['changed'])->toBeTrue()->and($drop['requires_confirmation'])->toBeFalse();

    $same = callProtected($controller, 'prebookPriceChange', [prebookWithFares(100.00, 100.00)]);
    expect($same['changed'])->toBeFalse();
});

it('rejects duplicate guest names across rooms', function () {
    $controller = hotelControllerWithoutConstructor();
    $prebook = new HotelPrebook();
    $prebook->setRelation('searchSession', (object) ['pax_rooms' => [
        ['Adults' => 1, 'Children' => 0],
        ['Adults' => 1, 'Children' => 0],
    ]]);

    $rooms = fn (string $second) => [
        ['customer_names' => [['type' => 'Adult', 'first_name' => 'Daniel', 'last_name' => 'Hughes']]],
        ['customer_names' => [['type' => 'Adult', 'first_name' => $second, 'last_name' => 'hughes']]],
    ];

    expect(fn () => callProtected($controller, 'validateBookingGuests', [$prebook, $rooms('daniel')]))
        ->toThrow(ValidationException::class);

    callProtected($controller, 'validateBookingGuests', [$prebook, $rooms('Samuel')]);
    expect(true)->toBeTrue();
});

it('only accepts child ages 1 to 17', function () {
    $controller = hotelControllerWithoutConstructor();
    $room = fn (int $age) => [['children' => 1, 'children_ages' => [$age]]];

    callProtected($controller, 'validateChildrenAges', [$room(1)]);
    callProtected($controller, 'validateChildrenAges', [$room(17)]);

    foreach ([0, 18] as $age) {
        expect(fn () => callProtected($controller, 'validateChildrenAges', [$room($age)]))
            ->toThrow(ValidationException::class);
    }
});

it('allows letters and spaces in guest names but no digits or symbols', function () {
    $regex = (new ReflectionClass(HotelController::class))->getConstant('GUEST_NAME_REGEX');

    expect(preg_match($regex, 'De Souza'))->toBe(1)
        ->and(preg_match($regex, 'Daniel'))->toBe(1)
        ->and(preg_match($regex, 'Ann2'))->toBe(0)
        ->and(preg_match($regex, "O'Brien"))->toBe(0)
        ->and(preg_match($regex, ' Leading'))->toBe(0);
});

it('schedules BookingDetail 120 seconds after the Book response', function () {
    Queue::fake();
    config(['tbohotel.booking_detail_delay' => 120]);

    $booking = new HotelBooking();
    $booking->id = 42;
    HotelBookingDetailSyncService::scheduleAfterBook($booking);

    Queue::assertPushed(SyncTboHotelBookingDetailJob::class, function ($job) {
        return $job->bookingId === 42
            && $job->delay instanceof DateTimeInterface
            && abs($job->delay->getTimestamp() - (time() + 120)) <= 2;
    });
});

it('maps TBO booking statuses to local statuses', function () {
    expect(HotelBookingDetailSyncService::localStatusForProviderBooking('Cancelled', 'confirmed'))->toBe('cancelled')
        ->and(HotelBookingDetailSyncService::localStatusForProviderBooking('Confirmed', 'unknown'))->toBe('confirmed')
        ->and(HotelBookingDetailSyncService::localStatusForProviderBooking('Pending', 'unknown'))->toBe('unknown');
});
