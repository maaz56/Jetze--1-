<?php

use App\Models\CustomerSetting;
use App\Services\CurrencyConversionService;
use App\Services\TamaraService;

beforeEach(function () {
    config()->set('services.tamara.currency', 'AED');
});

function tamaraFakeConversion(): CurrencyConversionService
{
    return new class extends CurrencyConversionService
    {
        public function convertMoney(mixed $amount, string $sourceCurrency, string $targetCurrency): array
        {
            $rate = $sourceCurrency === $targetCurrency ? '1' : '3.6725';

            return [
                'amount' => number_format((float) bcmul((string) $amount, $rate, 8), 2, '.', ''),
                'currency' => $targetCurrency,
                'decimal_places' => 2,
            ];
        }

        public function rateToBase(string $currencyCode): string
        {
            return $currencyCode === 'USD' ? '3.6725' : '1';
        }
    };
}

it('adds the admin-configured tamara fee to the locked base amount', function () {
    CustomerSetting::query()->create(['tamara_percentage_charge' => 2, 'tamara_fixed_charge' => 1]);

    $money = (new TamaraService(tamaraFakeConversion()))->checkoutMoney('100.00', 'AED');

    expect($money['base_amount'])->toBe('100.00')
        ->and($money['percentage_fee'])->toBe('2.00000000')
        ->and($money['fixed_fee'])->toBe('1.00000000')
        ->and($money['fee_amount'])->toBe('3.00000000')
        ->and($money['amount'])->toBe('103.00')
        ->and($money['currency'])->toBe('AED')
        ->and($money['provider_amount'])->toBe('103.00')
        ->and($money['provider_currency'])->toBe('AED');
});

it('charges no fee when no settings row exists', function () {
    $money = (new TamaraService(tamaraFakeConversion()))->checkoutMoney('250.00', 'AED');

    expect($money['amount'])->toBe('250.00')
        ->and($money['fee_amount'])->toBe('0.00000000')
        ->and($money['provider_amount'])->toBe('250.00');
});

it('converts a non-AED booking amount into the settlement currency and stores the rate', function () {
    CustomerSetting::query()->create(['tamara_percentage_charge' => 0, 'tamara_fixed_charge' => 0]);

    $money = (new TamaraService(tamaraFakeConversion()))->checkoutMoney('28.05', 'usd');

    expect($money['amount'])->toBe('28.05')
        ->and($money['currency'])->toBe('USD')
        ->and($money['provider_amount'])->toBe('103.01')
        ->and($money['provider_currency'])->toBe('AED')
        ->and($money['exchange_rate'])->toBe('3.672500000000');
});
