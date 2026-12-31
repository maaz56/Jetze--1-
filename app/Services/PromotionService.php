<?php

namespace App\Services;

use App\Models\Promotion;
use App\Support\MatchesFlightTargeting;
use Illuminate\Support\Collection;

class PromotionService
{
    use MatchesFlightTargeting;

    private ?Collection $activePromotions = null;

    public function __construct(
        private readonly CurrencyConversionService $currencyConversionService,
    ) {
    }

    /** Resolve the matching provider promotion rule without changing provider fare amounts. */
    public function commercialRuleForFare(array $provider, array $flight): ?array
    {
        $promotion = $this->resolveBestPromotion(
            $this->activePromotionRules(),
            $this->buildFlightContext(
                $flight,
                $this->airlineIdToIata(),
                $this->buildProviderChannels($provider),
            ),
        );

        if (!$promotion) {
            return null;
        }

        return $this->commercialRulePayload(
            $promotion,
            $this->getPassengerCount($flight),
            strtolower((string) $promotion->commission_type) === 'percentage'
                ? 'per_leg'
                : 'per_leg_per_passenger',
        );
    }

    /**
     * Resolve the promotion for one selected leg, matched on that leg's own
     * route, airline and dates. Pass that leg's fare reference.
     */
    public function commercialRuleForItinerary(
        array $provider,
        array $itinerary,
        array $fareReferences = [],
    ): ?array {
        $flights = $this->selectedFlights($itinerary, $fareReferences);
        if ($flights === []) {
            return null;
        }

        $context = $this->buildFlightContext(
            $flights[0],
            $this->airlineIdToIata(),
            $this->buildProviderChannels($provider),
        );
        $promotion = $this->resolveBestPromotion($this->activePromotionRules(), $context);

        if (!$promotion) {
            return null;
        }

        return $this->commercialRulePayload(
            $promotion,
            $this->passengerCountForSelectedFares($flights, $fareReferences),
            strtolower((string) $promotion->commission_type) === 'percentage'
                ? 'per_leg'
                : 'per_leg_per_passenger',
            $context,
        );
    }

    public function applyPromotions(array $transformedFlights, array $context = []): array
    {

        if (empty($transformedFlights)) {
            return $transformedFlights;
        }

        $promotions = $this->activePromotionRules();
        if ($promotions->isEmpty()) {
            return $transformedFlights;
        }

        $airlineIdToIata = $this->airlineIdToIata();

        foreach ($transformedFlights as &$itinerary) {
            $provider = data_get($itinerary, 'provider', []);
            if ($this->usesCommercialMoney($itinerary)) {
                continue;
            }
            $channels = $this->buildProviderChannels($provider);
            $flights = data_get($itinerary, 'leg.flights', []);

            if (!is_array($flights)) {
                continue;
            }

            foreach ($flights as &$flight) {
                $segments = is_array($flight['segments'] ?? null) ? $flight['segments'] : [];
                $passengerCount = $this->getPassengerCount($flight);
                $flightContext = $this->buildFlightContext($flight, $airlineIdToIata, $channels);

                $bestPromotion = $this->resolveBestPromotion($promotions, $flightContext);

                if (!$bestPromotion) {
                    continue;
                }

                $fares = $flight['fares'] ?? [];
                if (!is_array($fares)) {
                    continue;
                }

                foreach ($fares as &$fare) {
                    $applied = $this->applyPromotionToFare($fare, $bestPromotion, $passengerCount);

                    $fare['promotion'] = [
                        'id' => $bestPromotion->id,
                        'title' => $bestPromotion->title,
                        'price_option' => $bestPromotion->price_option ?? 'markup',
                        'commission_type' => $bestPromotion->commission_type,
                        'commission_value' => (float) $bestPromotion->commission_value,
                        'value_currency' => 'AED',
                        'applied_amount' => round($applied, 2),
                        'passenger_count' => $passengerCount,
                        'multiplier_applied' => strtolower((string) $bestPromotion->commission_type) === 'percentage'
                            ? 1
                            : $passengerCount,
                    ];
                }
                unset($fare);

                $flight['fares'] = $fares;
            }
            unset($flight);

            data_set($itinerary, 'leg.flights', $flights);
        }
        unset($itinerary);

        return $transformedFlights;
    }

    private function buildProviderChannels(array $provider): array
    {
        $identifier = strtoupper((string) data_get($provider, 'identifier', ''));
        $name = strtoupper((string) data_get($provider, 'name', ''));
        $contentSource = strtoupper((string) data_get($provider, 'contentSource', ''));
        $contentSource = $contentSource === 'NDC' ? 'NDC' : $contentSource;

        $channels = [];

        if ($identifier !== '') {
            $channels[] = $identifier;
            $identifierBase = preg_replace('/-(GDS|NDC)$/', '', $identifier);
            if (!empty($identifierBase)) {
                $channels[] = $identifierBase;
            }
        }

        if ($name !== '') {
            $channels[] = $name;
            if ($contentSource !== '') {
                $channels[] = $name . '-' . $contentSource;
            }
        }

        if ($contentSource !== '') {
            $channels[] = $contentSource;
        }

        // AT shares Travelport's promotion configuration. Add the complete
        // Travelport channel set for AT results, allowing existing generic,
        // GDS, and NDC promotions to match without creating duplicate rules.
        if (in_array('AT', [$identifier, $name, $contentSource], true)) {
            $channels = array_merge($channels, [
                'TRAVELPORT',
                'TRAVELPORT-GDS',
                'TRAVELPORT-NDC',
                'GDS',
                'NDC',
            ]);
        }

        return array_values(array_unique(array_filter($channels)));
    }

    private function getPassengerCount(array $flight): int
    {
        $fares = $flight['fares'] ?? [];
        if (empty($fares) || !is_array($fares)) {
            return 1;
        }

        $passengerCounts = $fares[0]['passenger_counts'] ?? null;
        if (is_array($passengerCounts)) {
            return max(array_sum(array_map('intval', $passengerCounts)), 1);
        }

        $passengerFares = $fares[0]['passenger_fares'] ?? [];
        $count = 0;

        foreach (is_array($passengerFares) ? $passengerFares : [] as $passengerFare) {
            $count += max((int) ($passengerFare['count'] ?? $passengerFare['total_passenger'] ?? 1), 1);
        }

        return max($count, 1);
    }

    /** Build the immutable calculation payload shared by fare and quote pricing. */
    private function commercialRulePayload(
        Promotion $promotion,
        int $passengerCount,
        string $scope,
        array $matchedContext = [],
    ): array {
        return [
            'rule_id' => $promotion->id,
            'title' => $promotion->title,
            'direction' => strtolower((string) ($promotion->price_option ?? 'markup')) === 'discount' ? 'discount' : 'markup',
            'calculation_type' => strtolower((string) $promotion->commission_type) === 'percentage' ? 'percentage' : 'amount',
            'configured_value' => (string) $promotion->commission_value,
            'passenger_count' => max($passengerCount, 1),
            'segment_count' => 1,
            'application_scope' => $scope,
            'snapshot' => array_merge($promotion->only([
                'id', 'title', 'sale_channel', 'reservation_type', 'price_option',
                'commission_type', 'commission_value', 'value_currency', 'airline_id',
                'travel_start_date', 'travel_end_date', 'ticketing_start_date',
                'ticketing_end_date', 'is_active', 'promotion_type',
                'departure_type', 'departure_airports', 'departure_countries',
                'arrival_type', 'arrival_airports', 'arrival_countries',
            ]), $matchedContext === [] ? [] : ['matched_context' => $matchedContext]),
        ];
    }

    /** Keep only flights containing the selected fares; use all flights for search-level pricing. */
    private function selectedFlights(array $itinerary, array $fareReferences): array
    {
        $flights = data_get($itinerary, 'leg.flights', []);
        if (!is_array($flights)) {
            return [];
        }

        $references = array_flip(array_values(array_filter($fareReferences, 'is_string')));
        if ($references === []) {
            return array_values($flights);
        }

        return array_values(array_filter($flights, static function (array $flight) use ($references): bool {
            foreach ($flight['fares'] ?? [] as $fare) {
                if (isset($references[$fare['ref_id'] ?? ''])) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** Read passenger count from the selected fare instead of unrelated alternatives. */
    private function passengerCountForSelectedFares(array $flights, array $fareReferences): int
    {
        $references = array_flip(array_values(array_filter($fareReferences, 'is_string')));

        foreach ($flights as $flight) {
            foreach ($flight['fares'] ?? [] as $fare) {
                if ($references !== [] && !isset($references[$fare['ref_id'] ?? ''])) {
                    continue;
                }

                return $this->getPassengerCount(array_merge($flight, ['fares' => [$fare]]));
            }
        }

        return $this->getPassengerCount($flights[0] ?? []);
    }

    /** The highest specificity score wins; equal scores go to the newest rule. */
    private function resolveBestPromotion($promotions, array $flightContext): ?Promotion
    {
        $best = null;
        $bestRank = null;

        foreach ($promotions as $promotion) {
            if (!$this->promotionMatches($promotion, $flightContext)) {
                continue;
            }

            $rank = [$this->specificityScore($promotion), (int) $promotion->id];

            if ($bestRank === null || $rank > $bestRank) {
                $best = $promotion;
                $bestRank = $rank;
            }
        }

        return $best;
    }

    private function buildFlightContext(
        array $flight,
        array $airlineIdToIata,
        array $channels,
    ): array
    {
        return ['channels' => array_map('strtoupper', $channels)]
            + $this->flightTargetingContext($flight, $airlineIdToIata);
    }

    private function promotionMatches(Promotion $promotion, array $flightContext): bool
    {
        $promotionChannel = strtoupper((string) ($promotion->sale_channel ?? ''));
        if ($promotionChannel !== '' && !in_array($promotionChannel, $flightContext['channels'] ?? [], true)) {
            return false;
        }

        return $this->targetingMatches($promotion, $flightContext)
            && $this->isDateWithinRange(
                $flightContext['ticketing_date'] ?? null,
                $promotion->ticketing_start_date ?? null,
                $promotion->ticketing_end_date ?? null,
            );
    }

    private function specificityScore(Promotion $promotion): int
    {
        $score = 0;

        // Route weights add up: airports 12 and countries 8, for each end.
        foreach (['departure', 'arrival'] as $end) {
            [$airports, $countries] = $this->routeTargets($promotion, $end);
            $score += ($airports !== [] ? 12 : 0) + ($countries !== [] ? 8 : 0);
        }

        $hasIncludedAirlines = $this->targetsSpecificAirline($promotion);
        $hasDisabledAirlines = !empty($promotion->disabled_airline_ids);
        $hasTravelWindow = !empty($promotion->travel_start_date) || !empty($promotion->travel_end_date);
        $hasTicketingWindow = !empty($promotion->ticketing_start_date) || !empty($promotion->ticketing_end_date);
        $hasReservationType = strtoupper((string) ($promotion->reservation_type ?? 'ALL-SECTORS')) !== 'ALL-SECTORS';
        $hasSaleChannel = !empty($promotion->sale_channel);

        if ($hasIncludedAirlines) {
            $score += 10;
        }
        if ($hasDisabledAirlines) {
            $score += 4;
        }
        if ($hasTravelWindow) {
            $score += 8;
        }
        if ($hasTicketingWindow) {
            $score += 7;
        }
        if ($hasReservationType) {
            $score += 5;
        }
        if ($hasSaleChannel) {
            $score += 3;
        }

        return $score;
    }

    /** Whether the rule is limited to particular airlines. */
    private function targetsSpecificAirline(Promotion $promotion): bool
    {
        return $this->targetAirlineIds($promotion) !== [];
    }

    /**
     * Apply promotion to fare - only multiplies by passenger count, NOT segment count
     */
    private function applyPromotionToFare(array &$fare, Promotion $promotion, int $passengerCount): float
    {
        $basePrice = (float) ($fare['base_price'] ?? 0);
        $commissionValue = (float) ($promotion->commission_value ?? 0);
        $commissionType = strtolower((string) ($promotion->commission_type ?? 'amount'));
        $priceOption = strtolower((string) ($promotion->price_option ?? 'markup'));
        $fareCurrency = strtoupper((string) data_get($fare, 'currency.code', 'AED'));

        $flatAmountInFareCurrency = $commissionType === 'amount'
            ? (float) $this->currencyConversionService->convertMoney(
                $commissionValue,
                'AED',
                $fareCurrency,
            )['amount']
            : 0.0;

        // Percentage applies to the total fare once. A flat amount applies per passenger.
        $multiplier = $commissionType === 'percentage' ? 1 : max($passengerCount, 1);
        $perPassengerAmount = $commissionType === 'percentage'
            ? ($basePrice * $commissionValue) / 100
            : $flatAmountInFareCurrency;
        $totalAmount = $perPassengerAmount * $multiplier;
        
        $isDiscount = $priceOption === 'discount';
        $effectiveAmount = $isDiscount
            ? min(abs($totalAmount), max($basePrice, 0))
            : abs($totalAmount);
        $delta = $isDiscount ? -$effectiveAmount : $effectiveAmount;

        // Apply to fare level fields
        foreach (['base_price', 'total_price', 'billable_price'] as $field) {
            if (isset($fare[$field]) && is_numeric($fare[$field])) {
                $fare[$field] = round(max(((float) $fare[$field]) + $delta, 0), 2);
            }
        }

        // Apply to individual passenger fares
        if (!empty($fare['passenger_fares']) && is_array($fare['passenger_fares'])) {
            $perPassengerDelta = $passengerCount > 0 ? $delta / $passengerCount : 0;

            foreach ($fare['passenger_fares'] as &$passengerFare) {
                foreach (['base_price', 'total_price'] as $field) {
                    if (isset($passengerFare[$field]) && is_numeric($passengerFare[$field])) {
                        $passengerFare[$field] = round(max(((float) $passengerFare[$field]) + $perPassengerDelta, 0), 2);
                    }
                }
                $passengerFare['applied_promotion_per_passenger'] = round(abs($perPassengerDelta), 2);
            }
            unset($passengerFare);
        }

        // Store promotion metadata
        $fare['promotion_amount'] = round(abs($effectiveAmount), 2);
        $fare['promotion_per_unit'] = round(abs($perPassengerAmount), 2);
        $fare['promotion_type'] = $isDiscount ? 'discount' : 'markup';
        $fare['promotion_value_type'] = $commissionType;
        $fare['promotion_value_currency'] = 'AED';
        $fare['promotion_applied_currency'] = $fareCurrency;
        $fare['promotion_multiplier'] = $multiplier;

        return $effectiveAmount;
    }

    /** Detect fares handled by the normalized AED commercial-pricing pipeline. */
    private function usesCommercialMoney(array $itinerary): bool
    {
        foreach (data_get($itinerary, 'leg.flights', []) as $flight) {
            foreach ($flight['fares'] ?? [] as $fare) {
                if (isset($fare['provider_booking_money']['amount'], $fare['provider_booking_money']['currency'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Load active rules once so large streamed searches do not query per fare. */
    private function activePromotionRules(): Collection
    {
        return $this->activePromotions
            ??= Promotion::query()->where('is_active', true)->get();
    }
}
