<?php
namespace App\Transformers;

use App\Models\Airline;
use App\Models\Airport;
use App\Services\CurrencyConversionService;
use DateTime;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Cache;
use Log;
use Str;

class AtFlightTransformer
{
    private readonly CurrencyConversionService $currencyConversionService;

    public function __construct(?CurrencyConversionService $currencyConversionService = null)
    {
        $this->currencyConversionService = $currencyConversionService
            ?? app(CurrencyConversionService::class);
    }

    /** Lookups memoized per instance; the stream re-transforms every AT page. */
    private array $airportsByIata = [];
    private array $airlinesByIataCache = [];
    private $namedAirlines = null;

    private function airportByIata(?string $iataCode): ?Airport
    {
        $iataCode = (string) $iataCode;

        if (!array_key_exists($iataCode, $this->airportsByIata)) {
            $this->airportsByIata[$iataCode] = Airport::where('iata_code', $iataCode)->first();
        }

        return $this->airportsByIata[$iataCode];
    }

    private function airlinesByIata(?string $iataCode)
    {
        $iataCode = (string) $iataCode;

        return $this->airlinesByIataCache[$iataCode]
            ??= Airline::where('iata_code', $iataCode)->get();
    }

    private function allNamedAirlines()
    {
        return $this->namedAirlines ??= Airline::query()->whereNotNull('name')->get();
    }

    public function fromAT($flightData, $params)
    {
        $flightData = is_string($flightData) ? json_decode($flightData, true) : $flightData;
        $processed = $this->atFlightProcessor($flightData, $params);
        $results = [];
        $resultIndexByStreamKey = [];
        $fareType = $this->resolveFareType($flightData, $params);
        $passengerCounts = $this->passengerCounts($params);
        $provider = [
            "name" => "at",
            "identifier" => "AT",

            "TUI" => $flightData['TUIList'] ??$flightData['TUI'] ?? null,
            "contentSource" => "AT",
            "fare_type" => $fareType,
            "web_settings" => $flightData['web_settings'] ?? null,
        ];

        foreach ($processed['flights'] ?? [] as $item) {
            $currency = strtoupper($processed['meta']['CurrencyCode'] ?? 'AED');
            $displayCurrency = strtoupper($params['currency_code'] ?? $params['currencyCode'] ?? 'AED');
            
            // Handle different journey types
            if ($item['type'] === 'return') {
                // Return journey (2 legs)
                $legs = [$item['onward'], $item['return']];
            } elseif ($item['type'] === 'multicity') {
                // Multi-city journey (3+ legs)
                $legs = $item['legs'];
            } else {
                // One-way journey (1 leg)
                $legs = [$item['legs']];
            }

            $transformedLegs = [];
            $skipFlight = false;
            foreach ($legs as $legData) {
                $segments = [];
                $flight = $legData['flight'];
                $deptAirport = $flight['From'] ?? null;
                $journeyKey = $flight['JourneyKey'] ?? null;

                if ($journeyKey) {
                    // Split segments by ~
                    $segmentStrings = explode('~', $journeyKey);

                    foreach ($segmentStrings as $segmentIndex => $segStr) {
                        $fields = array_map('trim', explode(',', $segStr));

                        $fromAirport = $this->airportByIata($fields[2] ?? '');
                        $toAirport = $this->airportByIata($fields[3] ?? '');
                        $carrierName = $this->airlineNameForSegment($flight, (int) $segmentIndex);
                        $marketingCarrierCode = $this->carrierCodeForSegment(
                            $flight['MAC'] ?? null,
                            (int) $segmentIndex,
                            $fields[0] ?? $flight['VAC'] ?? null,
                        );
                        $operatingCarrierCode = $this->carrierCodeForSegment(
                            $flight['OAC'] ?? null,
                            (int) $segmentIndex,
                            $marketingCarrierCode,
                        );
                        $validatingCarrierCode = $this->carrierCodeForSegment(
                            $flight['VAC'] ?? null,
                            (int) $segmentIndex,
                            $marketingCarrierCode,
                        );
                        
                        $segments[] = [
                            "ref_id" => (string) \Str::uuid(),
                            "from" => $this->buildAirportData($fromAirport),
                            "to" => $this->buildAirportData($toAirport),
                            "aircraft" => $fields[8] ?? $flight['AirCraft'] ?? null,
                            "arrival_at" => $fields[5] ?? null,
                            "departure_at" => $fields[4] ?? null,
                            "flight_number" =>  ($fields[1] ?? ''),
                            "flight_time" => $fields[8] ?? null,
                            "cabin_class" => $flight['Cabin'] ?? 'E',
                            "marketing_carrier" => $this->buildCarrier($marketingCarrierCode, $carrierName),
                            "operating_carrier" => $this->buildCarrier($operatingCarrierCode, $carrierName),
                            "validating_carrier" => $this->buildCarrier($validatingCarrierCode, $carrierName),
                        ];

                        $deptAirport = $fields[3] ?? $deptAirport;
                    }
                } else {
                    // fallback to existing Connections array
                    foreach ($flight['Connections'] ?? [] as $connectionIndex => $seg) {
                        $fromAirport = $this->airportByIata($deptAirport);
                        $toAirport = $this->airportByIata($seg['Airport']);
                        $connectionDeparture = $flight['DepartureTime'];
                        $connectionDuration = $seg['Duration'];
                        $connectionArrival = $this->addDuration($connectionDeparture, $connectionDuration);
                        $carrierName = $seg['AirlineName'] ?? $this->airlineNameForSegment($flight, (int) $connectionIndex);
                        $marketingCarrierCode = $this->carrierCodeForSegment(
                            $seg['MAC'] ?? $seg['VAC'] ?? null,
                            0,
                            $this->carrierCodeForSegment($flight['MAC'] ?? null, (int) $connectionIndex, $flight['VAC'] ?? null),
                        );
                        $operatingCarrierCode = $this->carrierCodeForSegment(
                            $seg['OAC'] ?? null,
                            0,
                            $this->carrierCodeForSegment($flight['OAC'] ?? null, (int) $connectionIndex, $marketingCarrierCode),
                        );
                        $validatingCarrierCode = $this->carrierCodeForSegment(
                            $seg['VAC'] ?? null,
                            0,
                            $this->carrierCodeForSegment($flight['VAC'] ?? null, (int) $connectionIndex, $marketingCarrierCode),
                        );
                        
                        $segments[] = [
                            "ref_id" => (string) \Str::uuid(),
                            "from" => $this->buildAirportData($fromAirport),
                            "to" => $this->buildAirportData($toAirport),
                            "aircraft" => $seg['Equipment'] ?? null,
                            "arrival_at" => $connectionArrival,
                            "departure_at" => $connectionDeparture,
                            "flight_number" => $seg['FlightNo'],
                            "flight_time" => $connectionDuration,
                            "cabin_class" => $seg['Cabin'] ?? 'E',
                            "marketing_carrier" => $this->buildCarrier($marketingCarrierCode, $carrierName),
                            "operating_carrier" => $this->buildCarrier($operatingCarrierCode, $carrierName),
                            "validating_carrier" => $this->buildCarrier($validatingCarrierCode, $carrierName),
                        ];
                        $deptAirport = $seg['Airport'];
                    }
                    
                    $mainSegmentIndex = count($flight['Connections'] ?? []);
                    $carrierName = $this->airlineNameForSegment($flight, $mainSegmentIndex);
                    $marketingCarrierCode = $this->carrierCodeForSegment(
                        $flight['MAC'] ?? null,
                        $mainSegmentIndex,
                        $flight['VAC'] ?? null,
                    );
                    $operatingCarrierCode = $this->carrierCodeForSegment(
                        $flight['OAC'] ?? null,
                        $mainSegmentIndex,
                        $marketingCarrierCode,
                    );
                    $validatingCarrierCode = $this->carrierCodeForSegment(
                        $flight['VAC'] ?? null,
                        $mainSegmentIndex,
                        $marketingCarrierCode,
                    );

                    // Push main flight as last segment
                    $segments[] = [
                        "ref_id" => (string) \Str::uuid(),
                        "from" => $this->buildAirportData($this->airportByIata($deptAirport)),
                        "to" => $this->buildAirportData($this->airportByIata($flight['To'])),
                        "aircraft" => $flight['Equipment'] ?? null,
                        "arrival_at" => $flight['ArrivalTime'] ?? null,
                        "departure_at" => $flight['DepartureTime'] ?? null,
                        "flight_number" => $flight['VAC'] . $flight['FlightNo'],
                        "flight_time" => $flight['Duration'] ?? 0,
                        "cabin_class" => $flight['Cabin'] ?? 'E',
                        "marketing_carrier" => $this->buildCarrier($marketingCarrierCode, $carrierName),
                        "operating_carrier" => $this->buildCarrier($operatingCarrierCode, $carrierName),
                        "validating_carrier" => $this->buildCarrier($validatingCarrierCode, $carrierName),
                    ];
                }

                // Some AT results describe a technical stop in Connections/Hops but
                // provide a one-segment JourneyKey (for example CEB → CRK → DXB).
                // Keep that supplier-reported stop in the card metadata instead of
                // incorrectly advertising the itinerary as non-stop.
                $segmentConnections = max(count($segments) - 1, 0);
                $reportedConnections = is_array($flight['Connections'] ?? null)
                    ? count($flight['Connections'])
                    : 0;
                $reportedHops = is_numeric($flight['Hops'] ?? null)
                    ? max(0, (int) $flight['Hops'])
                    : 0;
                $connections = max($segmentConnections, $reportedConnections, $reportedHops);
                // Process fares
                $fares = [];
                foreach ($legData['fares'] as $fare) {
                    if (!$this->hasValidFare($fare['NetFare'] ?? null)) {
                        continue;
                    }

                    $providerBookingMoney = $this->currencyConversionService->makeMoney(
                        $fare['NetFare'] ?? 0,
                        $currency,
                    );
                    $providerGrossMoney = $this->currencyConversionService->makeMoney(
                        $fare['GrossFare'] ?? $fare['NetFare'] ?? 0,
                        $currency,
                    );
                    $passengerTaxMoney = $this->currencyConversionService->makeMoney(
                        bcsub($providerGrossMoney['amount'], $providerBookingMoney['amount'], 8),
                        $currency,
                    );

                    $baggagePolicies = [];
                    $baggageText = trim((string) ($fare['Inclusions']['Baggage'] ?? ''));
                    // AT can send both allowances in one inclusion, for example:
                    // "1 Piece — 1 BAG UP TO 23KG,1 BAG UP TO 8 KG".
                    // The first comma-separated value is checked baggage and
                    // the final value is cabin baggage.
                    [$checkedBaggageText, $cabinBaggageText] = $this->splitBaggageAllowances($baggageText);
                    $hasKnownCheckedAllowance = $checkedBaggageText !== '';

                    $checkedPieces = $this->baggagePieces($checkedBaggageText);
                    $checkedWeight = $this->baggageWeight($checkedBaggageText);
                    $cabinPieces = $this->baggagePieces($cabinBaggageText);
                    $cabinWeight = $this->baggageWeight($cabinBaggageText);

                    $travelerTypes = ['ADT'];

                    foreach ($travelerTypes as $travelerType) {
                        foreach ($segments as $segment) {
                            $baggagePolicies[] = [
                                "type" => "carry",
                                "pieces" => $cabinPieces ?: 1,
                                "weight" => $cabinWeight ?? 7,
                                "description" => $cabinBaggageText ?: '1 handbag 7kg allowed',
                                "traveler_type" => $travelerType,
                                "segment_ref_id" => $segment['ref_id'],
                            ];
                            $baggagePolicies[] = [
                                "type" => "checkIn",
                                "pieces" => $checkedPieces,
                                "weight" => $checkedWeight,
                                "description" => $checkedBaggageText ?: "check baggage section",
                                // This is intentionally distinct from a zero
                                // allowance (for example "0 Kg"), which is a
                                // known result and must not trigger free SSR.
                                "allowance_known" => $hasKnownCheckedAllowance,
                                "traveler_type" => $travelerType,
                                "segment_ref_id" => $segment['ref_id'],
                            ];
                        }
                    }
                    
                    $fares[] = [
                        "ref_id" => (string) \Str::uuid(),
                        'index' => $fare['index'] ?? null,
                        'provider' => $fare['Provider'] ?? null,
                        'return_identifier' => $fare['ReturnIdentifier'] ?? null,
                        'fare_key' => $fare['FareKey'] ?? null,
                        "name" => $fare['FareClass'] ?? 'Economy',
                        "name_class" => $fare['FCType'] ?? 'Economy',
                        "brand_tier" => $fare['FCGroup'] ?? 'Economy',
                        "rbd_code" => $fare['RBD'] ?? null,
                        "fare_basis_code" => $fare['FBC'] ?? null,
                        "booking_codes" => array_map(function (array $segment) use ($fare): array {
                            return [
                                "segment_ref_id" => $segment['ref_id'],
                                "booking_code" => $fare['RBD'] ?? null,
                                "fare_basis_code" => $fare['FBC'] ?? null,
                            ];
                        }, $segments),
                        "currency" => [
                            "code" => $currency,
                            "name" => $currency,
                            "symbol" => $currency,
                            "decimal" => 0
                        ],
                        "base_price" => $providerBookingMoney['amount'],
                        "taxes" => $passengerTaxMoney['amount'],
                        "total_price" => $providerGrossMoney['amount'],
                        "amount_type" => "amount",
                        "margin_type" => "markup",
                        "margin_amount" => 0,
                        "billable_price" => $providerBookingMoney['amount'],
                        "passenger_counts" => $passengerCounts,
                        "passenger_count" => array_sum($passengerCounts),
                        "provider_booking_money" => $providerBookingMoney,
                        "provider_gross_money" => $providerGrossMoney,
                        "net_money" => [
                            "provider_money" => $providerBookingMoney,
                            "base_money" => $this->currencyConversionService->toBaseMoney(
                                $providerBookingMoney['amount'],
                                $currency,
                            ),
                            "display_money" => $this->currencyConversionService->convertMoney(
                                $providerBookingMoney['amount'],
                                $currency,
                                $displayCurrency,
                            ),
                        ],
                        "gross_money" => [
                            "provider_money" => $providerGrossMoney,
                            "base_money" => $this->currencyConversionService->toBaseMoney(
                                $providerGrossMoney['amount'],
                                $currency,
                            ),
                            "display_money" => $this->currencyConversionService->convertMoney(
                                $providerGrossMoney['amount'],
                                $currency,
                                $displayCurrency,
                            ),
                        ],
                        "source_money" => [
                            "base_price" => $providerBookingMoney,
                            "taxes" => $passengerTaxMoney,
                            "total_price" => $providerGrossMoney,
                        ],
                        "base_money" => $this->currencyConversionService->toBaseMoney(
                            $providerBookingMoney['amount'],
                            $currency,
                        ),
                        "display_money" => $this->currencyConversionService->convertMoney(
                            $providerBookingMoney['amount'],
                            $currency,
                            $displayCurrency,
                        ),
                        "is_refundable" => $fare['Refundable'] === 'Y'? true : false,
                        // A fare is holdable only when AT says Hold=true
                        // and HoldInfo is present.
                        ...$this->holdEligibility($fare, $this->holdEnabledProviders($flightData['web_settings'] ?? null)),
                        "fare_policies" => [],
                        "passenger_fares" => [
                            [
                                "type" => "ADT",
                                "count" => $passengerCounts['ADT'],
                                "base_price" => $providerBookingMoney['amount'],
                                "taxes" => $passengerTaxMoney['amount'],
                                "total_price" => $providerGrossMoney['amount'],
                                "currency" => $currency,
                                "source_money" => [
                                    "base_price" => $this->currencyConversionService->makeMoney($fare['NetFare'] ?? 0, $currency),
                                    "taxes" => $passengerTaxMoney,
                                    "fees" => $this->currencyConversionService->makeMoney(0, $currency),
                                    "service_charges" => $this->currencyConversionService->makeMoney(0, $currency),
                                    "surchage" => $this->currencyConversionService->makeMoney(0, $currency),
                                    "total_price" => $providerGrossMoney,
                                ],
                                "base_money" => [
                                    "base_price" => $this->currencyConversionService->toBaseMoney($fare['NetFare'] ?? 0, $currency),
                                    "taxes" => $this->currencyConversionService->toBaseMoney(0, $currency),
                                    "fees" => $this->currencyConversionService->toBaseMoney(0, $currency),
                                    "service_charges" => $this->currencyConversionService->toBaseMoney(0, $currency),
                                    "surchage" => $this->currencyConversionService->toBaseMoney(0, $currency),
                                    "total_price" => $this->currencyConversionService->toBaseMoney($providerBookingMoney['amount'], $currency),
                                ],
                                "display_money" => [
                                    "base_price" => $this->currencyConversionService->convertMoney($fare['NetFare'] ?? 0, $currency, $displayCurrency),
                                    "taxes" => $this->currencyConversionService->convertMoney(0, $currency, $displayCurrency),
                                    "fees" => $this->currencyConversionService->convertMoney(0, $currency, $displayCurrency),
                                    "service_charges" => $this->currencyConversionService->convertMoney(0, $currency, $displayCurrency),
                                    "surchage" => $this->currencyConversionService->convertMoney(0, $currency, $displayCurrency),
                                    "total_price" => $this->currencyConversionService->convertMoney($providerBookingMoney['amount'], $currency, $displayCurrency),
                                ],
                                "total_base_fare" => $fare['NetFare'] ?? 0,
                                "fees" => 0,
                            ]
                        ],
                        "baggage_policies" => $baggagePolicies,
                    ];
                }

                if (empty($fares)) {
                    $skipFlight = true;
                    break;
                }

                $transformedLegs[] = [
                    "flight_index" => $flight['Index'] ?? null,
                    "ref_id" => (string) \Str::uuid(),
                    "from" => $segments[0]['from'],
                    "to" => end($segments)['to'],
                    "segments" => $segments,
                    "hold_info" => $flight['HoldInfo'] ?? null,
                    "fares" => $fares,
                    "departure_at" => $segments[0]['departure_at'] ?? null,
                    "arrival_at" => end($segments)['arrival_at'] ?? null,
                    "travel_time" => array_sum(array_map(function ($s) {
                        if (preg_match('/(\d+)h\s*(\d+)m/', $s['flight_time'], $m)) {
                            return $m[1] * 60 + $m[2];
                        }
                        return 0;
                    }, $segments)),
                    "has_layovers" => $connections > 0,
                    "layovers_count" => $connections,
                    // A technical stop is still a layover, but does not necessarily
                    // involve changing aircraft.
                    "change_of_plane" => $segmentConnections > 0,
                    "marketing_carrier" => $segments[0]['marketing_carrier'],
                    "operating_carrier" => $segments[0]['operating_carrier'],
                    "validating_carrier" => $segments[0]['validating_carrier'],
                    "is_refundable" => $fares[0]['is_refundable'],
                    "flight_number" => $segments[0]['flight_number']
                ];
            }

            if ($skipFlight || empty($transformedLegs)) {
                continue;
            }

            $sectorParts = [];
            foreach ($transformedLegs as $transformedLeg) {
                $sectorParts[] = $transformedLeg['from']['iata'];
                $sectorParts[] = $transformedLeg['to']['iata'];
            }

            $sector = implode('-', $sectorParts);

            $streamKey = $this->streamKeyForItem($item);
            if (isset($resultIndexByStreamKey[$streamKey])) {
                // The same itinerary can be sold by several AT providers (e.g. 6E and ACH);
                // keep one card and add this provider's fares to it instead of dropping them.
                $this->mergeDuplicateItineraryFares(
                    $results[$resultIndexByStreamKey[$streamKey]],
                    $transformedLegs,
                    $item['type'],
                );
                Log::info('Merged duplicate AT itinerary fares after mapping.', [
                    'stream_key' => $streamKey,
                ]);
                continue;
            }

            $resultIndexByStreamKey[$streamKey] = count($results);

            $fareCombinations = $item['type'] === 'return'
                ? $this->buildReturnFareCombinations($transformedLegs)
                : [];
            $transformedResultLeg = [
                "ref_id" => (string) \Str::uuid(),
                "flights" => $transformedLegs,
                "trip_nature" => $this->detectTripNature($transformedLegs),
            ];

            if ($fareCombinations !== []) {
                $transformedResultLeg['fare_combinations'] = $fareCombinations;
            }

            $results[] = [
                "stream_key" => $streamKey,
                "provider" => array_merge($provider, [
                    'sector' => $sector,
                    'travel_date' => $transformedLegs[0]['departure_at'] ?? null,
                ]),
                "currencyCode" => $currency,
                "displayCurrencyCode" => $displayCurrency,
                "leg" => $transformedResultLeg,
            ];
        }
        
        return $results;
    }

    /**
     * Append a duplicate itinerary's fares to the already mapped result. Each fare keeps
     * its own provider and index; segment references are pointed at the kept segments.
     */
    private function mergeDuplicateItineraryFares(array &$result, array $transformedLegs, string $type): void
    {
        foreach ($transformedLegs as $legIndex => $transformedLeg) {
            if (!isset($result['leg']['flights'][$legIndex])) {
                continue;
            }

            $existingSegments = $result['leg']['flights'][$legIndex]['segments'] ?? [];
            $segmentRefMap = [];
            foreach ($transformedLeg['segments'] as $segmentIndex => $segment) {
                if (isset($existingSegments[$segmentIndex]['ref_id'])) {
                    $segmentRefMap[$segment['ref_id']] = $existingSegments[$segmentIndex]['ref_id'];
                }
            }

            $remapSegmentRef = static fn (array $entry): array => array_merge($entry, [
                'segment_ref_id' => $segmentRefMap[$entry['segment_ref_id'] ?? ''] ?? ($entry['segment_ref_id'] ?? null),
            ]);

            foreach ($transformedLeg['fares'] as $fare) {
                $fare['booking_codes'] = array_map($remapSegmentRef, $fare['booking_codes'] ?? []);
                $fare['baggage_policies'] = array_map($remapSegmentRef, $fare['baggage_policies'] ?? []);
                $result['leg']['flights'][$legIndex]['fares'][] = $fare;
            }
        }

        if ($type === 'return') {
            $fareCombinations = $this->buildReturnFareCombinations($result['leg']['flights']);
            if ($fareCombinations !== []) {
                $result['leg']['fare_combinations'] = $fareCombinations;
            } else {
                unset($result['leg']['fare_combinations']);
            }
        }
    }

    /**
     * Build one RSF card for each provider-approved onward/return pairing.
     * Provider + ReturnIdentifier is the pairing key; fare indexes may differ.
     */
    private function buildReturnFareCombinations(array $legs): array
    {
        if (count($legs) !== 2) {
            return [];
        }

        [$onwardLeg, $returnLeg] = $legs;
        $returnFaresByCombinationKey = collect($returnLeg['fares'] ?? [])
            ->filter(fn (array $fare): bool => $this->returnFareCombinationKey($fare) !== null)
            ->keyBy(fn (array $fare): string => $this->returnFareCombinationKey($fare));

        return collect($onwardLeg['fares'] ?? [])
            ->filter(fn (array $fare): bool => $this->returnFareCombinationKey($fare) !== null)
            ->map(function (array $onwardFare) use ($returnFaresByCombinationKey): ?array {
                $returnFare = $returnFaresByCombinationKey->get(
                    $this->returnFareCombinationKey($onwardFare),
                );

                if (!$returnFare) {
                    return null;
                }

                $onwardName = $this->combinedFareName($onwardFare);
                $returnName = $this->combinedFareName($returnFare);
                $displayCurrency = data_get($onwardFare, 'display_money.currency');
                $returnDisplayCurrency = data_get($returnFare, 'display_money.currency');
                $combinedDisplayMoney = null;

                if ($displayCurrency && $displayCurrency === $returnDisplayCurrency) {
                    $combinedDisplayMoney = [
                        'currency' => $displayCurrency,
                        'amount' => bcadd(
                            (string) data_get($onwardFare, 'display_money.amount', 0),
                            (string) data_get($returnFare, 'display_money.amount', 0),
                            8,
                        ),
                    ];
                }

                return [
                    'ref_id' => implode('|', [
                        $onwardFare['ref_id'],
                        $returnFare['ref_id'],
                    ]),
                    'return_identifier' => $onwardFare['return_identifier'],
                    'name_class' => $onwardName . ' + ' . $returnName,
                    'fare_references' => [
                        $onwardFare['ref_id'],
                        $returnFare['ref_id'],
                    ],
                    'combined_amount' => bcadd(
                        (string) ($onwardFare['billable_price'] ?? 0),
                        (string) ($returnFare['billable_price'] ?? 0),
                        8,
                    ),
                    'combined_display_money' => $combinedDisplayMoney,
                    'is_refundable' => ($onwardFare['is_refundable'] ?? false)
                        && ($returnFare['is_refundable'] ?? false),
                    'hold' => ($onwardFare['hold'] ?? false) && ($returnFare['hold'] ?? false),
                    'hold_message' => ($onwardFare['hold'] ?? false) && ($returnFare['hold'] ?? false)
                        ? ($onwardFare['hold_message'] ?? null)
                        : (! ($onwardFare['hold'] ?? false)
                            ? ($onwardFare['hold_message'] ?? null)
                            : ($returnFare['hold_message'] ?? null)),
                    'baggage_policies' => $onwardFare['baggage_policies'] ?? [],
                    'return_baggage_policies' => $returnFare['baggage_policies'] ?? [],
                ];
            })
            ->filter()
            ->sortBy(fn (array $combination): float => (float) $combination['combined_amount'])
            ->values()
            ->all();
    }

    /**
     * ReturnIdentifier values are reused by different AT fare providers.
     * Both values are required to identify one provider-approved pairing.
     */
    private function returnFareCombinationKey(array $fare): ?string
    {
        $returnIdentifier = $fare['return_identifier'] ?? $fare['ReturnIdentifier'] ?? null;
        if (!is_numeric($returnIdentifier) || bccomp((string) $returnIdentifier, '0', 8) <= 0) {
            return null;
        }

        $provider = $fare['provider'] ?? $fare['Provider'] ?? null;
        if ($provider === null || $provider === '') {
            return null;
        }

        return strtoupper(trim((string) $provider)) . '|' . trim((string) $returnIdentifier);
    }

    private function combinedFareName(array $fare): string
    {
        $name = trim((string) (
            $fare['name_class']
            ?? $fare['name']
            ?? 'Standard fare'
        ));

        return preg_replace('/\s+fare$/i', '', $name) ?: 'Standard';
    }

    /** Deterministic identity used when AT results arrive in multiple batches. */
    private function streamKeyForItem(array $item): string
    {
        $flights = match ($item['type'] ?? 'oneway') {
            'return' => [$item['onward']['flight'] ?? [], $item['return']['flight'] ?? []],
            'multicity' => array_map(static fn (array $leg): array => $leg['flight'] ?? [], $item['legs'] ?? []),
            default => [$item['legs']['flight'] ?? []],
        };

        $parts = [];
        foreach ($flights as $flight) {
            $parts[] = implode('|', [
                (string) ($flight['JourneyKey'] ?? ''),
                (string) ($flight['FBC'] ?? ''),
                (string) ($flight['FareClass'] ?? ''),
                (string) ($flight['GrossFare'] ?? ''),
            ]);
        }

        return hash('sha256', implode('~', $parts));
    }
    /** Return the passenger quantities used in the AT search request. */
    private function passengerCounts(array $params): array
    {
        return [
            'ADT' => max((int) ($params['adults'] ?? 1), 1),
            'CHD' => max((int) ($params['children'] ?? 0), 0),
            'INF' => max((int) ($params['infants'] ?? 0), 0),
        ];
    }

    private function buildCarrier(?string $iataCode, $airlineName = null): array
    {
        $iataCode = $this->normalizeCarrierCode($iataCode);
        $airlineName = $this->normalizeAtAirlineName($airlineName);
        $airline = $this->resolveAirline($iataCode, $airlineName);

        return [
            "iata" => $iataCode,
            "name" => $this->carrierDisplayName($iataCode, $airline),
            "logo" => $this->ownLogo($airline?->logo_url) ?: $this->localLogoUrl($iataCode),
        ];
    }

    /** Select a segment-specific carrier code from an AT scalar or pipe-delimited value. */
    private function carrierCodeForSegment($carrierCodes, int $segmentIndex, ?string $fallback = null): ?string
    {
        $codes = is_array($carrierCodes)
            ? array_values($carrierCodes)
            : explode('|', (string) $carrierCodes);
        $codes = array_values(array_filter(array_map(
            fn ($code): ?string => $this->normalizeCarrierCode($code),
            $codes,
        )));

        return $codes[$segmentIndex] ?? $codes[0] ?? $this->normalizeCarrierCode($fallback);
    }

    private function resolveAirline(?string $iataCode, ?string $airlineName = null): ?Airline
    {
        if (!$iataCode) {
            return null;
        }

        $airlinesByIata = $this->airlinesByIata($iataCode);

        // The IATA code is authoritative when it identifies one airline. AT's
        // AirlineName can represent a validating carrier, while MAC/OAC point
        // to a different marketing or operating carrier.
        if ($airlinesByIata->count() === 1) {
            return $airlinesByIata->first();
        }

        // Only use AirlineName to disambiguate a genuinely shared IATA code
        // (for example, Scoot and Tigerair).
        if ($airlinesByIata->count() > 1 && $airlineName) {
            $airlineByName = $this->firstAirlineMatchingName($airlinesByIata, $airlineName);

            if ($airlineByName) {
                return $airlineByName;
            }
        }

        return $airlinesByIata->first();
    }

    private function firstAirlineMatchingName($airlines, string $airlineName): ?Airline
    {
        $needle = $this->normalizeNameForComparison($airlineName);

        return $airlines->first(function ($airline) use ($needle) {
            $name = $this->normalizeNameForComparison($airline->name ?? null);

            return $name !== ''
                && ($name === $needle || str_contains($name, $needle) || str_contains($needle, $name));
        });
    }

    private function carrierDisplayName(?string $iataCode, ?Airline $airline): ?string
    {
        // AirlineName in AT may describe the validating carrier. It is used
        // only to resolve a shared IATA code, never as the display name.
        return $airline?->name ?? $iataCode;
    }

    private function airlineNameForSegment(array $flight, int $segmentIndex = 0): ?string
    {
        $airlineName = $flight['AirlineName'] ?? null;

        if (is_array($airlineName)) {
            $names = array_values($airlineName);
        } else {
            $names = explode('|', (string) $airlineName);
        }

        $names = array_values(array_filter(array_map(
            fn($name) => $this->normalizeAtAirlineName($name),
            $names
        )));

        return $names[$segmentIndex] ?? $names[0] ?? null;
    }

    private function normalizeCarrierCode(?string $iataCode): ?string
    {
        $iataCode = strtoupper(trim((string) $iataCode));

        return $iataCode !== '' ? $iataCode : null;
    }

    private function normalizeAtAirlineName($airlineName): ?string
    {
        if ($airlineName === null) {
            return null;
        }

        if (is_array($airlineName)) {
            foreach ($airlineName as $name) {
                $normalizedName = $this->normalizeAtAirlineName($name);

                if ($normalizedName) {
                    return $normalizedName;
                }
            }

            return null;
        }

        $airlineName = trim((string) $airlineName);

        return $airlineName !== '' ? $airlineName : null;
    }

    private function normalizeNameForComparison($name): string
    {
        $name = strtolower(trim((string) $name));
        $name = preg_replace('/\s+/', ' ', $name) ?? '';

        return $name;
    }

    /** Our own logo file for the carrier, when we have one (never an external site). */
    private function localLogoUrl(?string $iataCode): ?string
    {
        $code = strtoupper(trim((string) $iataCode));

        foreach (['png', 'svg'] as $extension) {
            if ($code !== '' && is_file(public_path("images/airlines/{$code}.{$extension}"))) {
                return "/images/airlines/{$code}.{$extension}";
            }
        }

        return null;
    }

    /** Ignore any stored logo that points to another website. */
    private function ownLogo(?string $logoUrl): ?string
    {
        return $logoUrl && str_starts_with($logoUrl, '/') ? $logoUrl : null;
    }

    private function resolveFareType(array $flightData, array $params): ?string
    {
        return $params['fare_type']
            ?? $params['fareType']
            ?? $params['FareType']
            ?? $flightData['fare_type']
            ?? $flightData['FareType']
            ?? Cache::get((auth()->id()
                ? 'flights_' . auth()->id()
                : 'flights_' . session()->getId()) . '_at_fare_type');
    }

    /**
     * Determine FareType based on flight type and trip details.
     */
    public function determineFareType(array $params): string
    {
        $flightType = $params['flightType'] ?? $params['flight_type'] ?? 'one-way';

        if ($flightType === 'multi-city') {
            $trips = $params['trips'] ?? [];
            if (is_array($trips) && !empty($trips)) {
                return $this->isInternationalMultiCity($trips) ? 'IM' : 'DM';
            }

            return 'IM';
        }

        if ($flightType === 'return') {
            return 'RS';
        }

        return 'ON';
    }

    private function isInternationalMultiCity(array $trips): bool
    {
        $countries = [];
        $airportCodes = [];

        foreach ($trips as $trip) {
            foreach (['origin', 'destination', 'From', 'To'] as $key) {
                if (empty($trip[$key])) {
                    continue;
                }

                $countryCode = $this->countryCodeFromAirportInput($trip[$key]);

                if ($countryCode !== null) {
                    $countries[] = $countryCode;
                    continue;
                }

                $airportCode = $this->airportCodeFromTripInput($trip[$key]);

                if ($airportCode !== null) {
                    $airportCodes[] = $airportCode;
                }
            }
        }

        $airportCodes = array_values(array_unique($airportCodes));

        if (!empty($airportCodes)) {
            $dbCountries = Airport::query()
                ->whereIn('iata_code', $airportCodes)
                ->pluck('iata_country_code', 'iata_code')
                ->map(fn($countryCode) => strtoupper(trim((string) $countryCode)))
                ->filter();

            if ($dbCountries->count() !== count($airportCodes)) {
                Log::warning('Unable to resolve all AT multi-city airport countries; defaulting to IM.', [
                    'airport_codes' => $airportCodes,
                    'resolved_airport_codes' => $dbCountries->keys()->values()->toArray(),
                ]);

                return true;
            }

            $countries = array_merge($countries, $dbCountries->values()->toArray());
        }

        $countries = array_values(array_unique(array_filter(array_map(
            fn($countryCode) => strtoupper(trim((string) $countryCode)),
            $countries
        ))));

        if (empty($countries)) {
            Log::warning('Unable to resolve AT multi-city countries; defaulting to IM.', [
                'trips' => $trips,
            ]);
            return true;
        }

        return count($countries) > 1;
    }

    private function airportCodeFromTripInput($airport): ?string
    {
        if (is_array($airport)) {
            foreach (['iata_code', 'iata', 'code', 'value'] as $key) {
                if (!empty($airport[$key])) {
                    return strtoupper(trim((string) $airport[$key]));
                }
            }

            return null;
        }

        $airport = strtoupper(trim((string) $airport));

        return $airport !== '' ? $airport : null;
    }

    private function countryCodeFromAirportInput($airport): ?string
    {
        if (!is_array($airport)) {
            return null;
        }

        foreach ([
            'iata_country_code',
            'country_code',
            'countryCode',
            'country.code',
            'country.iata_code',
        ] as $key) {
            $countryCode = data_get($airport, $key);

            if (!empty($countryCode)) {
                return strtoupper(trim((string) $countryCode));
            }
        }

        return null;
    }

    public static function buildAirportData($airport)
    {
        if (!$airport) {
            return [
                'name' => null,
                'iata' => null,
                'city' => ['name' => null, 'code' => null, 'country' => ['name' => null, 'code' => null]],
                'country' => ['name' => null, 'code' => null],
            ];
        }

        return [
            'name' => $airport['name'] ?? null,
            'iata' => $airport['iata_code'] ?? null,
            'city' => [
                'name' => $airport['city_name'] ?? null,
                'code' => $airport['iata_city_code'] ?? null,
                'country' => [
                    'name' => $airport['iata_country_code'] ?? null,
                    'code' => $airport['iata_country_code'] ?? null,
                ],
            ],
            'country' => [
                'name' => $airport['iata_country_code'] ?? null,
                'code' => $airport['iata_country_code'] ?? null,
            ],
        ];
    }

    public function atFlightProcessor(array $apiResponse, array $params = []): array
    {

        $trips = $apiResponse['Trips'] ?? [];
        $final = [];

        $tripCount = count($trips);
        $rawFlightType = strtolower(trim((string) ($params['flight_type'] ?? $params['flightType'] ?? '')));
        $rawFlightType = str_replace(['_', ' '], '-', $rawFlightType);

        if (in_array($rawFlightType, ['multi-city', 'multicity', 'mc'], true)) {
            $flightType = 'multi-city';
        } elseif (in_array($rawFlightType, ['return', 'roundtrip', 'round-trip', 'rt'], true)) {
            $flightType = 'return';
        } elseif (in_array($rawFlightType, ['one-way', 'oneway', 'ow'], true)) {
            $flightType = 'one-way';
        } else {
            $flightType = match ($tripCount) {
                1 => 'one-way',
                2 => 'return',
                default => 'multi-city',
            };
        }
        
        if ($tripCount === 0) {
            return [
                'meta' => [
                    'TUI' => $apiResponse['TUI'] ?? null,
                    'CurrencyCode' => $apiResponse['CurrencyCode'] ?? null,
                    'Completed' => $apiResponse['Completed'] ?? null,
                    'Notices' => $apiResponse['Notices'] ?? [],
                ],
                'flights' => []
            ];
        }
        
        if ($flightType === 'multi-city') {
            $fareType = strtoupper((string) ($this->resolveFareType($apiResponse, $params) ?? 'IM'));
            Log::info('Processing multi-city journey with ' . $tripCount . ' trips');
            $final = $tripCount === 1
                ? $this->groupAllFares($trips[0]['Journey'])
                : ($fareType === 'DM'
                    ? $this->processDomesticMultiCityJourney($trips)
                    : $this->processMultiCityJourney($trips));
        }
        elseif ($flightType === 'return') {
            $final = $tripCount === 2
                ? $this->processReturnJourney($trips[0]['Journey'], $trips[1]['Journey'])
                : $this->groupAllFares($trips[0]['Journey']);
        }
        elseif ($flightType === 'one-way') {
            // One-way results may be supplied by a GDS/NDC provider different
            // from the validating carrier. Keep those sellable fares just as
            // returned by AT; round-trip combinability is handled separately.
            $final = $this->groupAllFares($trips[0]['Journey']);
        }

        // Log::info('Final here' , $final);
       

        return [
            'meta' => [
                'TUI' => $apiResponse['TUI'] ?? null,
                'CurrencyCode' => $apiResponse['CurrencyCode'] ?? null,
                'Completed' => $apiResponse['Completed'] ?? null,
                'Notices' => $apiResponse['Notices'] ?? [],
            ],
            'flights' => $final
        ];
    }

    /**
     * Process return journey (2 trips)
     */
    private function processReturnJourney(array $onwardJourneys, array $returnJourneys): array
    {
        $final = [];
        $processedPairs = [];
        
        $onwardFlights = $this->groupAllFares($onwardJourneys, true);
        $returnFlights = $this->groupAllFares($returnJourneys, true);

        // Bucket by provider; fare pairing below also checks the return identifier.
        $returnFlightsByAirline = [];
        foreach ($returnFlights as $return) {
            $returnFlightsByAirline[$this->returnPairingKey($return['legs']['flight'])][] = $return;
        }

        foreach ($onwardFlights as $onward) {
            $oFlight = $onward['legs']['flight'];
            $onwardFares = $onward['legs']['fares'];
            $onwardCombinationKeys = collect($onwardFares)
                ->map(fn (array $fare): ?string => $this->returnFareCombinationKey($fare))
                ->filter();

            foreach ($returnFlightsByAirline[$this->returnPairingKey($oFlight)] ?? [] as $return) {
                $rFlight = $return['legs']['flight'];

                $returnFares = $return['legs']['fares'];

                $returnCombinationKeys = collect($returnFares)
                    ->map(fn (array $fare): ?string => $this->returnFareCombinationKey($fare))
                    ->filter();

                $commonCombinationKeys = $onwardCombinationKeys
                    ->intersect($returnCombinationKeys)
                    ->unique()
                    ->values();

                if ($commonCombinationKeys->isEmpty()) {
                    continue;
                }

                // The provider namespace is required because numeric return
                // identifiers are reused by FZ, SB, 1G, AM, and other sources.
                $validCombinationKeys = $commonCombinationKeys->all();

                $filteredOnwardFares = collect($onwardFares)
                    ->filter(function (array $fare) use ($validCombinationKeys): bool {
                        return in_array(
                            $this->returnFareCombinationKey($fare),
                            $validCombinationKeys,
                            true,
                        );
                    })
                    ->values()
                    ->toArray();

                $filteredReturnFares = collect($returnFares)
                    ->filter(function (array $fare) use ($validCombinationKeys): bool {
                        return in_array(
                            $this->returnFareCombinationKey($fare),
                            $validCombinationKeys,
                            true,
                        );
                    })
                    ->values()
                    ->toArray();

                $pairKey = implode('_', [
                    $onward['index'] ?? ($oFlight['FlightNo'] ?? ''),
                    $return['index'] ?? ($rFlight['FlightNo'] ?? ''),
                ]);

                if (isset($processedPairs[$pairKey])) {
                    continue;
                }

                $processedPairs[$pairKey] = true;

                $final[] = [
                    'type' => 'return',
                    'index' => $pairKey,
                    'onward' => [
                        'flight' => $oFlight,
                        'fares' => $filteredOnwardFares,
                    ],
                    'return' => [
                        'flight' => $rFlight,
                        'fares' => $filteredReturnFares,
                    ],
                ];
            }
        }
        
        return $final;
    }

    /** Pair flights by provider, regardless of validating carrier. */
    private function returnPairingKey(array $flight): string
    {
        return strtoupper(trim((string) ($flight['Provider'] ?? '')));
    }

    /**
     * Process domestic multi-city journeys as independent one-way choices.
     */
    private function processDomesticMultiCityJourney(array $trips): array
    {
        $final = [];
        Log::info('Processing domestic multi-city journey with ' . count($trips) . ' trips');

        $allTripLegs = [];
        foreach ($trips as $tripIndex => $trip) {
            $allTripLegs[$tripIndex] = $this->groupAllFares($trip['Journey'] ?? []);
        }

        Log::info('Extracted AT legs for domestic multi-city search.', [
            'trip_count' => count($allTripLegs),
            'leg_counts' => array_map('count', $allTripLegs),
        ]);

        if (empty($allTripLegs) || in_array(0, array_map('count', $allTripLegs), true)) {
            Log::info('No flights found in one or more multi-city trips.');
            return [];
        }

        $mappedFlightsCount = min(array_map('count', $allTripLegs));

        for ($flightIndex = 0; $flightIndex < $mappedFlightsCount; $flightIndex++) {
            $legs = [];

            foreach ($allTripLegs as $tripLegs) {
                $legs[] = $tripLegs[$flightIndex]['legs'];
            }

            $final[] = [
                'type' => 'multicity',
                'index' => 'multicity_' . ($flightIndex + 1),
                'legs' => $legs
            ];
        }

        Log::info('Completed domestic multi-city mapping. Total mapped results found: ' . count($final));
        return $final;
    }

    /**
     * Process international multi-city journeys using AT combinability keys.
     */
    private function processMultiCityJourney(array $trips): array
    {
        $final = [];
        $allTripLegs = [];
        $processedItineraries = [];
        Log::info('Processing international multi-city journey with ' . count($trips) . ' trips');

        foreach ($trips as $tripIndex => $trip) {
            $allTripLegs[$tripIndex] = array_map(
                static fn(array $tripLeg): array => $tripLeg['legs'],
                $this->groupMultiCityFares($trip['Journey'] ?? [])
            );
        }

        if (empty($allTripLegs) || in_array(0, array_map('count', $allTripLegs), true)) {
            Log::info('No combinable flights found in one or more international multi-city trips.');
            return [];
        }

        foreach ($this->buildMultiCityLegCombinations($allTripLegs) as $legCombination) {
            $commonKeys = null;

            foreach ($legCombination as $leg) {
                $legKeys = $this->multiCityFareCombinationKeys($leg['fares'] ?? []);
                $commonKeys = $commonKeys === null
                    ? $legKeys
                    : array_values(array_intersect($commonKeys, $legKeys));

                if (empty($commonKeys)) {
                    break;
                }
            }

            if (empty($commonKeys)) {
                continue;
            }

            $itineraryKey = $this->multiCityItineraryKey($legCombination);

            if (isset($processedItineraries[$itineraryKey])) {
                continue;
            }

            $processedItineraries[$itineraryKey] = true;

            $final[] = [
                'type' => 'multicity',
                'index' => 'multicity_' . (count($final) + 1),
                'legs' => array_map(
                    fn(array $leg): array => $this->filterMultiCityLegFares($leg, $commonKeys),
                    $legCombination
                ),
            ];
        }

        Log::info('Completed AT international multi-city mapping. Total mapped results found: ' . count($final));
        return $final;
    }

    private function buildMultiCityLegCombinations(array $allTripLegs, int $tripIndex = 0, array $current = []): array
    {
        if ($tripIndex >= count($allTripLegs)) {
            return [$current];
        }

        $combinations = [];

        foreach (array_values($allTripLegs)[$tripIndex] ?? [] as $leg) {
            foreach ($this->buildMultiCityLegCombinations($allTripLegs, $tripIndex + 1, [...$current, $leg]) as $combination) {
                $combinations[] = $combination;
            }
        }

        return $combinations;
    }

    private function multiCityFareCombinationKeys(array $fares): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn(array $fare): ?string => $fare['_at_combination_key'] ?? null,
            $fares
        ))));
    }

    private function filterMultiCityLegFares(array $leg, array $commonKeys): array
    {
        $leg['fares'] = array_values(array_filter(
            $leg['fares'] ?? [],
            static fn(array $fare): bool => in_array($fare['_at_combination_key'] ?? null, $commonKeys, true)
        ));

        foreach ($leg['fares'] as &$fare) {
            unset($fare['_at_combination_key']);
        }

        unset($fare);

        return $leg;
    }

    private function multiCityItineraryKey(array $legs): string
    {
        return hash('sha256', implode('~', array_map(function (array $leg): string {
            return $this->multiCityPhysicalFlightKey($leg['flight'] ?? []);
        }, $legs)));
    }

    private function groupMultiCityFares(array $journeys): array
    {
        $final = [];
        $processedFlights = [];

        foreach ($journeys as $baseJourney) {
            $flightKey = $this->multiCityPhysicalFlightKey($baseJourney);

            if (isset($processedFlights[$flightKey])) {
                continue;
            }

            $flight = $baseJourney;

            unset(
                $flight['FareClass'],
                $flight['GrossFare'],
                $flight['NetFare'],
                $flight['TrendFare'],
                $flight['TotalCommission'],
                $flight['ActualFare'],
                $flight['WPNetFare'],
                $flight['TotalFare'],
                $flight['FareType'],
                $flight['FBC'],
                $flight['FCType'],
                $flight['FCGroup'],
                $flight['Promo'],
                $flight['Hold'],
                $flight['RBD']
            );

            $fares = [];
            $processedFares = [];

            foreach ($journeys as $fareJourney) {
                if ($this->multiCityPhysicalFlightKey($fareJourney) === $flightKey) {
                    if (!$this->hasValidFare($fareJourney['NetFare'] ?? null)) {
                        continue;
                    }

                    $combinationKey = $this->multiCityCombinationKey($fareJourney);

                    if ($combinationKey === null) {
                        continue;
                    }

                    $fareKey = implode('_', [
                        $combinationKey,
                        $fareJourney['FareClass'] ?? '',
                        $fareJourney['RBD'] ?? '',
                        $fareJourney['FBC'] ?? '',
                        $fareJourney['NetFare'] ?? '',
                    ]);

                    if (!isset($processedFares[$fareKey])) {
                        $fare = $this->mapFare($fareJourney);
                        $fare['_at_combination_key'] = $combinationKey;
                        $fares[] = $fare;
                        $processedFares[$fareKey] = true;
                    }
                }
            }

            $processedFlights[$flightKey] = true;

            if (empty($fares)) {
                continue;
            }

            $final[] = [
                'type' => 'oneway',
                'index' => $flightKey,
                'legs' => [
                    'flight' => $flight,
                    'fares' => $fares,
                ],
            ];
        }

        return $final;
    }

    private function physicalFlightKey(array $journey): string
    {
        return implode('_', [
            $journey['VAC'] ?? '',
            $journey['FlightNo'] ?? '',
            $journey['Provider'] ?? '',
            $journey['From'] ?? '',
            $journey['To'] ?? '',
            $journey['DepartureTime'] ?? '',
            $journey['ArrivalTime'] ?? '',
        ]);
    }

    private function multiCityPhysicalFlightKey(array $flight): string
    {
        return hash('sha256', $this->physicalFlightKey($flight));
    }

    private function multiCityCombinationKey(array $flight, ?array $fare = null): ?string
    {
        $index = $fare['index'] ?? $fare['Index'] ?? $flight['Index'] ?? null;
        $returnIdentifier = $fare['ReturnIdentifier'] ?? $flight['ReturnIdentifier'] ?? null;

        if ($index === null || $index === '') {
            return null;
        }

        return implode('|', [
            trim((string) $returnIdentifier),
            strtoupper(trim((string) ($flight['VAC'] ?? ''))),
            strtoupper(trim((string) $index)),
        ]);
    }

    private function groupAllFares(
        array $journeys,
        bool $preserveReturnIdentifiers = false,
    ): array
    {
        $final = [];

        // Bucket journeys by physical flight in one pass (first-seen order kept);
        // comparing every journey with every other one was O(n^2) on large pages.
        $journeysByFlight = [];
        foreach ($journeys as $journey) {
            $journeysByFlight[$this->physicalFlightKey($journey)][] = $journey;
        }

        foreach ($journeysByFlight as $flightKey => $flightJourneys) {
            $flight = $flightJourneys[0];

            unset(
                $flight['FareClass'],
                $flight['GrossFare'],
                $flight['NetFare'],
                $flight['TrendFare'],
                $flight['TotalCommission'],
                $flight['ActualFare'],
                $flight['WPNetFare'],
                $flight['TotalFare'],
                $flight['FareType'],
                $flight['FBC'],
                $flight['FCType'],
                $flight['FCGroup'],
                $flight['Promo'],
                $flight['Hold'],
                $flight['RBD']
            );

            $fares = [];
            $processedFares = [];

            foreach ($flightJourneys as $fareJourney) {
                if (!$this->hasValidFare($fareJourney['NetFare'] ?? null)) {
                    continue;
                }

                if ($this->isUnpricedTaxFare($fareJourney)) {
                    continue;
                }

                if (empty($flight['DepartureTerminal']) && !empty($fareJourney['DepartureTerminal'])) {
                    $flight['DepartureTerminal'] = $fareJourney['DepartureTerminal'];
                }
                if (empty($flight['ArrivalTerminal']) && !empty($fareJourney['ArrivalTerminal'])) {
                    $flight['ArrivalTerminal'] = $fareJourney['ArrivalTerminal'];
                }

                $fareKey = $this->fareGroupKey($fareJourney);

                if ($preserveReturnIdentifiers) {
                    $fareKey .= '_' . ($fareJourney['ReturnIdentifier'] ?? '');
                }

                if (!isset($processedFares[$fareKey])) {
                    $fares[] = $this->mapFare($fareJourney);
                    $processedFares[$fareKey] = true;
                }
            }

            if (empty($fares)) {
                continue;
            }

            $final[] = [
                'type' => 'oneway',
                'index' => (string) $flightKey,
                'legs' => [
                    'flight' => $flight,
                    'fares' => $fares
                ]
            ];
        }

        return $final;
    }

    /** Identifies the same sellable fare regardless of its ReturnIdentifier. */
    private function fareGroupKey(array $journey): string
    {
        return implode('_', [
            $journey['FareClass'] ?? '',
            $journey['RBD'] ?? '',
            $journey['FBC'] ?? '',
            $journey['NetFare'] ?? '',
        ]);
    }

    /**
     * Provider codes from AT WebSettings HoldConfirmEnabledProviders, or null
     * when WebSettings are unavailable.
     *
     * @return string[]|null
     */
    private function holdEnabledProviders(mixed $webSettings): ?array
    {
        if (! is_array($webSettings)) {
            return null;
        }
        $list = $webSettings['Settings'] ?? $webSettings;
        $value = null;
        foreach ((array) $list as $key => $setting) {
            if (is_array($setting) && ($setting['Key'] ?? null) === 'HoldConfirmEnabledProviders') {
                $value = $setting['Value'] ?? '';
                break;
            }
            if ($key === 'HoldConfirmEnabledProviders') {
                $value = $setting;
                break;
            }
        }
        if ($value === null) {
            return null;
        }
        $codes = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map(
            fn ($c) => strtoupper(trim((string) $c)),
            $codes,
        ), fn ($c) => $c !== ''));
    }

    /**
     * Decide whether one fare can be held and explain why not.
     *
     * @return array{hold: bool, hold_info: ?string, hold_status: string, hold_message: string}
     */
    private function holdEligibility(array $fare, ?array $holdProviders = null): array
    {
        $providerCode = strtoupper(trim((string) ($fare['Provider'] ?? '')));
        $rawHold = $fare['Hold'] ?? null;
        $flagged = $rawHold === true || strtolower((string) $rawHold) === 'true';
        $holdInfo = trim((string) ($fare['HoldInfo'] ?? ''));

        // 1) The provider must be in AT's HoldConfirmEnabledProviders (first priority).
        // 2) Then the fare itself must have Hold=true AND HoldInfo.
        // $holdProviders is null only when WebSettings could not be loaded; in that
        // case fall back to the fare-level flags.
        $reason = match (true) {
            $holdProviders !== null && ! in_array($providerCode, $holdProviders, true)
                => 'Hold not available: this airline is not enabled for hold bookings.',
            ! $flagged => 'Hold not available: the airline does not allow holding this fare.',
            $holdInfo === '' => 'Hold not available: no hold details were returned for this fare.',
            default => null,
        };

        if ($reason !== null) {
            return [
                'hold' => false,
                'hold_info' => $holdInfo !== '' ? $holdInfo : null,
                'hold_status' => 'unavailable',
                'hold_message' => $reason . ' Instant ticketing only.',
            ];
        }

        // HoldInfo looks like "E|01:00|0|SD|EE"; the second field is the hold time.
        $time = explode('|', $holdInfo)[1] ?? '';
        $label = 'Hold available';
        if (preg_match('/^(\d{1,3}):(\d{2})$/', $time, $m)) {
            $label .= ' for ' . ((int) $m[1] > 0 ? (int) $m[1] . 'h' : '') . ((int) $m[2] > 0 ? ' ' . (int) $m[2] . 'm' : '');
            $label = trim($label);
        }

        return [
            'hold' => true,
            'hold_info' => $holdInfo,
            'hold_status' => 'available',
            'hold_message' => $label,
        ];
    }

    private function mapFare(array $journey): array
    {
        // Log::info('map journey : ', $journey);
        return [
            'FareClass' => $journey['FareClass'] ?? null,
            'ReturnIdentifier' => $journey['ReturnIdentifier'] ?? null,
            'FareKey' => $this->fareGroupKey($journey),
            'index' => $journey['Index'] ?? null,
            'Provider' => $journey['Provider'] ?? null,
            'RBD' => $journey['RBD'] ?? null,
            'FBC' => $journey['FBC'] ?? null,
            'FCType' => $journey['FCType'] ?? null,
            'FCGroup' => $journey['FCGroup'] ?? null,
            'FareType' => $journey['FareType'] ?? null,
            'GrossFare' => $journey['GrossFare'] ?? null,
            'NetFare' => $journey['NetFare'] ?? null,
            'TrendFare' => $journey['TrendFare'] ?? null,
            'TotalCommission' => $journey['TotalCommission'] ?? null,
            'TotalTransactionFee' => $journey['TotalTransactionFee'] ?? null,
            'TotalVatOnTFee' => $journey['TotalVatOnTFee'] ?? null,
            'ActualFare' => $journey['ActualFare'] ?? null,
            'WPNetFare' => $journey['WPNetFare'] ?? null,
            'Promo' => $journey['Promo'] ?? null,
            'Refundable' => $journey['Refundable'] ?? null,
            'Hold' => $journey['Hold'] ?? null,
            'HoldInfo' => $journey['HoldInfo'] ?? null,
            'Notice' => $journey['Notice'] ?? null,
            'NoticeType' => $journey['NoticeType'] ?? null,
            'NoticeLink' => $journey['NoticeLink'] ?? null,
            'Inclusions' => $journey['Inclusions'] ?? null,
            'Amenities' => $journey['Amenities'] ?? null,
            'IsBusStation' => $journey['IsBusStation'] ?? null,
            'Remarks' => $journey['Remarks'] ?? null,
        ];
    }

    /**
     * AT occasionally sends checked and cabin allowance in one comma-separated
     * inclusion. The first part is checked baggage; the last is cabin baggage.
     *
     * @return array{0: string, 1: string}
     */
    private function splitBaggageAllowances(string $baggageText): array
    {
        $parts = array_values(array_filter(
            array_map('trim', explode(',', $baggageText)),
            static fn (string $part): bool => $part !== '',
        ));

        if (count($parts) < 2) {
            return [trim($baggageText), ''];
        }

        return [$parts[0], $parts[count($parts) - 1]];
    }

    private function baggagePieces(string $allowance): int
    {
        if (preg_match('/(\d+)\s*(?:pc|pcs|piece|bag)\b/i', $allowance, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function baggageWeight(string $allowance): ?float
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:kg|kgs|kilogram)\b/i', $allowance, $matches)) {
            return (float) $matches[1];
        }

        return null;
    }

    /**
     * A zero-value fare is valid and must remain visible to the frontend.
     * Only missing, non-numeric, and negative fare values are invalid.
     */
    private function hasValidFare($amount): bool
    {
        return is_numeric($amount) && bccomp((string) $amount, '0', 8) >= 0;
    }

    /**
     * Some AT sources (notably Provider "AM") return fares whose taxes were not
     * priced yet: MisEShare reads "A~<base>~0~0~..." and NetFare is only the
     * base fare. AT's own portal hides these; showing them makes the carrier
     * look far cheaper than it is (e.g. PR AED 5,740 vs the real AED 8,560).
     *
     * MisEShare is "<pax>~<base>~<tax>~<total>~...". A fare is rejected only
     * when it is priced (NetFare > 0) and both per-pax tax and total are zero.
     * LCC all-in fares ("A~1449.00~0~1449.00") carry a total and are kept, as
     * are zero-priced return legs that only reference the onward fare.
     */
    private function isUnpricedTaxFare(array $journey): bool
    {
        $netFare = $journey['NetFare'] ?? null;
        if (!is_numeric($netFare) || bccomp((string) $netFare, '0', 8) <= 0) {
            return false;
        }

        $parts = explode('~', trim((string) ($journey['MisEShare'] ?? '')));
        if (count($parts) < 4 || !is_numeric($parts[1]) || bccomp($parts[1], '0', 8) <= 0) {
            return false;
        }

        $isZero = static fn (string $value): bool => is_numeric($value)
            && bccomp($value, '0', 8) === 0;

        return $isZero($parts[2]) && $isZero($parts[3]);
    }

    private function addDuration(string $dateTime, string $duration): string
    {
        $dt = new DateTime($dateTime);

        preg_match('/(\d+)h\s*(\d+)m/', $duration, $matches);

        $hours = (int) ($matches[1] ?? 0);
        $minutes = (int) ($matches[2] ?? 0);

        $dt->modify("+{$hours} hours +{$minutes} minutes");

        return $dt->format('Y-m-d H:i:s');
    }
    
    /**
     * Detect trip nature based on legs
     */
    private function detectTripNature(array $legs): string
    {
        if (count($legs) === 1) {
            return 'oneway';
        } elseif (count($legs) === 2) {
            // Check if it's a return journey (same cities but reversed)
            $firstOrigin = $legs[0]['from']['iata'] ?? null;
            $firstDestination = $legs[0]['to']['iata'] ?? null;
            $secondOrigin = $legs[1]['from']['iata'] ?? null;
            $secondDestination = $legs[1]['to']['iata'] ?? null;
            
            if ($firstOrigin === $secondDestination && $firstDestination === $secondOrigin) {
                return 'return';
            }
            return 'multicity';
        } else {
            return 'multicity';
        }
    }
}
