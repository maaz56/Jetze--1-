<?php

use App\Models\PaymentAttempt;
use App\Models\ProviderBookingEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\TamaraFixtures;

beforeEach(function () {
    config()->set('services.tamara.api_token', 'test-api-token');
    config()->set('services.tamara.base_url', 'https://api-sandbox.tamara.co');

    $this->user = TamaraFixtures::user();
    $this->booking = TamaraFixtures::booking($this->user);
    $this->paid = TamaraFixtures::attempt($this->booking, [
        'status' => PaymentAttempt::STATUS_PAID,
        'provider_capture_id' => 'cap-1',
        'captured_at' => now(),
        'paid_at' => now(),
    ]);
});

it('refunds the full captured amount by default and records the refund', function () {
    Http::fake(['*/payments/simplified-refund/order-1' => Http::response(['refund_id' => 'ref-1', 'status' => 'fully_refunded'])]);

    $this->artisan('payments:tamara:refund', ['attemptUuid' => $this->paid->uuid, '--comment' => 'Customer cancelled'])
        ->expectsOutputToContain('fully_refunded')
        ->assertExitCode(0);

    Http::assertSent(fn (Request $request) => $request->hasHeader('X-Idempotency-Key', $this->paid->reference_id.'-REFUND-100.00')
        && $request->data()['total_amount'] == ['amount' => 100.0, 'currency' => 'AED']
        && $request->data()['comment'] === 'Customer cancelled');
    expect(ProviderBookingEvent::query()
        ->where('booking_id', $this->booking->id)->where('stage', 'payment_refunded')->count())->toBe(1);
});

it('refunds a partial amount', function () {
    Http::fake(['*/payments/simplified-refund/order-1' => Http::response(['refund_id' => 'ref-2', 'status' => 'partially_refunded'])]);

    $this->artisan('payments:tamara:refund', ['attemptUuid' => $this->paid->uuid, '--amount' => '40'])
        ->assertExitCode(0);

    Http::assertSent(fn (Request $request) => $request->data()['total_amount'] == ['amount' => 40.0, 'currency' => 'AED']
        && $request->hasHeader('X-Idempotency-Key', $this->paid->reference_id.'-REFUND-40.00'));
});

it('refuses to refund more than was paid or an attempt that was never captured', function (string $case) {
    Http::fake();
    $uuid = $this->paid->uuid;
    $options = [];

    if ($case === 'too much') {
        $options = ['--amount' => '100.01'];
    } elseif ($case === 'zero') {
        $options = ['--amount' => '0'];
    } elseif ($case === 'not numeric') {
        $options = ['--amount' => 'abc'];
    } else {
        $uuid = TamaraFixtures::attempt($this->booking, ['provider_charge_id' => 'order-2'])->uuid;
    }

    $this->artisan('payments:tamara:refund', ['attemptUuid' => $uuid] + $options)->assertExitCode(1);

    Http::assertNothingSent();
})->with(['too much', 'zero', 'not numeric', 'uncaptured']);

it('fails for an unknown attempt or a non-Tamara attempt', function () {
    Http::fake();
    $tabby = TamaraFixtures::attempt($this->booking, ['provider' => PaymentAttempt::PROVIDER_TABBY]);

    $this->artisan('payments:tamara:refund', ['attemptUuid' => '00000000-0000-0000-0000-000000000000'])->assertExitCode(1);
    $this->artisan('payments:tamara:refund', ['attemptUuid' => $tabby->uuid])->assertExitCode(1);

    Http::assertNothingSent();
});

it('cancels an authorised order', function () {
    $attempt = TamaraFixtures::attempt($this->booking, ['provider_charge_id' => 'order-3']);
    Http::fake([
        '*/orders/order-3' => Http::response(TamaraFixtures::order($attempt, 'authorised')),
        '*/orders/order-3/cancel' => Http::response(['cancel_id' => 'can-1', 'status' => 'canceled']),
    ]);

    $this->artisan('payments:tamara:refund', ['attemptUuid' => $attempt->uuid, '--cancel' => true])
        ->expectsOutputToContain('canceled')
        ->assertExitCode(0);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api-sandbox.tamara.co/orders/order-3/cancel'
        && $request->hasHeader('X-Idempotency-Key', $attempt->reference_id.'-CANCEL'));
});

it('refuses to cancel an order that is not authorised', function () {
    $attempt = TamaraFixtures::attempt($this->booking, ['provider_charge_id' => 'order-4']);
    Http::fake(['*/orders/order-4' => Http::response(TamaraFixtures::order($attempt, 'fully_captured'))]);

    $this->artisan('payments:tamara:refund', ['attemptUuid' => $attempt->uuid, '--cancel' => true])->assertExitCode(1);

    Http::assertSentCount(1);
});

it('reports a Tamara failure instead of crashing', function () {
    Http::fake(['*/payments/simplified-refund/order-1' => Http::response(['message' => 'nope'], 400)]);

    $this->artisan('payments:tamara:refund', ['attemptUuid' => $this->paid->uuid])->assertExitCode(1);

    expect(ProviderBookingEvent::query()->where('stage', 'payment_refunded')->count())->toBe(0);
});
