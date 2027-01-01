<?php

use App\Exceptions\TamaraCheckoutException;
use App\Models\PaymentAttempt;
use App\Services\TamaraService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config()->set('services.tamara.api_token', 'test-api-token');
    config()->set('services.tamara.notification_token', 'test-notification-token');
    config()->set('services.tamara.base_url', 'https://api-sandbox.tamara.co');
    config()->set('services.tamara.currency', 'AED');
    config()->set('services.tamara.allowed_phone_codes', ['971', '966', '973', '965', '968']);
    config()->set('services.tamara.redirects.success', 'https://jetze.test/payment/tamara/success');
    config()->set('services.tamara.redirects.failure', 'https://jetze.test/payment/tamara/failure');
    config()->set('services.tamara.redirects.cancelled', 'https://jetze.test/payment/tamara/cancelled');
});

function tamaraAttempt(array $overrides = []): PaymentAttempt
{
    return new PaymentAttempt($overrides + [
        'uuid' => '11111111-1111-1111-1111-111111111111',
        'reference_id' => 'JETZE-FLIGHT-7-ABCDEF123456',
        'provider_amount' => '103.00',
        'provider_currency' => 'AED',
    ]);
}

function tamaraConsumer(): array
{
    return [
        'first_name' => 'Mona',
        'last_name' => 'Lisa',
        'phone_number' => '+971501234567',
        'email' => 'mona@example.com',
    ];
}

function tamaraItems(): array
{
    return [[
        'reference_id' => 'flight-booking-7',
        'type' => 'Digital',
        'name' => 'Flight booking #7',
        'sku' => 'flight-booking-7',
        'quantity' => 1,
        'total_amount' => ['amount' => 103.0, 'currency' => 'AED'],
    ]];
}

it('normalises phones to allowed calling codes and maps them to a country', function () {
    $service = app(TamaraService::class);

    expect($service->normalizePhone('00971501234567'))->toBe('+971501234567')
        ->and($service->normalizePhone('+966 51 234 5678'))->toBe('+966512345678')
        ->and($service->normalizePhone('0501234567'))->toBeNull()
        ->and($service->normalizePhone('+92300123456'))->toBeNull()
        ->and($service->isEligiblePhone('+971501234567'))->toBeTrue()
        ->and($service->isEligiblePhone(null))->toBeFalse()
        ->and($service->countryCodeForPhone('+966512345678'))->toBe('SA')
        ->and($service->countryCodeForPhone('+971501234567'))->toBe('AE')
        ->and($service->countryCodeForPhone('+96550123456'))->toBe('KW');
});

it('only accepts two-decimal settlement currencies', function () {
    config()->set('services.tamara.currency', 'KWD');

    expect(fn () => app(TamaraService::class)->providerCurrency())
        ->toThrow(TamaraCheckoutException::class);

    config()->set('services.tamara.currency', 'sar');
    expect(app(TamaraService::class)->providerCurrency())->toBe('SAR');
});

it('creates a checkout session with the locked amount and return urls', function () {
    Http::fake(['*/checkout' => Http::response([
        'order_id' => 'order-1',
        'checkout_id' => 'checkout-1',
        'status' => 'new',
        'checkout_url' => 'https://checkout-sandbox.tamara.co/checkout/abc',
    ])]);

    $session = app(TamaraService::class)->createCheckout(
        tamaraAttempt(),
        tamaraConsumer(),
        tamaraItems(),
        'Flight booking #7',
        'https://jetze.ae',
        [],
        ['is_premium_customer' => false],
        'en_US',
    );

    expect($session)->toBe([
        'order_id' => 'order-1',
        'checkout_id' => 'checkout-1',
        'checkout_url' => 'https://checkout-sandbox.tamara.co/checkout/abc',
    ]);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return $request->url() === 'https://api-sandbox.tamara.co/checkout'
            && $request->hasHeader('Authorization', 'Bearer test-api-token')
            && $body['order_reference_id'] === 'JETZE-FLIGHT-7-ABCDEF123456'
            && $body['total_amount'] == ['amount' => 103.0, 'currency' => 'AED']
            && $body['shipping_amount']['amount'] == 0
            && $body['tax_amount']['amount'] == 0
            && $body['country_code'] === 'AE'
            && $body['locale'] === 'en_US'
            && $body['platform'] === 'Jetze'
            && $body['is_mobile'] === false
            && $body['consumer']['phone_number'] === '+971501234567'
            && $body['risk_assessment'] === ['is_premium_customer' => false]
            && $body['items'][0]['type'] === 'Digital'
            && ! array_key_exists('shipping_address', $body)
            && $body['merchant_url']['success'] === 'https://jetze.ae/payment/tamara/success?payment_attempt=11111111-1111-1111-1111-111111111111'
            && $body['merchant_url']['failure'] === 'https://jetze.ae/payment/tamara/failure?payment_attempt=11111111-1111-1111-1111-111111111111'
            && $body['merchant_url']['cancel'] === 'https://jetze.ae/payment/tamara/cancelled?payment_attempt=11111111-1111-1111-1111-111111111111';
    });
});

it('falls back to configured return urls when no origin is given', function () {
    Http::fake(['*/checkout' => Http::response([
        'order_id' => 'o', 'checkout_id' => 'c', 'status' => 'new',
        'checkout_url' => 'https://checkout-sandbox.tamara.co/x',
    ])]);

    app(TamaraService::class)->createCheckout(
        tamaraAttempt(), tamaraConsumer(), tamaraItems(), 'd', null, [], [], 'en_US',
    );

    Http::assertSent(fn (Request $request) => $request->data()['merchant_url']['success']
        === 'https://jetze.test/payment/tamara/success?payment_attempt=11111111-1111-1111-1111-111111111111');
});

it('does not retry a failed checkout request and hides the token from the exception', function () {
    Http::fake(['*/checkout' => Http::response(['message' => 'boom'], 500)]);

    try {
        app(TamaraService::class)->createCheckout(
            tamaraAttempt(), tamaraConsumer(), tamaraItems(), 'd', null, [], [], 'en_US',
        );
        $this->fail('Expected a TamaraCheckoutException.');
    } catch (TamaraCheckoutException $exception) {
        expect($exception->getMessage())->toContain('500')
            ->and($exception->getMessage())->not->toContain('test-api-token');
    }

    Http::assertSentCount(1);
});

it('rejects a checkout response without a usable checkout url', function () {
    Http::fake(['*/checkout' => Http::response([
        'order_id' => 'o', 'checkout_id' => 'c', 'status' => 'new', 'checkout_url' => 'not a url',
    ])]);

    expect(fn () => app(TamaraService::class)->createCheckout(
        tamaraAttempt(), tamaraConsumer(), tamaraItems(), 'd', null, [], [], 'en_US',
    ))->toThrow(TamaraCheckoutException::class);
});

it('refuses to create a checkout when the locked attempt currency differs from the settlement currency', function () {
    Http::fake();

    expect(fn () => app(TamaraService::class)->createCheckout(
        tamaraAttempt(['provider_currency' => 'SAR']),
        tamaraConsumer(), tamaraItems(), 'd', null, [], [], 'en_US',
    ))->toThrow(TamaraCheckoutException::class);

    Http::assertNothingSent();
});

it('refuses to call Tamara when the api token is not configured', function () {
    config()->set('services.tamara.api_token', '');
    Http::fake();

    expect(fn () => app(TamaraService::class)->getOrder('order-1'))
        ->toThrow(TamaraCheckoutException::class);

    Http::assertNothingSent();
});

it('reads an order', function () {
    Http::fake(['*/orders/order-1' => Http::response(['order_id' => 'order-1', 'status' => 'approved'])]);

    $order = app(TamaraService::class)->getOrder('order-1');

    expect($order['status'])->toBe('approved');
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === 'https://api-sandbox.tamara.co/orders/order-1');
});

it('authorises an order', function () {
    Http::fake(['*/orders/order-1/authorise' => Http::response(['order_id' => 'order-1', 'status' => 'authorised'])]);

    $result = app(TamaraService::class)->authoriseOrder('order-1');

    expect($result['status'])->toBe('authorised');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://api-sandbox.tamara.co/orders/order-1/authorise');
});

it('captures the full amount with shipping info and an idempotency key', function () {
    Http::fake(['*/payments/capture' => Http::response(['capture_id' => 'cap-1', 'status' => 'fully_captured'])]);

    $result = app(TamaraService::class)->captureOrder(
        'order-1', '103.00', 'AED', TamaraService::SHIPPING_COMPANY_FLIGHT, 'JETZE-FLIGHT-7-ABC-CAPTURE',
    );

    expect($result['capture_id'])->toBe('cap-1');
    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return $request->url() === 'https://api-sandbox.tamara.co/payments/capture'
            && $request->hasHeader('X-Idempotency-Key', 'JETZE-FLIGHT-7-ABC-CAPTURE')
            && $body['order_id'] === 'order-1'
            && $body['total_amount'] == ['amount' => 103.0, 'currency' => 'AED']
            && $body['shipping_info']['shipping_company'] === 'Jetze e-ticket'
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $body['shipping_info']['shipped_at']) === 1
            && ! array_key_exists('items', $body);
    });
});

it('cancels an order', function () {
    Http::fake(['*/orders/order-1/cancel' => Http::response(['cancel_id' => 'can-1', 'status' => 'canceled'])]);

    $result = app(TamaraService::class)->cancelOrder('order-1', '103.00', 'AED', 'JETZE-FLIGHT-7-ABC-CANCEL');

    expect($result['status'])->toBe('canceled');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api-sandbox.tamara.co/orders/order-1/cancel'
        && $request->hasHeader('X-Idempotency-Key', 'JETZE-FLIGHT-7-ABC-CANCEL')
        && $request->data()['total_amount'] == ['amount' => 103.0, 'currency' => 'AED']);
});

it('refunds a captured order', function () {
    Http::fake(['*/payments/simplified-refund/order-1' => Http::response(['refund_id' => 'ref-1', 'status' => 'fully_refunded'])]);

    $result = app(TamaraService::class)->refundOrder('order-1', '50.00', 'AED', 'Customer request', 'REF-KEY');

    expect($result['refund_id'])->toBe('ref-1');
    Http::assertSent(fn (Request $request) => $request->hasHeader('X-Idempotency-Key', 'REF-KEY')
        && $request->data()['total_amount'] == ['amount' => 50.0, 'currency' => 'AED']
        && $request->data()['comment'] === 'Customer request');
});

it('registers, updates, reads and deletes webhooks', function () {
    Http::fake([
        '*/webhooks/hook-1' => Http::response(['webhook_id' => 'hook-1']),
        '*/webhooks' => Http::response(['webhook_id' => 'hook-1', 'url' => 'https://jetze.test/api/webhooks/tamara']),
    ]);
    $service = app(TamaraService::class);

    $registered = $service->registerWebhook('https://jetze.test/api/webhooks/tamara', ['order_approved']);
    $service->updateWebhook('hook-1', 'https://jetze.test/api/webhooks/tamara', ['order_approved']);
    $service->retrieveWebhook('hook-1');
    $service->deleteWebhook('hook-1');

    expect($registered['webhook_id'])->toBe('hook-1');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://api-sandbox.tamara.co/webhooks'
        && $request->data() === [
            'type' => 'order',
            'url' => 'https://jetze.test/api/webhooks/tamara',
            'events' => ['order_approved'],
        ]);
    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request->url() === 'https://api-sandbox.tamara.co/webhooks/hook-1');
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === 'https://api-sandbox.tamara.co/webhooks/hook-1');
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
        && $request->url() === 'https://api-sandbox.tamara.co/webhooks/hook-1');
});

it('refuses to register a non-https webhook url', function () {
    Http::fake();

    expect(fn () => app(TamaraService::class)->registerWebhook('http://jetze.test/hook', ['order_approved']))
        ->toThrow(TamaraCheckoutException::class);

    Http::assertNothingSent();
});
