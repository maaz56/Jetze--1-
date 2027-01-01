<?php

use App\Exceptions\TamaraCheckoutException;
use App\Jobs\FulfilAtNomodPayment;
use App\Models\PaymentAttempt;
use App\Models\ProviderBookingEvent;
use App\Services\TamaraPaymentReconciler;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TamaraFixtures;

beforeEach(function () {
    config()->set('services.tamara.api_token', 'test-api-token');
    config()->set('services.tamara.base_url', 'https://api-sandbox.tamara.co');
    config()->set('services.tamara.currency', 'AED');
    Queue::fake();

    $this->user = TamaraFixtures::user();
    $this->booking = TamaraFixtures::booking($this->user);
    $this->attempt = TamaraFixtures::attempt($this->booking);
});

function tamaraSentPaths(): array
{
    return Http::recorded()
        ->map(fn (array $pair) => $pair[0]->method().' '.parse_url($pair[0]->url(), PHP_URL_PATH))
        ->values()
        ->all();
}

it('authorises and captures an approved order, then fulfils an AT booking once', function () {
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'approved')),
        '*/orders/order-1/authorise' => Http::response(['order_id' => 'order-1', 'status' => 'authorised']),
        '*/payments/capture' => Http::response(['capture_id' => 'cap-1', 'status' => 'fully_captured']),
    ]);
    $reconciler = app(TamaraPaymentReconciler::class);

    $synced = $reconciler->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_PAID)
        ->and($synced->provider_status)->toBe('authorised')
        ->and($synced->provider_capture_id)->toBe('cap-1')
        ->and($synced->captured_at)->not->toBeNull()
        ->and($synced->paid_at)->not->toBeNull();
    expect(tamaraSentPaths())->toBe([
        'GET /orders/order-1',
        'POST /orders/order-1/authorise',
        'POST /payments/capture',
    ]);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api-sandbox.tamara.co/payments/capture'
        && $request->hasHeader('X-Idempotency-Key', $this->attempt->reference_id.'-CAPTURE')
        && $request->data()['total_amount'] == ['amount' => 100.0, 'currency' => 'AED']);
    Queue::assertPushed(FulfilAtNomodPayment::class, 1);
    expect(ProviderBookingEvent::query()->where('booking_id', $this->booking->id)->where('stage', 'payment_paid')->count())->toBe(1);

    // A second sync of a settled attempt must not call Tamara or dispatch again.
    Http::fake();
    $reconciler->syncFlight($synced->fresh());
    Http::assertNothingSent();
    Queue::assertPushed(FulfilAtNomodPayment::class, 1);
});

it('only captures an order that is already authorised', function () {
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'authorised')),
        '*/payments/capture' => Http::response(['capture_id' => 'cap-2', 'status' => 'fully_captured']),
    ]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_PAID)
        ->and($synced->provider_capture_id)->toBe('cap-2');
    expect(tamaraSentPaths())->toBe(['GET /orders/order-1', 'POST /payments/capture']);
});

it('records an order that was already captured without capturing again', function () {
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'fully_captured', [
            'transactions' => ['captures' => [['capture_id' => 'cap-9']], 'refunds' => [], 'cancels' => []],
        ])),
    ]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_PAID)
        ->and($synced->provider_capture_id)->toBe('cap-9');
    expect(tamaraSentPaths())->toBe(['GET /orders/order-1']);
    Queue::assertPushed(FulfilAtNomodPayment::class, 1);
});

it('leaves a new order untouched', function () {
    Http::fake(['*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'new'))]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_CREATED);
    expect(tamaraSentPaths())->toBe(['GET /orders/order-1']);
    Queue::assertNothingPushed();
});

it('marks declined, expired and canceled orders as failed', function (string $tamaraStatus) {
    Http::fake(['*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, $tamaraStatus))]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_FAILED)
        ->and($synced->provider_status)->toBe($tamaraStatus)
        ->and($synced->failed_at)->not->toBeNull();
    Queue::assertNothingPushed();
})->with(['declined', 'expired', 'canceled']);

it('refuses to reconcile an order whose data does not match the attempt', function (array $override) {
    Http::fake(['*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'approved', $override))]);

    expect(fn () => app(TamaraPaymentReconciler::class)->syncFlight($this->attempt))
        ->toThrow(TamaraCheckoutException::class);

    expect($this->attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_CREATED);
    expect(tamaraSentPaths())->toBe(['GET /orders/order-1']);
})->with([
    'wrong amount' => [['total_amount' => ['amount' => 99.0, 'currency' => 'AED']]],
    'wrong currency' => [['total_amount' => ['amount' => 100.0, 'currency' => 'SAR']]],
    'wrong reference' => [['order_reference_id' => 'JETZE-FLIGHT-999-OTHER']],
    'wrong order id' => [['order_id' => 'order-2']],
]);

it('cancels instead of capturing when the payment window already expired', function () {
    $this->booking->update(['payment_expires_at' => now()->subMinute()]);
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'approved')),
        '*/orders/order-1/authorise' => Http::response(['order_id' => 'order-1', 'status' => 'authorised']),
        '*/orders/order-1/cancel' => Http::response(['cancel_id' => 'can-1', 'status' => 'canceled']),
    ]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_FAILED)
        ->and($synced->provider_status)->toBe('canceled')
        ->and($synced->fulfilment_status)->toBe(PaymentAttempt::FULFILMENT_RECONCILIATION_REQUIRED)
        ->and($synced->fulfilment_error)->toContain('Tamara');
    expect(tamaraSentPaths())->toBe([
        'GET /orders/order-1',
        'POST /orders/order-1/authorise',
        'POST /orders/order-1/cancel',
    ]);
    Queue::assertNothingPushed();
    expect(ProviderBookingEvent::query()->where('booking_id', $this->booking->id)->where('stage', 'payment_after_expiry')->count())->toBe(1);
});

it('cancels an authorised duplicate payment for an already paid booking', function () {
    TamaraFixtures::attempt($this->booking, [
        'status' => PaymentAttempt::STATUS_PAID,
        'provider_charge_id' => 'order-0',
    ]);
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'authorised')),
        '*/orders/order-1/cancel' => Http::response(['cancel_id' => 'can-2', 'status' => 'canceled']),
    ]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_FAILED)
        ->and($synced->fulfilment_status)->toBe(PaymentAttempt::FULFILMENT_DUPLICATE_PAYMENT_REVIEW);
    expect(tamaraSentPaths())->toBe(['GET /orders/order-1', 'POST /orders/order-1/cancel']);
    Queue::assertNothingPushed();
});

it('keeps an already captured duplicate as paid for manual review because it cannot be cancelled', function () {
    $this->booking->update(['payment_expires_at' => now()->subMinute()]);
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'fully_captured', [
            'transactions' => ['captures' => [['capture_id' => 'cap-7']], 'refunds' => [], 'cancels' => []],
        ])),
    ]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_PAID)
        ->and($synced->provider_capture_id)->toBe('cap-7')
        ->and($synced->fulfilment_status)->toBe(PaymentAttempt::FULFILMENT_RECONCILIATION_REQUIRED);
    expect(tamaraSentPaths())->toBe(['GET /orders/order-1']);
    Queue::assertNothingPushed();
});

it('does not mark the attempt paid when the capture call fails', function () {
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'authorised')),
        '*/payments/capture' => Http::response(['message' => 'boom'], 500),
    ]);

    expect(fn () => app(TamaraPaymentReconciler::class)->syncFlight($this->attempt))
        ->toThrow(TamaraCheckoutException::class);

    $fresh = $this->attempt->fresh();
    expect($fresh->status)->toBe(PaymentAttempt::STATUS_CREATED)
        ->and($fresh->provider_capture_id)->toBeNull();
    Queue::assertNothingPushed();
});

it('carries on when a concurrent authorise already moved the order forward', function () {
    Http::fake([
        '*/orders/order-1' => Http::sequence()
            ->push(TamaraFixtures::order($this->attempt, 'approved'))
            ->push(TamaraFixtures::order($this->attempt, 'authorised')),
        '*/orders/order-1/authorise' => Http::response(['message' => 'already authorised'], 409),
        '*/payments/capture' => Http::response(['capture_id' => 'cap-3', 'status' => 'fully_captured']),
    ]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_PAID)
        ->and($synced->provider_capture_id)->toBe('cap-3');
});

it('tickets a Hakimi booking locally without dispatching the AT job', function () {
    $this->booking->update(['flight_provider' => 'hakimi']);
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($this->attempt, 'authorised')),
        '*/payments/capture' => Http::response(['capture_id' => 'cap-4', 'status' => 'fully_captured']),
    ]);

    $synced = app(TamaraPaymentReconciler::class)->syncFlight($this->attempt);

    expect($synced->status)->toBe(PaymentAttempt::STATUS_PAID)
        ->and($synced->fulfilment_status)->toBe(PaymentAttempt::FULFILMENT_COMPLETED)
        ->and($this->booking->fresh()->status)->toBe('ticketed');
    Queue::assertNothingPushed();
});

it('ignores attempts from other providers and attempts without an order id', function () {
    Http::fake();
    $reconciler = app(TamaraPaymentReconciler::class);

    $reconciler->syncFlight(TamaraFixtures::attempt($this->booking, ['provider' => PaymentAttempt::PROVIDER_TABBY]));
    $reconciler->syncFlight(TamaraFixtures::attempt($this->booking, ['provider_charge_id' => null]));

    Http::assertNothingSent();
});
