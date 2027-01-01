<?php

use App\Jobs\CancelBookingJob;
use App\Jobs\FulfilAtNomodPayment;
use App\Models\PaymentAttempt;
use App\Services\AtNomodFulfilmentService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TamaraFixtures;

beforeEach(function () {
    Queue::fake();
    $this->user = TamaraFixtures::user();
    $this->booking = TamaraFixtures::booking($this->user);
});

it('lets the AT fulfilment claim a paid Tamara attempt', function () {
    $attempt = TamaraFixtures::attempt($this->booking, [
        'status' => PaymentAttempt::STATUS_PAID,
        'fulfilment_status' => PaymentAttempt::FULFILMENT_PENDING,
    ]);

    $claim = (new ReflectionMethod(AtNomodFulfilmentService::class, 'claim'));
    $claim->setAccessible(true);
    $result = $claim->invoke(app(AtNomodFulfilmentService::class), $attempt->id);

    expect($result)->not->toBeNull()
        ->and($result['attempt']->id)->toBe($attempt->id);
});

it('still ignores providers that are not card providers', function () {
    $attempt = TamaraFixtures::attempt($this->booking, [
        'provider' => 'wallet',
        'status' => PaymentAttempt::STATUS_PAID,
    ]);

    $claim = (new ReflectionMethod(AtNomodFulfilmentService::class, 'claim'));
    $claim->setAccessible(true);

    expect($claim->invoke(app(AtNomodFulfilmentService::class), $attempt->id))->toBeNull();
});

it('recovers a paid Tamara AT fulfilment that was never dispatched', function () {
    $attempt = TamaraFixtures::attempt($this->booking, [
        'status' => PaymentAttempt::STATUS_PAID,
        'fulfilment_status' => PaymentAttempt::FULFILMENT_PENDING,
    ]);

    $this->artisan('payments:nomod:recover-at-fulfilments')->assertExitCode(0);

    Queue::assertPushed(FulfilAtNomodPayment::class, fn ($job) => $job->paymentAttemptId === $attempt->id);
});

it('expires an unpaid Tamara attempt once the booking payment window has passed', function () {
    $attempt = TamaraFixtures::attempt($this->booking);
    $this->booking->update(['payment_expires_at' => now()->subMinute()]);

    $this->artisan('payments:nomod:recover-at-fulfilments')->assertExitCode(0);

    expect($attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_CANCELLED);
});

it('quarantines a Tamara fulfilment whose worker died mid-request', function () {
    $attempt = TamaraFixtures::attempt($this->booking, [
        'status' => PaymentAttempt::STATUS_PAID,
        'fulfilment_status' => PaymentAttempt::FULFILMENT_PROCESSING,
        'fulfilment_started_at' => now()->subMinutes(30),
    ]);

    $this->artisan('payments:nomod:recover-at-fulfilments')->assertExitCode(0);

    expect($attempt->fresh()->fulfilment_status)->toBe(PaymentAttempt::FULFILMENT_RECONCILIATION_REQUIRED);
});

it('does not auto-cancel a booking that has a paid Tamara attempt', function () {
    TamaraFixtures::attempt($this->booking, ['status' => PaymentAttempt::STATUS_PAID]);
    Log::spy();

    (new CancelBookingJob($this->booking))->handle();

    Log::shouldHaveReceived('info')->withArgs(fn ($message) => is_string($message) && str_contains($message, 'skipping auto-cancel'))->once();
});
