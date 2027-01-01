<?php

use App\Exceptions\TamaraCheckoutException;
use App\Services\TamaraService;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config()->set('services.tamara.notification_token', 'test-notification-token');
});

function tamaraBase64Url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function tamaraJwt(array $claims, string $secret = 'test-notification-token', array $header = ['alg' => 'HS256', 'typ' => 'JWT']): string
{
    $signingInput = tamaraBase64Url(json_encode($header)).'.'.tamaraBase64Url(json_encode($claims));

    return $signingInput.'.'.tamaraBase64Url(hash_hmac('sha256', $signingInput, $secret, true));
}

it('returns the claims of a token signed with the notification token', function () {
    $claims = app(TamaraService::class)->verifyNotificationToken(
        tamaraJwt(['iss' => 'Tamara', 'exp' => time() + 600]),
    );

    expect($claims['iss'])->toBe('Tamara');
});

it('accepts a valid token that carries no expiry', function () {
    expect(app(TamaraService::class)->verifyNotificationToken(tamaraJwt(['iss' => 'Tamara'])))
        ->toBeArray();
});

it('rejects a token signed with a different secret', function () {
    expect(fn () => app(TamaraService::class)->verifyNotificationToken(
        tamaraJwt(['iss' => 'Tamara'], 'another-secret'),
    ))->toThrow(TamaraCheckoutException::class);
});

it('rejects an unsigned alg=none token', function () {
    $token = tamaraBase64Url(json_encode(['alg' => 'none', 'typ' => 'JWT'])).'.'
        .tamaraBase64Url(json_encode(['iss' => 'Tamara'])).'.';

    expect(fn () => app(TamaraService::class)->verifyNotificationToken($token))
        ->toThrow(TamaraCheckoutException::class);
});

it('rejects a token that declares another algorithm', function () {
    expect(fn () => app(TamaraService::class)->verifyNotificationToken(
        tamaraJwt(['iss' => 'Tamara'], 'test-notification-token', ['alg' => 'HS512', 'typ' => 'JWT']),
    ))->toThrow(TamaraCheckoutException::class);
});

it('rejects an expired token', function () {
    expect(fn () => app(TamaraService::class)->verifyNotificationToken(
        tamaraJwt(['iss' => 'Tamara', 'exp' => time() - 10]),
    ))->toThrow(TamaraCheckoutException::class);
});

it('rejects malformed tokens', function (string $token) {
    expect(fn () => app(TamaraService::class)->verifyNotificationToken($token))
        ->toThrow(TamaraCheckoutException::class);
})->with(['', 'abc', 'a.b', 'a.b.c.d', '!!!.!!!.!!!']);

it('rejects every token when the notification token is not configured', function () {
    config()->set('services.tamara.notification_token', '');

    expect(fn () => app(TamaraService::class)->verifyNotificationToken(tamaraJwt(['iss' => 'Tamara'], '')))
        ->toThrow(TamaraCheckoutException::class);
});
