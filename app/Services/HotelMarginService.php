<?php

namespace App\Services;

use App\Models\HotelMargin;
use App\Models\HotelSearchSession;
use App\Models\TboHotel;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolves the single hotel margin rule that applies to a room and calculates
 * the AED adjustment. Rules never stack: the most specific matching rule wins.
 */
class HotelMarginService
{
    private const SPECIFICITY = [
        'hotel_codes' => 8,
        'city_codes' => 4,
        'country_codes' => 2,
        'star_ratings' => 1,
    ];

    private ?Collection $rules = null;

    public function __construct(private readonly CurrencyConversionService $currencyConversionService) {}

    /** Convert a raw TBO rating such as "FourStar" or "4" to 1-5, or null when unknown. */
    public static function normalizeStarRating(mixed $rating): ?int
    {
        if ($rating === null || $rating === '') {
            return null;
        }

        $value = strtolower(trim((string) $rating));
        foreach (['five' => 5, 'four' => 4, 'three' => 3, 'two' => 2, 'one' => 1] as $word => $stars) {
            if (str_contains($value, $word)) {
                return $stars;
            }
        }

        if (preg_match('/^\d/', $value) === 1) {
            $stars = (int) $value;

            return $stars >= 1 && $stars <= 5 ? $stars : null;
        }

        return null;
    }

    /** Replace the rule set (used by tests and callers that already hold the rules). */
    public function useRules(iterable $rules): static
    {
        $this->rules = collect($rules);

        return $this;
    }

    /** Build the matching context for one hotel in a search session. */
    public function contextFor(string $hotelCode, ?TboHotel $hotel, ?HotelSearchSession $session): array
    {
        $cityCode = $hotel?->city_code;
        $countryCode = $hotel?->country_code;

        // Without a static hotel row, a city/country search still tells us where the hotel is.
        if ($session && ! $hotel) {
            if ($session->destination_type === 'city') {
                $cityCode = $session->destination_code;
            } elseif ($session->destination_type === 'country') {
                $countryCode = $session->destination_code;
            }
        }

        return [
            'provider' => 'tbo',
            'hotel_code' => $hotelCode,
            'city_code' => $cityCode,
            'country_code' => $countryCode,
            'star_rating' => self::normalizeStarRating($hotel?->hotel_rating),
            'check_in' => $session?->check_in?->toDateString(),
        ];
    }

    /** @return array{rooms:int,nights:int,pax:int} rooms, nights and total guests for a search session. */
    public function stayShape(?HotelSearchSession $session): array
    {
        if (! $session) {
            return ['rooms' => 1, 'nights' => 1, 'pax' => 1];
        }

        $paxRooms = $session->pax_rooms ?? [];
        $rooms = max(1, count($paxRooms));
        $pax = max(1, (int) collect($paxRooms)->sum(
            fn ($room) => (int) ($room['Adults'] ?? 0) + (int) ($room['Children'] ?? 0),
        ));
        $nights = $session->check_in && $session->check_out
            ? max(1, $session->check_in->diffInDays($session->check_out))
            : 1;

        return ['rooms' => $rooms, 'nights' => $nights, 'pax' => $pax];
    }

    /**
     * Context keys: hotel_code, city_code, country_code, star_rating, check_in, provider.
     */
    public function resolveRule(array $context): ?HotelMargin
    {
        $best = null;
        $bestRank = null;

        foreach ($this->activeRules() as $rule) {
            if (! $this->matches($rule, $context)) {
                continue;
            }

            $rank = [$this->specificity($rule), (int) $rule->priority, (int) $rule->id];
            if ($bestRank === null || $rank > $bestRank) {
                $best = $rule;
                $bestRank = $rank;
            }
        }

        return $best;
    }

    /**
     * Apply the rule to an AED cost. Returns the before/signed/after amounts and a
     * snapshot entry for adjustments_snapshot (null when no rule applies).
     */
    /** @param array{rooms?:int,nights?:int,pax?:int} $stay */
    public function apply(string $costAed, ?HotelMargin $rule, array $stay, array $context = []): array
    {
        if (! $rule) {
            return [
                'amount_before' => $costAed,
                'signed_amount' => '0.00',
                'amount_after' => $costAed,
                'snapshot' => null,
            ];
        }

        $value = (string) $rule->margin_value;
        $multiplier = 1;

        if ($rule->margin_type === HotelMargin::TYPE_PERCENTAGE) {
            $amount = bcdiv(bcmul($costAed, $value, 12), '100', 12);
        } else {
            $rooms = max((int) ($stay['rooms'] ?? 1), 1);
            $nights = max((int) ($stay['nights'] ?? 1), 1);
            $pax = max((int) ($stay['pax'] ?? 1), 1);
            $multiplier = match ($rule->amount_basis) {
                HotelMargin::BASIS_PER_ROOM => $rooms,
                HotelMargin::BASIS_PER_ROOM_NIGHT => $rooms * $nights,
                HotelMargin::BASIS_PER_PAX => $pax,
                HotelMargin::BASIS_PER_PAX_NIGHT => $pax * $nights,
                default => 1,
            };
            $amount = bcmul($value, (string) $multiplier, 8);
        }

        // Lock the margin at AED precision so displayed and charged amounts agree.
        $signed = $this->currencyConversionService->makeMoney($amount, 'AED')['amount'];
        $after = bcadd($costAed, $signed, 8);

        return [
            'amount_before' => $costAed,
            'signed_amount' => $signed,
            'amount_after' => $after,
            'snapshot' => [
                'type' => 'hotel_margin',
                'rule_id' => $rule->id,
                'rule_title' => $rule->title,
                'calculation_type' => $rule->margin_type,
                'configured_value' => (string) $rule->margin_value,
                'amount_basis' => $rule->margin_type === HotelMargin::TYPE_AMOUNT ? $rule->amount_basis : null,
                'multiplier' => $multiplier,
                'matched_scope' => $this->matchedScope($rule, $context),
                'amount_before_aed' => $costAed,
                'signed_amount_aed' => $signed,
                'amount_after_aed' => $after,
            ],
        ];
    }

    /**
     * Convenience for price display: provider fare -> AED cost -> margin -> display currency.
     *
     * @return array{display: array, cost_aed: string, selling_aed: string}
     */
    public function priceInCurrency(
        mixed $providerAmount,
        string $providerCurrency,
        string $targetCurrency,
        array $context,
        array $stay,
    ): array {
        $costAed = $this->currencyConversionService->toBaseMoney($providerAmount, $providerCurrency)['amount'];
        $result = $this->apply($costAed, $this->resolveRule($context), $stay, $context);

        return [
            'display' => $this->currencyConversionService->convertMoney($result['amount_after'], 'AED', $targetCurrency),
            'cost_aed' => $costAed,
            'selling_aed' => $result['amount_after'],
        ];
    }

    private function matches(HotelMargin $rule, array $context): bool
    {
        if ($rule->provider && $rule->provider !== ($context['provider'] ?? 'tbo')) {
            return false;
        }

        $checks = [
            'hotel_codes' => (string) ($context['hotel_code'] ?? ''),
            'city_codes' => (string) ($context['city_code'] ?? ''),
            'country_codes' => strtoupper((string) ($context['country_code'] ?? '')),
            'star_ratings' => $context['star_rating'] ?? null,
        ];

        foreach ($checks as $field => $actual) {
            $allowed = $this->scopeValues($rule, $field);
            if ($allowed === []) {
                continue;
            }
            if ($actual === null || $actual === '' || ! in_array($actual, $allowed, true)) {
                return false;
            }
        }

        $today = Carbon::today();
        if (($rule->booking_start_date && $today->lt($rule->booking_start_date))
            || ($rule->booking_end_date && $today->gt($rule->booking_end_date))) {
            return false;
        }

        if ($rule->stay_start_date || $rule->stay_end_date) {
            $checkIn = ! empty($context['check_in']) ? Carbon::parse($context['check_in'])->startOfDay() : null;
            if (! $checkIn
                || ($rule->stay_start_date && $checkIn->lt($rule->stay_start_date))
                || ($rule->stay_end_date && $checkIn->gt($rule->stay_end_date))) {
                return false;
            }
        }

        return true;
    }

    /** Normalized scope values; star ratings are ints, hotel/city codes strings, countries upper-case. */
    private function scopeValues(HotelMargin $rule, string $field): array
    {
        $raw = is_array($rule->{$field}) ? $rule->{$field} : [];

        return array_values(array_filter(array_map(fn ($value) => match ($field) {
            'star_ratings' => (int) $value,
            'country_codes' => strtoupper(trim((string) $value)),
            default => trim((string) $value),
        }, $raw), fn ($value) => $value !== '' && $value !== 0));
    }

    private function specificity(HotelMargin $rule): int
    {
        $points = 0;
        foreach (self::SPECIFICITY as $field => $weight) {
            if ($this->scopeValues($rule, $field) !== []) {
                $points += $weight;
            }
        }

        return $points;
    }

    private function matchedScope(HotelMargin $rule, array $context): array
    {
        $scope = [];
        $map = ['hotel_codes' => 'hotel_code', 'city_codes' => 'city_code', 'country_codes' => 'country_code', 'star_ratings' => 'star_rating'];
        foreach ($map as $field => $key) {
            if ($this->scopeValues($rule, $field) !== []) {
                $scope[$key] = $context[$key] ?? null;
            }
        }

        return $scope;
    }

    private function activeRules(): Collection
    {
        return $this->rules ??= HotelMargin::query()->where('is_active', true)->get();
    }
}
