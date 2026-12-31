<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\FlightBookings;
use App\Models\PriceQuote;
use App\Models\PriceQuoteAdjustment;
use App\Support\MatchesFlightTargeting;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coupons on a flight quote. The discount is one extra adjustment row on the
 * quote, so the booking snapshot, payment and refunds pick it up unchanged.
 * It is taken from the fare only and may take the price below provider cost.
 */
class CouponService
{
    use MatchesFlightTargeting;

    public const ADJUSTMENT_TYPE = 'coupon';

    private const FORMULA_VERSION = 'coupon-v1';

    /** Payment gateways cannot charge zero. */
    private const MINIMUM_PAYABLE_AED = '1';

    public function __construct(
        private readonly CurrencyConversionService $currencyConversionService,
    ) {
    }

    // Quote

    /**
     * Stops a coupon being changed while the same quote is being booked: a code
     * added mid-booking would discount the price without counting as a use.
     */
    public function withQuoteLock(string $quoteUuid, Closure $callback): mixed
    {
        $lock = Cache::lock("quote-coupon:{$quoteUuid}", 300);
        if (!$lock->get()) {
            $this->reject('This quote is being processed. Please wait a moment.');
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /** Put a code on a quote, replacing any code already there. */
    public function apply(PriceQuote $quote, string $code): PriceQuote
    {
        return $this->withQuoteLock($quote->uuid, fn () => DB::transaction(function () use ($quote, $code): PriceQuote {
            $quote = PriceQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $this->assertNotBooked($quote);

            $coupon = Coupon::query()->where('code', strtoupper(trim($code)))->first();
            if (!$coupon) {
                $this->reject('This coupon code is not valid.');
            }

            // A rejected new code rolls this removal back as well.
            $this->removeDiscount($quote);
            $this->assertUsable($coupon, (int) $quote->user_id);
            $this->assertFlightEligible($coupon, $quote);

            $fareAed = $this->fareAed($quote);
            if ($coupon->min_fare_aed !== null && bccomp($fareAed, (string) $coupon->min_fare_aed, 2) < 0) {
                $this->reject("This coupon needs a minimum fare of AED {$coupon->min_fare_aed}.");
            }

            $this->writeDiscount($quote, $coupon, $fareAed);

            return $quote->refresh();
        }));
    }

    public function remove(PriceQuote $quote): PriceQuote
    {
        return $this->withQuoteLock($quote->uuid, fn () => DB::transaction(function () use ($quote): PriceQuote {
            $quote = PriceQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $this->assertNotBooked($quote);
            $this->removeDiscount($quote);

            return $quote->refresh();
        }));
    }

    /** The coupon currently on a quote, if any. */
    public function appliedCoupon(PriceQuote $quote): ?Coupon
    {
        $adjustment = $this->couponAdjustment($quote);

        return $adjustment ? Coupon::query()->find($adjustment->rule_id) : null;
    }

    /**
     * Calculate the discount on the given fare (AED, before the coupon) and
     * store it on the quote. Ancillaries are added back on top, undiscounted.
     */
    public function writeDiscount(PriceQuote $quote, Coupon $coupon, string $fareAed): void
    {
        $discount = $this->discountFor($coupon, $fareAed);
        if (bccomp($discount, '0', 2) <= 0) {
            $this->reject('This coupon cannot be applied to this fare.');
        }

        $fareAfter = bcsub($fareAed, $discount, 8);
        $order = (int) $quote->adjustments()->max('application_order') + 1;

        PriceQuoteAdjustment::create([
            'price_quote_id' => $quote->id,
            'type' => self::ADJUSTMENT_TYPE,
            'application_order' => $order,
            'rule_id' => $coupon->id,
            'title' => $coupon->code,
            'direction' => 'discount',
            'calculation_type' => $coupon->discount_type,
            'application_scope' => 'per_quote',
            'configured_value' => (string) $coupon->discount_value,
            'passenger_count' => 1,
            'segment_count' => 1,
            'aed_amount' => '-' . $discount,
            'amount_before_aed' => $fareAed,
            'amount_after_aed' => $fareAfter,
            'formula_version' => self::FORMULA_VERSION,
            'rule_snapshot' => $coupon->only([
                'id', 'code', 'title', 'discount_type', 'discount_value', 'max_discount_aed',
                'min_fare_aed', 'batch_id',
            ]),
        ]);

        $this->updateTotals($quote, $fareAfter, $discount);
    }

    /** The coupon line shown with a quote. */
    public function summary(PriceQuote $quote): ?array
    {
        $adjustment = $this->couponAdjustment($quote);
        if (!$adjustment) {
            return null;
        }

        $discount = ltrim((string) $adjustment->aed_amount, '-');

        return [
            'code' => data_get($adjustment->rule_snapshot, 'code'),
            'title' => data_get($adjustment->rule_snapshot, 'title'),
            'base_money' => $this->currencyConversionService->makeMoney($discount, 'AED'),
            'display_money' => $this->discountDisplayMoney($quote, $this->fareAed($quote), $discount),
        ];
    }

    // Booking

    /**
     * Hold one use before the provider is asked to book. The coupon row is
     * locked so two shoppers cannot both take the last use.
     */
    public function reserveForBooking(?PriceQuote $quote): ?CouponRedemption
    {
        $adjustment = $quote ? $this->couponAdjustment($quote) : null;
        if (!$adjustment) {
            return null;
        }

        return DB::transaction(function () use ($quote, $adjustment): CouponRedemption {
            $coupon = Coupon::query()->lockForUpdate()->find($adjustment->rule_id);
            if (!$coupon) {
                $this->reject('This coupon is no longer available. Remove it to continue.');
            }
            $this->assertUsable($coupon, (int) $quote->user_id);

            return CouponRedemption::create([
                'coupon_id' => $coupon->id,
                'user_id' => $quote->user_id,
                'price_quote_id' => $quote->id,
                'aed_amount' => ltrim((string) $adjustment->aed_amount, '-'),
                'status' => CouponRedemption::STATUS_RESERVED,
            ]);
        });
    }

    public function attachToBooking(?CouponRedemption $redemption, FlightBookings $booking): void
    {
        $redemption?->update(['booking_id' => $booking->id]);
    }

    /** Give the use back when no booking was created. */
    public function releaseIfUnbooked(?CouponRedemption $redemption): void
    {
        if ($redemption && $redemption->booking_id === null) {
            $redemption->update(['status' => CouponRedemption::STATUS_RELEASED]);
        }
    }

    // Checks

    private function assertUsable(Coupon $coupon, int $userId): void
    {
        $today = now()->toDateString();

        if (!$coupon->is_active) {
            $this->reject('This coupon code is not valid.');
        }
        if ($coupon->starts_at && $coupon->starts_at->toDateString() > $today) {
            $this->reject('This coupon is not active yet.');
        }
        if ($coupon->expires_at && $coupon->expires_at->toDateString() < $today) {
            $this->reject('This coupon has expired.');
        }
        if ($coupon->usage_limit !== null && $coupon->activeRedemptions()->count() >= $coupon->usage_limit) {
            $this->reject('This coupon has reached its usage limit.');
        }

        $usedByUser = $coupon->activeRedemptions()->where('user_id', $userId)->count();

        if ($coupon->per_user_limit !== null && $usedByUser >= $coupon->per_user_limit) {
            $this->reject('You have already used this coupon.');
        }
        if ($coupon->first_booking_only && ($usedByUser > 0 || $this->hasCompletedBooking($userId))) {
            $this->reject('This coupon is only for your first booking.');
        }
    }

    private function hasCompletedBooking(int $userId): bool
    {
        return FlightBookings::query()
            ->whereIn('status', FlightBookings::WALLET_DEBIT_STATUSES)
            ->where(fn ($query) => $query
                ->where('agent_id', $userId)
                // agent_id comes from the browser; the quote owner does not.
                ->orWhereIn('price_quote_id', PriceQuote::query()->where('user_id', $userId)->select('id')))
            ->exists();
    }

    /** Route, airline, reservation type and travel dates are read from the outbound leg. */
    private function assertFlightEligible(Coupon $coupon, PriceQuote $quote): void
    {
        $selected = array_flip($quote->selected_fare_references ?? []);
        $outbound = collect(data_get($quote->flight_data, 'leg.flights', []))->first(
            fn (array $flight): bool => collect($flight['fares'] ?? [])
                ->contains(fn (array $fare): bool => isset($selected[$fare['ref_id'] ?? ''])),
        );

        if (!$outbound || !$this->targetingMatches($coupon, $this->flightTargetingContext($outbound, $this->airlineIdToIata()))) {
            $this->reject('This coupon is not valid for this route, airline or travel date.');
        }
    }

    private function assertNotBooked(PriceQuote $quote): void
    {
        $booked = FlightBookings::query()
            ->where('price_quote_id', $quote->id)
            ->whereNotIn('status', CouponRedemption::DEAD_BOOKING_STATUSES)
            ->exists();

        if ($booked) {
            $this->reject('This quote is already booked, so its coupon cannot be changed.');
        }
    }

    // Money

    private function discountFor(Coupon $coupon, string $fareAed): string
    {
        $value = (string) $coupon->discount_value;

        if ($coupon->discount_type === 'percentage') {
            $discount = bcdiv(bcmul($fareAed, $value, 12), '100', 12);
            $cap = $coupon->max_discount_aed;
            if ($cap !== null && bccomp($discount, (string) $cap, 8) > 0) {
                $discount = (string) $cap;
            }
        } else {
            $discount = $value;
        }

        $maximum = bcsub($fareAed, self::MINIMUM_PAYABLE_AED, 8);
        if (bccomp($discount, $maximum, 8) > 0) {
            $discount = $maximum;
        }

        return bccomp($discount, '0', 8) > 0
            ? $this->currencyConversionService->makeMoney($discount, 'AED')['amount']
            : '0';
    }

    private function removeDiscount(PriceQuote $quote): void
    {
        $adjustment = $this->couponAdjustment($quote);
        if (!$adjustment) {
            return;
        }

        $fareBefore = bcadd($this->fareAed($quote), ltrim((string) $adjustment->aed_amount, '-'), 8);
        $adjustment->delete();
        $this->updateTotals($quote, $fareBefore, null);
    }

    /** Write the new fare total, plus ancillaries, in AED and in the quote's display currency. */
    private function updateTotals(PriceQuote $quote, string $fareAed, ?string $discount): void
    {
        [$ancillaryAed, $ancillaryDisplay] = $this->ancillaryTotals($quote);
        $fareMoney = $this->currencyConversionService->makeMoney($fareAed, 'AED');
        $fareDisplay = $this->displayMoney($quote, $fareAed);
        $breakdown = $quote->fare_breakdown_data;

        if (isset($breakdown['price_details'])) {
            unset($breakdown['price_details']['coupon']);

            if ($discount !== null) {
                $discountDisplay = $this->discountDisplayMoney($quote, $fareAed, $discount);
                $breakdown['price_details']['coupon'] = [
                    'amount' => '-' . $discountDisplay['amount'],
                    'currency' => $discountDisplay['currency'],
                    'base_money' => ['amount' => '-' . $discount, 'currency' => 'AED'],
                ];
            }

            $breakdown['price_details']['total_price'] = array_merge(
                (array) ($breakdown['price_details']['total_price'] ?? []),
                $fareDisplay,
                ['base_money' => $fareMoney],
            );
        }

        $quote->update([
            'aed_amount' => $this->currencyConversionService->makeMoney(bcadd($fareAed, $ancillaryAed, 8), 'AED')['amount'],
            'display_amount' => $this->currencyConversionService->makeMoney(
                bcadd($fareDisplay['amount'], $ancillaryDisplay, 8),
                $quote->display_currency,
            )['amount'],
            'fare_breakdown_data' => $breakdown,
        ]);
    }

    /** The fare part of the quote total: everything except ancillaries. */
    private function fareAed(PriceQuote $quote): string
    {
        return bcsub((string) $quote->aed_amount, $this->ancillaryTotals($quote)[0], 8);
    }

    /** @return array{0: string, 1: string} Active ancillaries in AED and in display currency. */
    private function ancillaryTotals(PriceQuote $quote): array
    {
        $aed = '0';
        $display = '0';

        foreach ($quote->items()->active()->get() as $item) {
            $aed = bcadd($aed, (string) $item->aed_amount, 8);
            $display = bcadd($display, (string) $item->display_amount, 8);
        }

        return [$aed, $display];
    }

    /** Uses the rate locked on the quote, not today's. */
    private function displayMoney(PriceQuote $quote, string $aedAmount): array
    {
        return $this->currencyConversionService->makeMoney(
            bcdiv($aedAmount, (string) $quote->display_rate_to_aed, 12),
            $quote->display_currency,
        );
    }

    /** Difference of the two rounded totals, so the lines on screen always add up. */
    private function discountDisplayMoney(PriceQuote $quote, string $fareAfter, string $discount): array
    {
        $before = $this->displayMoney($quote, bcadd($fareAfter, $discount, 8));
        $after = $this->displayMoney($quote, $fareAfter);

        return $this->currencyConversionService->makeMoney(
            bcsub($before['amount'], $after['amount'], 8),
            $quote->display_currency,
        );
    }

    private function couponAdjustment(PriceQuote $quote): ?PriceQuoteAdjustment
    {
        return $quote->adjustments()->where('type', self::ADJUSTMENT_TYPE)->first();
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['code' => $message]);
    }
}
