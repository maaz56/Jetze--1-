<?php

use App\Models\PaymentAttempt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TamaraFixtures;

const TAMARA_CHECKOUT_URL = 'http://localhost/api/payments/tamara/checkout';

beforeEach(function () {
    config()->set('app.url', 'http://localhost');
    config()->set('services.tamara.api_token', 'test-api-token');
    config()->set('services.tamara.base_url', 'https://api-sandbox.tamara.co');
    config()->set('services.tamara.currency', 'AED');
    config()->set('services.tamara.redirects.success', 'https://jetze.test/payment/tamara/success');
    config()->set('services.tamara.redirects.failure', 'https://jetze.test/payment/tamara/failure');
    config()->set('services.tamara.redirects.cancelled', 'https://jetze.test/payment/tamara/cancelled');
    Queue::fake();

    $this->user = TamaraFixtures::user();
    $this->booking = TamaraFixtures::booking($this->user);
    TamaraFixtures::passenger($this->booking);
});

function tamaraCheckoutFake(): void
{
    Http::fake(['*/checkout' => Http::response([
        'order_id' => 'order-1',
        'checkout_id' => 'checkout-1',
        'status' => 'new',
        'checkout_url' => 'https://checkout-sandbox.tamara.co/checkout/abc',
    ])]);
}

it('creates a tamara checkout from the locked server-side price', function () {
    tamaraCheckoutFake();

    $response = $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id, 'amount' => 1, 'currency' => 'USD']);

    $response->assertCreated()
        ->assertJsonPath('checkout_url', 'https://checkout-sandbox.tamara.co/checkout/abc')
        ->assertJsonPath('status', PaymentAttempt::STATUS_CREATED)
        ->assertJsonPath('provider_currency', 'AED');

    $attempt = PaymentAttempt::query()->where('provider', 'tamara')->firstOrFail();
    expect($attempt->booking_id)->toBe($this->booking->id)
        ->and($attempt->price_snapshot_id)->toBe($this->booking->price_snapshot_id)
        ->and($attempt->reference_id)->toStartWith('JETZE-FLIGHT-'.$this->booking->id.'-')
        ->and($attempt->status)->toBe(PaymentAttempt::STATUS_CREATED)
        ->and($attempt->provider_checkout_id)->toBe('checkout-1')
        ->and($attempt->provider_charge_id)->toBe('order-1')
        ->and($attempt->checkout_url)->toBe('https://checkout-sandbox.tamara.co/checkout/abc')
        ->and((float) $attempt->amount)->toBe(100.0)
        ->and((float) $attempt->provider_amount)->toBe(100.0)
        ->and($attempt->currency)->toBe('AED');

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($attempt) {
        $body = $request->data();

        return $body['order_reference_id'] === $attempt->reference_id
            && $body['total_amount'] == ['amount' => 100.0, 'currency' => 'AED']
            && $body['country_code'] === 'AE'
            && $body['consumer']['first_name'] === 'Mona'
            && $body['consumer']['last_name'] === 'Lisa'
            && $body['consumer']['email'] === 'mona@example.com'
            && $body['consumer']['phone_number'] === '+971501234567'
            && $body['items'][0]['type'] === 'Digital'
            && $body['items'][0]['sku'] === 'flight-booking-'.$this->booking->id
            && $body['items'][0]['total_amount'] == ['amount' => 100.0, 'currency' => 'AED']
            && $body['risk_assessment']['flights_itinerary']['origin'] === 'DEL'
            && $body['risk_assessment']['risk_score'] === 0
            && $body['merchant_url']['success'] === 'https://jetze.test/payment/tamara/success?payment_attempt='.$attempt->uuid;
    });
});

it('reuses a live checkout instead of creating a second order', function () {
    tamaraCheckoutFake();
    $first = $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])->assertCreated();

    $second = $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])->assertOk();

    expect($second->json('payment_attempt'))->toBe($first->json('payment_attempt'));
    Http::assertSentCount(1);
    expect(PaymentAttempt::query()->count())->toBe(1);
});

it('rejects a phone number Tamara does not serve without calling Tamara', function () {
    Http::fake();
    $this->booking->update(['main_phone' => '+923001234567']);

    $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('booking_id');

    Http::assertNothingSent();
    expect(PaymentAttempt::query()->count())->toBe(0);
});

it('rejects an expired payment window, a paid booking and non-B2C or other providers', function (string $case) {
    Http::fake();
    match ($case) {
        'expired' => $this->booking->update(['payment_expires_at' => now()->subMinute()]),
        'paid' => TamaraFixtures::attempt($this->booking, ['status' => PaymentAttempt::STATUS_PAID]),
        'agent booking' => $this->booking->update(['booking_mode' => 'B2B']),
        'unsupported provider' => $this->booking->update(['flight_provider' => 'sabre']),
        'ticketed' => $this->booking->update(['status' => 'ticketed']),
    };

    $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])
        ->assertStatus(422);

    Http::assertNothingSent();
})->with(['expired', 'paid', 'agent booking', 'unsupported provider', 'ticketed']);

it('does not let an agent pay for another agents booking', function () {
    Http::fake();

    $this->actingAs(TamaraFixtures::user(), 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])
        ->assertForbidden();

    Http::assertNothingSent();
});

it('requires authentication and a booking id', function () {
    $this->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])->assertUnauthorized();
    $this->actingAs($this->user, 'sanctum')->postJson(TAMARA_CHECKOUT_URL, [])->assertStatus(422);
});

it('fails cleanly with a 502 when Tamara is down', function () {
    Http::fake(['*/checkout' => Http::response(['message' => 'boom'], 500)]);

    $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])
        ->assertStatus(502)
        ->assertJsonMissingPath('checkout_url');

    expect(PaymentAttempt::query()->firstOrFail()->status)->toBe(PaymentAttempt::STATUS_CREATION_FAILED);
});

it('tells the customer Tamara is unavailable when Tamara rejects the order', function () {
    Http::fake(['*/checkout' => Http::response(['message' => 'order not eligible'], 400)]);

    $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Tamara is not available for this purchase. Please use another payment method.')
        ->assertJsonMissingPath('checkout_url');

    expect(PaymentAttempt::query()->firstOrFail()->status)->toBe(PaymentAttempt::STATUS_CREATION_FAILED);
});

it('marks the attempt failed when the booking lacks data Tamara requires', function () {
    Http::fake();
    $this->booking->update(['flight_data' => json_encode(['leg' => ['flights' => []]])]);

    $this->actingAs($this->user, 'sanctum')
        ->postJson(TAMARA_CHECKOUT_URL, ['booking_id' => $this->booking->id])
        ->assertStatus(422);

    Http::assertNothingSent();
    expect(PaymentAttempt::query()->firstOrFail()->status)->toBe(PaymentAttempt::STATUS_CREATION_FAILED);
});

it('reports the payment status and reconciles an unsettled order from the Tamara API', function () {
    $attempt = TamaraFixtures::attempt($this->booking);
    Http::fake(['*/orders/order-1' => Http::response(TamaraFixtures::order($attempt, 'declined'))]);

    $this->actingAs($this->user, 'sanctum')
        ->getJson('http://localhost/api/payments/tamara/'.$attempt->uuid.'/status')
        ->assertOk()
        ->assertJsonPath('payment_attempt', $attempt->uuid)
        ->assertJsonPath('booking_id', $this->booking->id)
        ->assertJsonPath('status', PaymentAttempt::STATUS_FAILED);
});

it('keeps the status endpoint usable when Tamara cannot be reached', function () {
    $attempt = TamaraFixtures::attempt($this->booking);
    Http::fake(['*/orders/order-1' => Http::response([], 500)]);

    $this->actingAs($this->user, 'sanctum')
        ->getJson('http://localhost/api/payments/tamara/'.$attempt->uuid.'/status')
        ->assertOk()
        ->assertJsonPath('status', PaymentAttempt::STATUS_CREATED);
});

it('hides other agents payment attempts and other providers from the status endpoint', function () {
    Http::fake();
    $attempt = TamaraFixtures::attempt($this->booking);
    $tabby = TamaraFixtures::attempt($this->booking, ['provider' => PaymentAttempt::PROVIDER_TABBY]);

    $this->actingAs(TamaraFixtures::user(), 'sanctum')
        ->getJson('http://localhost/api/payments/tamara/'.$attempt->uuid.'/status')
        ->assertNotFound();
    $this->actingAs($this->user, 'sanctum')
        ->getJson('http://localhost/api/payments/tamara/'.$tabby->uuid.'/status')
        ->assertNotFound();
});
