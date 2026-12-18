<?php

namespace App\Services;

use App\Models\HotelPrebook;
use App\Models\HotelPriceQuote;
use App\Models\TboHotel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Lock the TBO PreBook fare and the conversion rates used to show it at checkout. */
class HotelPriceQuoteService
{
    private const QUOTE_RETENTION_DAYS = 30;

    public function __construct(
        private readonly CurrencyConversionService $currencyConversionService,
        private readonly HotelMarginService $hotelMarginService,
    ) {}

    public function create(
        HotelPrebook $prebook,
        mixed $providerAmount,
        string $providerCurrency,
        string $sellingCurrency,
        mixed $marginBaseAmount = null,
    ): HotelPriceQuote {
        $providerMoney = $this->currencyConversionService->makeMoney($providerAmount, $providerCurrency);
        $providerAedMoney = $this->currencyConversionService->toBaseMoney(
            $providerMoney['amount'],
            $providerMoney['currency'],
        );

        // TBO's Book API only accepts its own TotalFare, but the price sold to the customer is
        // built from the RecommendedSellingRate, so the margin base can differ from the cost.
        $baseAedMoney = is_numeric($marginBaseAmount) && (float) $marginBaseAmount > 0
            ? $this->currencyConversionService->toBaseMoney($marginBaseAmount, $providerMoney['currency'])
            : $providerAedMoney;

        // Margin is calculated in AED on the TBO cost; TBO itself always receives provider_amount.
        $session = $prebook->searchSession;
        $context = $this->hotelMarginService->contextFor(
            (string) $prebook->hotel_code,
            TboHotel::where('hotel_code', $prebook->hotel_code)->first(),
            $session,
        );
        $stay = $this->hotelMarginService->stayShape($session);
        $margin = $this->hotelMarginService->apply(
            $baseAedMoney['amount'],
            $this->hotelMarginService->resolveRule($context),
            $stay,
            $context,
        );
        $sellingAedMoney = $this->currencyConversionService->makeMoney($margin['amount_after'], 'AED');
        $adjustments = $margin['snapshot'] ? [$margin['snapshot']] : [];

        $expectedAed = bcadd($baseAedMoney['amount'], $margin['signed_amount'], 8);
        if (bccomp($expectedAed, $sellingAedMoney['amount'], 2) !== 0) {
            throw new \UnexpectedValueException('Hotel quote does not reconcile with its margin adjustment.');
        }

        $sellingMoney = $this->currencyConversionService->convertMoney(
            $sellingAedMoney['amount'],
            'AED',
            $sellingCurrency,
        );

        return DB::transaction(function () use ($prebook, $providerMoney, $providerAedMoney, $sellingMoney, $sellingAedMoney, $adjustments) {
            $quote = HotelPriceQuote::firstOrNew([
                'hotel_prebook_id' => $prebook->id,
            ]);

            $quote->fill([
                'uuid' => $quote->uuid ?: (string) Str::uuid(),
                'user_id' => $prebook->user_id,
                'provider' => 'tbo',
                'provider_amount' => $providerMoney['amount'],
                'provider_currency' => $providerMoney['currency'],
                'provider_rate_to_aed' => $this->currencyConversionService->rateToBase($providerMoney['currency']),
                'provider_aed_amount' => $providerAedMoney['amount'],
                'selling_amount' => $sellingMoney['amount'],
                'selling_currency' => $sellingMoney['currency'],
                'selling_rate_to_aed' => $this->currencyConversionService->rateToBase($sellingMoney['currency']),
                'aed_amount' => $sellingAedMoney['amount'],
                'adjustments_snapshot' => $adjustments,
                'expires_at' => $prebook->expires_at,
                'retain_until' => now()->addDays(self::QUOTE_RETENTION_DAYS),
            ]);

            $quote->save();

            return $quote;
        });
    }
}
