<?php

use App\Models\HotelPaymentAttempt;
use App\Models\PaymentAttempt;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

it('exposes the tamara provider constant on both attempt models', function () {
    expect(PaymentAttempt::PROVIDER_TAMARA)->toBe('tamara')
        ->and(HotelPaymentAttempt::PROVIDER_TAMARA)->toBe('tamara');
});

it('builds tamara config defaults from the environment', function () {
    $config = config('services.tamara');

    expect($config)->toBeArray()
        ->and($config['currency'])->toBe('AED')
        ->and($config['allowed_phone_codes'])->toBe(['971', '966', '973', '965', '968'])
        ->and($config['timeout'])->toBe(15)
        ->and($config['redirects']['success'])->toEndWith('/payment/tamara/success')
        ->and($config['redirects']['failure'])->toEndWith('/payment/tamara/failure')
        ->and($config['redirects']['cancelled'])->toEndWith('/payment/tamara/cancelled')
        ->and($config['webhook_url'])->toEndWith('/api/webhooks/tamara');
});

it('creates the tamara charge columns on customer settings', function () {
    $this->artisan('migrate:fresh')->assertExitCode(0);

    expect(Schema::hasColumns('customer_settings', [
        'tamara_percentage_charge',
        'tamara_fixed_charge',
    ]))->toBeTrue();
});
