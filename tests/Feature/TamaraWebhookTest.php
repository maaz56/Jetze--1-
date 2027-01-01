<?php

use App\Jobs\FulfilAtNomodPayment;
use App\Models\PaymentAttempt;
use App\Models\PaymentWebhookEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TamaraFixtures;

beforeEach(function () {
    config()->set('services.tamara.api_token', 'test-api-token');
    config()->set('services.tamara.notification_token', 'test-notification-token');
    config()->set('services.tamara.base_url', 'https://api-sandbox.tamara.co');
    config()->set('services.tamara.currency', 'AED');
    Queue::fake();

    $this->user = TamaraFixtures::user();
    $this->booking = TamaraFixtures::booking($this->user);
    $this->attempt = TamaraFixtures::attempt($this->booking);
});

function tamaraWebhookPayload($test, string $event = 'order_approved', array $data = []): array
{
    return [
        'order_id' => $test->attempt->provider_charge_id,
        'order_reference_id' => $test->attempt->reference_id,
        'order_number' => $test->attempt->reference_id,
        'event_type' => $event,
        'data' => $data,
    ];
}

function tamaraFakePaidFlow($test): void
{
    Http::fake([
        '*/orders/order-1' => Http::response(TamaraFixtures::order($test->attempt, 'approved')),
        '*/orders/order-1/authorise' => Http::response(['order_id' => 'order-1', 'status' => 'authorised']),
        '*/payments/capture' => Http::response(['capture_id' => 'cap-1', 'status' => 'fully_captured']),
    ]);
}

it('accepts an approved order webhook signed with the notification token and settles the payment', function () {
    tamaraFakePaidFlow($this);

    $this->postJson('/api/webhooks/tamara?tamaraToken='.TamaraFixtures::jwt(), tamaraWebhookPayload($this))
        ->assertOk()
        ->assertJson(['received' => true]);

    expect($this->attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_PAID);
    Queue::assertPushed(FulfilAtNomodPayment::class, 1);

    $event = PaymentWebhookEvent::query()->where('provider', 'tamara')->firstOrFail();
    expect($event->event_type)->toBe('order_approved')
        ->and($event->processing_status)->toBe('processed')
        ->and($event->signature_verified)->toBeTrue()
        ->and($event->payment_attempt_id)->toBe($this->attempt->id)
        ->and($event->payload['order_id'])->toBe('order-1');
});

it('also accepts the token as a bearer header', function () {
    tamaraFakePaidFlow($this);

    $this->postJson('/api/webhooks/tamara', tamaraWebhookPayload($this), [
        'Authorization' => 'Bearer '.TamaraFixtures::jwt(),
    ])->assertOk();

    expect($this->attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_PAID);
});

it('rejects webhooks without a valid token and stores nothing', function (?string $token) {
    Http::fake();
    $url = '/api/webhooks/tamara'.($token === null ? '' : '?tamaraToken='.$token);

    $this->postJson($url, tamaraWebhookPayload($this))->assertUnauthorized();

    Http::assertNothingSent();
    expect(PaymentWebhookEvent::query()->count())->toBe(0)
        ->and($this->attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_CREATED);
})->with([
    'missing' => [null],
    'garbage' => ['not-a-jwt'],
    'wrong secret' => [TamaraFixtures::jwt(['iss' => 'Tamara'], 'another-secret')],
    'expired' => [TamaraFixtures::jwt(['iss' => 'Tamara', 'exp' => time() - 60])],
]);

it('does not reconcile the same webhook twice', function () {
    tamaraFakePaidFlow($this);
    $url = '/api/webhooks/tamara?tamaraToken='.TamaraFixtures::jwt();

    $this->postJson($url, tamaraWebhookPayload($this))->assertOk();
    Http::fake();
    $this->postJson($url, tamaraWebhookPayload($this))->assertOk();

    Http::assertNothingSent();
    expect(PaymentWebhookEvent::query()->count())->toBe(1);
    Queue::assertPushed(FulfilAtNomodPayment::class, 1);
});

it('distinguishes webhook events of the same order by type and transaction id', function () {
    Http::fake();
    $url = '/api/webhooks/tamara?tamaraToken='.TamaraFixtures::jwt();
    $this->attempt->update(['status' => PaymentAttempt::STATUS_PAID]);

    $this->postJson($url, tamaraWebhookPayload($this, 'order_captured', ['capture_id' => 'cap-1']))->assertOk();
    $this->postJson($url, tamaraWebhookPayload($this, 'order_refunded', ['refund_id' => 'ref-1']))->assertOk();
    $this->postJson($url, tamaraWebhookPayload($this, 'order_refunded', ['refund_id' => 'ref-2']))->assertOk();

    expect(PaymentWebhookEvent::query()->count())->toBe(3);
});

it('asks Tamara to retry when the payment attempt is not known yet', function () {
    Http::fake();
    $payload = tamaraWebhookPayload($this);
    $payload['order_id'] = 'order-unknown';

    $this->postJson('/api/webhooks/tamara?tamaraToken='.TamaraFixtures::jwt(), $payload)->assertNotFound();

    expect(PaymentWebhookEvent::query()->firstOrFail()->processing_status)->toBe('retry');
});

it('asks Tamara to retry when reconciliation fails, then succeeds on the retry', function () {
    Http::fake([
        '*/orders/order-1' => Http::sequence()
            ->push([], 500)
            ->push(TamaraFixtures::order($this->attempt, 'approved')),
        '*/orders/order-1/authorise' => Http::response(['order_id' => 'order-1', 'status' => 'authorised']),
        '*/payments/capture' => Http::response(['capture_id' => 'cap-1', 'status' => 'fully_captured']),
    ]);
    $url = '/api/webhooks/tamara?tamaraToken='.TamaraFixtures::jwt();

    $this->postJson($url, tamaraWebhookPayload($this))->assertStatus(500);
    expect(PaymentWebhookEvent::query()->firstOrFail()->processing_status)->toBe('retry')
        ->and($this->attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_CREATED);

    $this->postJson($url, tamaraWebhookPayload($this))->assertOk();

    expect($this->attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_PAID)
        ->and(PaymentWebhookEvent::query()->count())->toBe(1)
        ->and(PaymentWebhookEvent::query()->firstOrFail()->processing_status)->toBe('processed');
});

it('rejects malformed payloads', function (string $body) {
    $this->call('POST', '/api/webhooks/tamara?tamaraToken='.TamaraFixtures::jwt(), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertStatus(400);
})->with(['not json', '{}', '{"order_id":"x"}', '{"event_type":"order_approved"}', '[]']);

it('acknowledges hotel orders without acting on them while hotels are not enabled', function () {
    Http::fake();
    $payload = tamaraWebhookPayload($this);
    $payload['order_reference_id'] = 'JETZE-HOTEL-5-ABCDEF123456';

    $this->postJson('/api/webhooks/tamara?tamaraToken='.TamaraFixtures::jwt(), $payload)
        ->assertOk()
        ->assertJson(['ignored' => true]);

    Http::assertNothingSent();
    expect($this->attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_CREATED);
});
