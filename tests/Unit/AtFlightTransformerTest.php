<?php

use App\Models\Airline;
use App\Models\Airport;
use App\Transformers\AtFlightTransformer;
use Tests\TestCase;

uses(TestCase::class);

it('classifies multi-city fare type from airport countries', function () {
    $transformer = new AtFlightTransformer();

    $domesticFareType = $transformer->determineFareType([
        'flight_type' => 'multi-city',
        'trips' => [
            ['origin' => ['iata' => 'DEL', 'country' => ['code' => 'IN']], 'destination' => ['iata' => 'BOM', 'country' => ['code' => 'IN']]],
            ['origin' => ['iata' => 'BOM', 'country' => ['code' => 'IN']], 'destination' => ['iata' => 'MAA', 'country' => ['code' => 'IN']]],
        ],
    ]);

    $internationalFareType = $transformer->determineFareType([
        'flight_type' => 'multi-city',
        'trips' => [
            ['origin' => ['iata' => 'LHE', 'country' => ['code' => 'PK']], 'destination' => ['iata' => 'JED', 'country' => ['code' => 'SA']]],
            ['origin' => ['iata' => 'JED', 'country' => ['code' => 'SA']], 'destination' => ['iata' => 'DXB', 'country' => ['code' => 'AE']]],
        ],
    ]);

    expect($domesticFareType)->toBe('DM')
        ->and($internationalFareType)->toBe('IM');
});

it('combines international multi-city trips by AT provider combinability keys', function () {
    $transformer = new AtFlightTransformer();

    $processed = $transformer->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [
            [
                'Journey' => [
                    atJourney(['Index' => 'EY|7', 'ReturnIdentifier' => 3, 'FlightNo' => '101', 'From' => 'LHE', 'To' => 'JED']),
                    atJourney(['Index' => 'EY|8', 'ReturnIdentifier' => 4, 'FlightNo' => '102', 'From' => 'LHE', 'To' => 'JED']),
                ],
            ],
            [
                'Journey' => [
                    atJourney(['Index' => 'EY|7', 'ReturnIdentifier' => 3, 'FlightNo' => '201', 'From' => 'JED', 'To' => 'DXB']),
                    atJourney(['Index' => 'EY|9', 'ReturnIdentifier' => 5, 'FlightNo' => '202', 'From' => 'JED', 'To' => 'DXB']),
                ],
            ],
        ],
    ], [
        'flight_type' => 'multi-city',
        'fare_type' => 'IM',
    ]);

    expect($processed['flights'])->toHaveCount(1);

    $flight = $processed['flights'][0];

    expect($flight['type'])->toBe('multicity')
        ->and($flight['legs'])->toHaveCount(2)
        ->and($flight['legs'][0]['fares'][0]['index'])->toBe('EY|7')
        ->and($flight['legs'][1]['fares'][0]['index'])->toBe('EY|7');
});

it('keeps repeated international multi-city fares under the same physical flight', function () {
    $transformer = new AtFlightTransformer();

    $processed = $transformer->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [
            [
                'Journey' => [
                    atJourney([
                        'Index' => '1G|1',
                        'ReturnIdentifier' => 1,
                        'FlightNo' => '9092',
                        'From' => 'DXB',
                        'To' => 'DEL',
                        'JourneyKey' => 'AI,9092,DXB,ATQ,2026-10-22T04:05:00,2026-10-22T09:50:00,2,,04h 15m ,~AI,1826,ATQ,DEL,2026-10-22T12:20:00,2026-10-22T13:35:00,,2,01h 15m ,',
                        'GrossFare' => 965.0,
                        'NetFare' => 965.0,
                    ]),
                    atJourney([
                        'Index' => '1G|2',
                        'ReturnIdentifier' => 2,
                        'FlightNo' => '9092',
                        'From' => 'DXB',
                        'To' => 'DEL',
                        'JourneyKey' => 'AI,9092,DXB,ATQ,2026-10-22T04:05:00,2026-10-22T09:50:00,2,,04h 15m ,~AI,1826,ATQ,DEL,2026-10-22T12:20:00,2026-10-22T13:35:00,,2,01h 15m ,',
                        'GrossFare' => 985.0,
                        'NetFare' => 985.0,
                    ]),
                ],
            ],
            [
                'Journey' => [
                    atJourney([
                        'Index' => '1G|1',
                        'ReturnIdentifier' => 1,
                        'FlightNo' => '2985',
                        'From' => 'DEL',
                        'To' => 'BOM',
                        'JourneyKey' => 'AI,2985,DEL,BOM,2026-10-29T19:30:00,2026-10-29T21:55:00,3,2,02h 25m ,',
                        'GrossFare' => 360.0,
                        'NetFare' => 360.0,
                    ]),
                    atJourney([
                        'Index' => '1G|2',
                        'ReturnIdentifier' => 2,
                        'FlightNo' => '2985',
                        'From' => 'DEL',
                        'To' => 'BOM',
                        'JourneyKey' => 'AI,2985,DEL,BOM,2026-10-29T19:30:00,2026-10-29T21:55:00,3,2,02h 25m ,',
                        'GrossFare' => 380.0,
                        'NetFare' => 380.0,
                    ]),
                ],
            ],
        ],
    ], [
        'flight_type' => 'multi-city',
        'fare_type' => 'IM',
    ]);

    expect($processed['flights'])->toHaveCount(1);

    $flight = $processed['flights'][0];

    expect($flight['legs'])->toHaveCount(2)
        ->and($flight['legs'][0]['fares'])->toHaveCount(2)
        ->and($flight['legs'][1]['fares'])->toHaveCount(2)
        ->and(array_column($flight['legs'][0]['fares'], 'index'))->toBe(['1G|1', '1G|2'])
        ->and(array_column($flight['legs'][1]['fares'], 'index'))->toBe(['1G|1', '1G|2']);
});

it('keeps every return identifier when round-trip fare keys are identical', function () {
    $transformer = new AtFlightTransformer();

    $processed = $transformer->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [
            [
                'Journey' => [
                    atJourney(['Index' => 'OV|1', 'ReturnIdentifier' => 177]),
                    atJourney(['Index' => 'OV|2', 'ReturnIdentifier' => 465]),
                ],
            ],
            [
                'Journey' => [
                    atJourney([
                        'Index' => 'OV|3',
                        'ReturnIdentifier' => 177,
                        'FlightNo' => '286',
                        'From' => 'JED',
                        'To' => 'KHI',
                        'JourneyKey' => 'OV,286,JED,KHI,2027-01-06T17:00:00,2027-01-07T06:10:00,M,4,10h 10m ,',
                        'GrossFare' => 0,
                        'NetFare' => 0,
                    ]),
                    atJourney([
                        'Index' => 'OV|4',
                        'ReturnIdentifier' => 465,
                        'FlightNo' => '286',
                        'From' => 'JED',
                        'To' => 'KHI',
                        'JourneyKey' => 'OV,286,JED,KHI,2027-01-06T17:00:00,2027-01-07T06:10:00,M,4,10h 10m ,',
                        'GrossFare' => 0,
                        'NetFare' => 0,
                    ]),
                ],
            ],
        ],
    ], ['flight_type' => 'return', 'fare_type' => 'RS']);

    expect($processed['flights'])->toHaveCount(1)
        ->and($processed['flights'][0]['onward']['fares'])->toHaveCount(2)
        ->and($processed['flights'][0]['return']['fares'])->toHaveCount(2)
        ->and(array_column($processed['flights'][0]['onward']['fares'], 'ReturnIdentifier'))
        ->toBe([177, 465]);
});

it('scopes round-trip return identifiers to their fare provider', function () {
    $transformer = new AtFlightTransformer();

    $processed = $transformer->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [
            [
                'Journey' => [
                    atJourney([
                        'Provider' => 'SB',
                        'Index' => 'SB|1',
                        'ReturnIdentifier' => 1,
                        'FlightNo' => '391',
                        'GrossFare' => 1900,
                        'NetFare' => 1900,
                    ]),
                    atJourney([
                        'Provider' => 'FZ',
                        'Index' => 'FZ|1',
                        'ReturnIdentifier' => 1,
                        'FlightNo' => '391',
                        'GrossFare' => 880,
                        'NetFare' => 880,
                    ]),
                ],
            ],
            [
                'Journey' => [
                    atJourney([
                        'Provider' => 'SB',
                        'Index' => 'SB|99',
                        'ReturnIdentifier' => 99,
                        'FlightNo' => '392',
                        'From' => 'JED',
                        'To' => 'LHE',
                        'GrossFare' => 0,
                        'NetFare' => 0,
                    ]),
                    atJourney([
                        'Provider' => 'FZ',
                        'Index' => 'FZ|2',
                        'ReturnIdentifier' => 1,
                        'FlightNo' => '392',
                        'From' => 'JED',
                        'To' => 'LHE',
                        'GrossFare' => 885,
                        'NetFare' => 885,
                    ]),
                    atJourney([
                        'Provider' => 'SB',
                        'Index' => 'SB|1',
                        'ReturnIdentifier' => 1,
                        'FlightNo' => '356',
                        'From' => 'JED',
                        'To' => 'LHE',
                        'GrossFare' => 0,
                        'NetFare' => 0,
                    ]),
                ],
            ],
        ],
    ], ['flight_type' => 'return', 'fare_type' => 'RS']);

    expect($processed['flights'])->toHaveCount(2);

    $byReturnFlight = collect($processed['flights'])->keyBy(
        fn (array $flight): string => $flight['return']['flight']['FlightNo'],
    );

    expect(array_column($byReturnFlight['392']['onward']['fares'], 'Provider'))->toBe(['FZ'])
        ->and(array_column($byReturnFlight['392']['return']['fares'], 'Provider'))->toBe(['FZ'])
        ->and(array_column($byReturnFlight['356']['onward']['fares'], 'Provider'))->toBe(['SB'])
        ->and(array_column($byReturnFlight['356']['return']['fares'], 'Provider'))->toBe(['SB']);
});

it('pairs return fares with different validating carriers when provider and return identifier match', function () {
    $processed = (new AtFlightTransformer())->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [
            ['Journey' => [atJourney(['Provider' => 'EY', 'VAC' => 'PK', 'ReturnIdentifier' => 1, 'NetFare' => 8310])]],
            ['Journey' => [atJourney(['Provider' => 'EY', 'VAC' => 'EY', 'ReturnIdentifier' => 1, 'FlightNo' => '201', 'From' => 'JED', 'To' => 'MUX', 'NetFare' => 0])]],
        ],
    ], ['flight_type' => 'return']);

    expect($processed['flights'])->toHaveCount(1)
        ->and($processed['flights'][0]['onward']['flight']['VAC'])->toBe('PK')
        ->and($processed['flights'][0]['return']['flight']['VAC'])->toBe('EY');
});

it('rejects non-positive return identifiers and fares without a provider', function () {
    $transformer = new AtFlightTransformer();

    $processPair = fn (array $onwardOverrides, array $returnOverrides): array =>
        $transformer->atFlightProcessor([
            'CurrencyCode' => 'AED',
            'Trips' => [
                ['Journey' => [atJourney($onwardOverrides)]],
                ['Journey' => [atJourney(array_merge([
                    'FlightNo' => '201',
                    'From' => 'JED',
                    'To' => 'LHE',
                ], $returnOverrides))]],
            ],
        ], ['flight_type' => 'return', 'fare_type' => 'RS']);

    $zeroIdentifier = $processPair(
        ['Provider' => 'FZ', 'Index' => 'FZ|0', 'ReturnIdentifier' => 0],
        ['Provider' => 'FZ', 'Index' => 'FZ|0', 'ReturnIdentifier' => 0],
    );
    $missingProvider = $processPair(
        ['Provider' => null, 'Index' => 'FZ|1', 'ReturnIdentifier' => 1],
        ['Provider' => null, 'Index' => 'FZ|2', 'ReturnIdentifier' => 1],
    );

    expect($zeroIdentifier['flights'])->toBe([])
        ->and($missingProvider['flights'])->toBe([]);
});

it('drops round-trip fares whose taxes AT has not priced yet', function () {
    $returnLeg = fn (array $overrides): array => atJourney(array_merge([
        'FlightNo' => '658', 'From' => 'MNL', 'To' => 'DXB', 'NetFare' => 0, 'GrossFare' => 0,
        'JourneyKey' => 'PR,658,MNL,DXB,2027-01-18T13:30:00,2027-01-18T18:45:00,1,1,09h 15m ,',
    ], $overrides));
    $onwardKey = 'PR,659,DXB,MNL,2026-12-13T20:25:00,2026-12-14T08:40:00,1,1,08h 15m ,';

    // Real values from the DXB-MNL 2 ADT search: AM sends base only (2 x 2870).
    $processed = (new AtFlightTransformer())->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [
            ['Journey' => [
                atJourney(['Provider' => 'AM', 'Index' => 'AM|1', 'ReturnIdentifier' => 1, 'VAC' => 'PR', 'FlightNo' => '659',
                    'JourneyKey' => $onwardKey, 'FBC' => 'QFRFAE', 'NetFare' => 5740, 'GrossFare' => 5740,
                    'MisEShare' => 'A~2870.0~0~0~2 Pc~~~0~0']),
                atJourney(['Provider' => '1G', 'Index' => '1G|176', 'ReturnIdentifier' => 176, 'VAC' => 'PR', 'FlightNo' => '659',
                    'JourneyKey' => $onwardKey, 'FBC' => 'QFRFAE', 'NetFare' => 8560, 'GrossFare' => 8560,
                    'MisEShare' => 'A~2660~1620~0~2 Pc~~~0~0']),
            ]],
            ['Journey' => [
                $returnLeg(['Provider' => 'AM', 'Index' => 'AM|1', 'ReturnIdentifier' => 1, 'VAC' => 'PR', 'MisEShare' => 'A~0~0~0~2 Pc~~~0~0']),
                $returnLeg(['Provider' => '1G', 'Index' => '1G|176', 'ReturnIdentifier' => 176, 'VAC' => 'PR', 'MisEShare' => 'A~0~0~0~2 Pc~~~0~0']),
            ]],
        ],
    ], ['flight_type' => 'return', 'fare_type' => 'RS']);

    expect($processed['flights'])->toHaveCount(1)
        ->and(array_column($processed['flights'][0]['onward']['fares'], 'NetFare'))->toBe([8560])
        ->and(array_column($processed['flights'][0]['return']['fares'], 'Provider'))->toBe(['1G']);
});

it('keeps all-in LCC fares that report zero tax but a per-passenger total', function () {
    $processed = (new AtFlightTransformer())->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [[
            'Journey' => [atJourney(['Provider' => 'TF', 'NetFare' => 2898, 'GrossFare' => 2898,
                'MisEShare' => 'A~1449.00~0~1449.00~~~~0~0'])],
        ]],
    ], ['flight_type' => 'one-way', 'fare_type' => 'OW']);

    expect($processed['flights'])->toHaveCount(1);
});

it('keeps one-way fares supplied by a provider different from the validating carrier', function () {
    $transformer = new AtFlightTransformer();

    $processed = $transformer->atFlightProcessor([
        'CurrencyCode' => 'AED',
        'Trips' => [[
            'Journey' => [
                atJourney(['Provider' => 'FZ', 'VAC' => 'FZ', 'MAC' => 'EK', 'OAC' => 'FZ', 'NetFare' => 880]),
                atJourney(['Provider' => 'FZ', 'VAC' => 'FZ', 'MAC' => 'FZ', 'OAC' => 'EK', 'NetFare' => 920]),
                atJourney(['Provider' => 'SB', 'VAC' => 'FZ', 'MAC' => 'EK', 'OAC' => 'FZ', 'NetFare' => 1900]),
            ],
        ]],
    ], ['flight_type' => 'one-way', 'fare_type' => 'OW']);

    expect($processed['flights'])->toHaveCount(2)
        ->and($processed['flights'][0]['legs']['fares'])->toHaveCount(2)
        ->and(array_column($processed['flights'][0]['legs']['fares'], 'Provider'))->toBe(['FZ', 'FZ'])
        ->and($processed['flights'][1]['legs']['fares'])->toHaveCount(1)
        ->and(array_column($processed['flights'][1]['legs']['fares'], 'Provider'))->toBe(['SB']);
});

it('keeps a supplier-reported technical stop when the JourneyKey has one segment', function () {
    $transformer = new AtFlightTransformer();
    $reflection = new ReflectionClass($transformer);

    $airportCache = $reflection->getProperty('airportsByIata');
    $airportCache->setValue($transformer, [
        'CEB' => new Airport(['iata_code' => 'CEB']),
        'DXB' => new Airport(['iata_code' => 'DXB']),
    ]);
    $airlineCache = $reflection->getProperty('airlinesByIataCache');
    $airlineCache->setValue($transformer, ['EK' => collect()]);

    $results = $transformer->fromAT([
        'CurrencyCode' => 'AED',
        'Trips' => [[
            'Journey' => [atJourney([
                'Provider' => 'EK',
                'VAC' => 'EK',
                'MAC' => 'EK',
                'OAC' => 'EK',
                'From' => 'CEB',
                'To' => 'DXB',
                'Hops' => 1,
                'Connections' => [[
                    'Airport' => 'CRK',
                    'Duration' => '01h 30m ',
                ]],
                'JourneyKey' => 'EK,338,CEB,DXB,2026-12-19T17:00:00,2026-12-20T01:10:00,2,3,12h 10m ,',
            ])],
        ]],
    ], ['flight_type' => 'one-way', 'currency_code' => 'AED']);

    $leg = $results[0]['leg']['flights'][0];

    expect($leg['has_layovers'])->toBeTrue()
        ->and($leg['layovers_count'])->toBe(1)
        ->and($leg['change_of_plane'])->toBeFalse();
});

it('uses AT airline names to distinguish airlines that share an IATA code', function () {
    $transformer = new AtFlightTransformer();
    $reflection = new ReflectionClass($transformer);
    $airlineCache = $reflection->getProperty('airlinesByIataCache');
    $airlineCache->setValue($transformer, [
        'TR' => collect([
            new Airline(['iata_code' => 'TR', 'name' => 'Scoot', 'logo_url' => 'https://example.test/scoot.png']),
            new Airline(['iata_code' => 'TR', 'name' => 'Tigerair', 'logo_url' => 'https://example.test/tigerair.png']),
        ]),
        'OD' => collect([
            new Airline(['iata_code' => 'OD', 'name' => 'Batik Air', 'logo_url' => 'https://example.test/batik.png']),
            new Airline(['iata_code' => 'OD', 'name' => 'Malindo Air', 'logo_url' => 'https://example.test/malindo.png']),
        ]),
    ]);

    $buildCarrier = $reflection->getMethod('buildCarrier');

    expect($buildCarrier->invoke($transformer, 'TR', 'Scoot'))->toMatchArray([
        'iata' => 'TR',
        'name' => 'Scoot',
        'logo' => 'https://example.test/scoot.png',
    ])
        ->and($buildCarrier->invoke($transformer, 'TR', 'Tigerair'))->toMatchArray([
            'iata' => 'TR',
            'name' => 'Tigerair',
            'logo' => 'https://example.test/tigerair.png',
        ])
        ->and($buildCarrier->invoke($transformer, 'OD', 'Batik Air Malaysia'))->toMatchArray([
            'iata' => 'OD',
            'name' => 'Batik Air',
            'logo' => 'https://example.test/batik.png',
        ])
        ->and($buildCarrier->invoke($transformer, 'OD', 'Malindo Air'))->toMatchArray([
            'iata' => 'OD',
            'name' => 'Malindo Air',
            'logo' => 'https://example.test/malindo.png',
        ]);
});

it('uses the database name for a carrier even when AT supplies a validating-carrier name', function () {
    $transformer = new AtFlightTransformer();
    $reflection = new ReflectionClass($transformer);
    $airlineCache = $reflection->getProperty('airlinesByIataCache');
    $airlineCache->setValue($transformer, [
        'FZ' => collect([
            new Airline([
                'iata_code' => 'FZ',
                'name' => 'flydubai',
                'logo_url' => 'https://example.test/flydubai.png',
            ]),
        ]),
    ]);

    $buildCarrier = $reflection->getMethod('buildCarrier');

    expect($buildCarrier->invoke($transformer, 'FZ', 'APG AIRLINES'))->toMatchArray([
        'iata' => 'FZ',
        'name' => 'flydubai',
        'logo' => 'https://example.test/flydubai.png',
    ]);
});

function atJourney(array $overrides = []): array
{
    return array_merge([
        'Provider' => 'EY',
        'ReturnIdentifier' => 3,
        'VAC' => 'EY',
        'MAC' => 'EY',
        'OAC' => 'EY',
        'Index' => 'EY|7',
        'FlightNo' => '101',
        'From' => 'LHE',
        'To' => 'JED',
        'JourneyKey' => 'EY,101,LHE,JED,2026-12-11T04:15:00,2026-12-11T10:40:00,M,1,06h 25m ,',
        'FareClass' => 'EV',
        'RBD' => 'M',
        'FBC' => 'MN900V6R',
        'FCType' => 'ECONOMY VALUE',
        'FCGroup' => 'NDC',
        'GrossFare' => 2275.0,
        'NetFare' => 2255.3,
        'TrendFare' => 2275.0,
        'Refundable' => 'N',
        'Hold' => true,
        'HoldInfo' => 'E|01:00|0|SD|EE',
        'Inclusions' => ['Baggage' => '25 Kg', 'Meals' => '', 'PieceDescription' => '', 'Seat' => null],
    ], $overrides);
}
