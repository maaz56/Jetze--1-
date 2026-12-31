<?php

use App\Models\Promotion;
use App\Services\CommercialPricingService;
use App\Services\CurrencyConversionService;
use App\Services\PromotionService;
use App\Services\SegmentMarginService;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Facade;

/*
 * Runs against a throwaway in-memory SQLite database. The project's full
 * migration chain cannot run on SQLite, so only the tables used here are built.
 */
beforeEach(function () {
    $container = new Container();
    Container::setInstance($container);

    $capsule = new Capsule($container);
    $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $capsule->setAsGlobal();
    $capsule->bootEloquent();

    $container->instance('db', $capsule->getDatabaseManager());
    $container->instance('db.schema', $capsule->schema());
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($container);

    $capsule->schema()->create('promotions', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->boolean('is_active')->default(true);
        $table->string('sale_channel');
        $table->unsignedBigInteger('airline_id')->nullable();
        $table->string('reservation_type')->default('ALL-SECTORS');
        $table->string('price_option')->default('markup');
        $table->string('commission_type')->default('amount');
        $table->decimal('commission_value', 10, 2)->default(0);
        $table->char('value_currency', 3)->default('AED');
        $table->date('travel_start_date')->nullable();
        $table->date('travel_end_date')->nullable();
        $table->date('ticketing_start_date')->nullable();
        $table->date('ticketing_end_date')->nullable();
        $table->timestamps();
    });
    $capsule->schema()->create('airlines', function (Blueprint $table) {
        $table->id();
        $table->string('iata_code');
    });
    $capsule->schema()->create('airports', function (Blueprint $table) {
        $table->id();
        $table->string('iata_code');
        $table->string('iata_country_code')->nullable();
    });
    $capsule->schema()->create('currencies', function (Blueprint $table) {
        $table->id();
        $table->string('code', 3);
        $table->string('exchange_rate'); // string, as MySQL returns decimals
        $table->unsignedTinyInteger('decimal_places')->default(2);
    });
    // Rates are "1 unit = X AED".
    Capsule::table('currencies')->insert([
        ['code' => 'PKR', 'exchange_rate' => '0.01300000'],
        ['code' => 'USD', 'exchange_rate' => '3.67250000'],
    ]);
});

afterEach(function () {
    Model::unsetConnectionResolver();
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication(null);
    Container::setInstance(null);
});

function geoTargetingMigration(): object
{
    return require __DIR__ . '/../../database/migrations/2026_12_31_000002_add_sector_and_region_to_promotions_table.php';
}


it('keeps an existing promotion untargeted after the geo targeting migration', function () {
    Capsule::table('promotions')->insert(['title' => 'Old rule', 'sale_channel' => 'AT']);

    geoTargetingMigration()->up();
    $promotion = Promotion::query()->sole();

    expect($promotion->promotion_type)->toBe('all')
        ->and($promotion->departure_type)->toBe('all')
        ->and($promotion->arrival_type)->toBe('all')
        ->and($promotion->departure_airports)->toBeNull()
        ->and($promotion->departure_countries)->toBeNull()
        ->and($promotion->arrival_airports)->toBeNull()
        ->and($promotion->arrival_countries)->toBeNull();
});

it('round-trips sector targeting lists as arrays', function () {
    geoTargetingMigration()->up();

    $id = Promotion::query()->create([
        'title' => 'LHE to Gulf',
        'sale_channel' => 'AT',
        'promotion_type' => 'sector',
        'departure_type' => 'airports',
        'departure_airports' => ['LHE', 'ISB'],
        'arrival_type' => 'countries',
        'arrival_countries' => ['AE', 'SA'],
    ])->id;
    $promotion = Promotion::query()->findOrFail($id);

    expect($promotion->departure_airports)->toBe(['LHE', 'ISB'])
        ->and($promotion->arrival_countries)->toBe(['AE', 'SA']);
});

it('defaults a new promotion instance to untargeted', function () {
    $promotion = new Promotion();

    expect($promotion->promotion_type)->toBe('all')
        ->and($promotion->departure_type)->toBe('all')
        ->and($promotion->arrival_type)->toBe('all');
});

it('removes only the geo targeting columns on rollback', function () {
    geoTargetingMigration()->up();
    geoTargetingMigration()->down();

    expect(Capsule::schema()->hasColumn('promotions', 'promotion_type'))->toBeFalse()
        ->and(Capsule::schema()->hasColumn('promotions', 'arrival_countries'))->toBeFalse()
        ->and(Capsule::schema()->hasColumn('promotions', 'airline_id'))->toBeTrue();
});

function geoAirport(string $iata, ?string $country = null): array
{
    return ['iata' => $iata, 'country' => ['code' => $country]];
}

/** LHE -> AUH -> DXB outbound, DXB -> LHE inbound, one fare on each leg. */
function geoRoundTrip(): array
{
    return ['leg' => ['flights' => [
        [
            'ref_id' => 'outbound',
            'from' => geoAirport('LHE', 'PK'),
            'to' => geoAirport('DXB', 'AE'),
            'segments' => [
                ['from' => geoAirport('LHE', 'PK'), 'to' => geoAirport('AUH', 'AE')],
                ['from' => geoAirport('AUH', 'AE'), 'to' => geoAirport('DXB', 'AE')],
            ],
            'fares' => [['ref_id' => 'out-fare']],
        ],
        [
            'ref_id' => 'inbound',
            'from' => geoAirport('DXB', 'AE'),
            'to' => geoAirport('LHE', 'PK'),
            'segments' => [['from' => geoAirport('DXB', 'AE'), 'to' => geoAirport('LHE', 'PK')]],
            'fares' => [['ref_id' => 'in-fare']],
        ],
    ]]];
}

function geoPromotionService(): PromotionService
{
    return new PromotionService(Mockery::mock(CurrencyConversionService::class));
}

function geoFlightContext(array $flight): array
{
    return (new ReflectionMethod(PromotionService::class, 'buildFlightContext'))
        ->invoke(geoPromotionService(), $flight, [], ['AT']);
}

const GEO_OUTBOUND_ROUTE = [
    'origin_airport' => 'LHE',
    'destination_airport' => 'DXB',
    'origin_country' => 'PK',
    'destination_country' => 'AE',
];

it('matches a return-leg fare against that leg\'s own route', function () {
    geoTargetingMigration()->up();
    Promotion::query()->create(['title' => 'Any route', 'sale_channel' => 'AT']);

    $rule = geoPromotionService()->commercialRuleForItinerary(['identifier' => 'AT'], geoRoundTrip(), ['in-fare']);

    expect($rule['snapshot']['matched_context'])->toMatchArray([
        'origin_airport' => 'DXB',
        'destination_airport' => 'LHE',
        'origin_country' => 'AE',
        'destination_country' => 'PK',
        'reservation_type' => 'SOTO',
    ]);
});

it('records the targeting of the matched rule in its audit snapshot', function () {
    geoTargetingMigration()->up();
    Promotion::query()->create([
        'title' => 'LHE to DXB',
        'sale_channel' => 'AT',
        'promotion_type' => 'sector',
        'departure_type' => 'airports',
        'departure_airports' => ['LHE'],
        'arrival_type' => 'airports',
        'arrival_airports' => ['DXB'],
    ]);

    $rule = geoPromotionService()->commercialRuleForItinerary(['identifier' => 'AT'], geoRoundTrip());

    expect($rule['snapshot'])->toMatchArray([
        'promotion_type' => 'sector',
        'departure_type' => 'airports',
        'departure_airports' => ['LHE'],
        'departure_countries' => null,
        'arrival_type' => 'airports',
        'arrival_airports' => ['DXB'],
        'arrival_countries' => null,
    ]);
});

it('takes the route ends from the segments and ignores the connecting airport', function () {
    $flight = geoRoundTrip()['leg']['flights'][0];
    unset($flight['from'], $flight['to']);

    expect(geoFlightContext($flight))->toMatchArray(GEO_OUTBOUND_ROUTE);
});

it('looks up a country the provider did not send from the airports table', function () {
    Capsule::table('airports')->insert([
        ['iata_code' => 'LHE', 'iata_country_code' => 'pk'],
        ['iata_code' => 'DXB', 'iata_country_code' => 'AE'],
    ]);

    $context = geoFlightContext(['from' => ['iata' => 'lhe'], 'to' => ['iata' => 'DXB']]);

    expect($context)->toMatchArray(GEO_OUTBOUND_ROUTE);
});

it('leaves the country blank for an airport it does not know', function () {
    $context = geoFlightContext(['from' => ['iata' => 'ZZZ']]);

    expect($context)->toMatchArray([
        'origin_airport' => 'ZZZ',
        'origin_country' => '',
        'destination_airport' => '',
        'destination_country' => '',
    ]);
});

/** Store one rule and report whether it matches the LHE -> DXB round trip. */
function geoRuleMatches(array $targeting): bool
{
    geoTargetingMigration()->up();
    Promotion::query()->create(['title' => 'Route rule', 'sale_channel' => 'AT'] + $targeting);

    return geoPromotionService()->commercialRuleForItinerary(['identifier' => 'AT'], geoRoundTrip()) !== null;
}

dataset('route rules', [
    'departure and arrival airport' => [['promotion_type' => 'sector', 'departure_airports' => ['LHE'], 'arrival_airports' => ['DXB']], true],
    'departure airport only' => [['promotion_type' => 'sector', 'departure_airports' => ['lhe']], true],
    'other departure airport' => [['promotion_type' => 'sector', 'departure_airports' => ['KHI']], false],
    'right departure, wrong arrival' => [['promotion_type' => 'sector', 'departure_airports' => ['LHE'], 'arrival_airports' => ['JED']], false],
    'connecting airport is not the destination' => [['promotion_type' => 'sector', 'arrival_airports' => ['AUH']], false],
    'return direction does not match' => [['promotion_type' => 'sector', 'departure_airports' => ['DXB'], 'arrival_airports' => ['LHE']], false],
    'airport misses but country matches' => [['promotion_type' => 'sector', 'departure_airports' => ['KHI'], 'departure_countries' => ['PK']], true],
    'countries in region mode' => [['promotion_type' => 'region', 'departure_countries' => ['PK'], 'arrival_countries' => ['AE']], true],
    'other arrival country' => [['promotion_type' => 'region', 'arrival_countries' => ['SA']], false],
    'region mode ignores airport lists' => [['promotion_type' => 'region', 'departure_airports' => ['KHI'], 'departure_countries' => ['PK']], true],
    'all sectors ignores every list' => [['promotion_type' => 'all', 'departure_airports' => ['KHI'], 'arrival_countries' => ['SA']], true],
]);

it('matches a promotion by the route of the trip', function (array $targeting, bool $expected) {
    expect(geoRuleMatches($targeting))->toBe($expected);
})->with('route rules');

/** Resolve the rules against one AT flight on airline 7, LHE -> DXB, and return the winner's title. */
function geoWinner(array ...$rules): ?string
{
    geoTargetingMigration()->up();
    Capsule::table('airlines')->insert(['id' => 7, 'iata_code' => 'PK']);
    foreach ($rules as $rule) {
        Promotion::query()->create($rule + ['sale_channel' => 'AT']);
    }
    $itinerary = geoRoundTrip();
    $itinerary['leg']['flights'][0]['marketing_carrier'] = ['iata' => 'PK'];

    return geoPromotionService()->commercialRuleForItinerary(['identifier' => 'AT'], $itinerary, ['out-fare'])['title'] ?? null;
}

const GEO_AIRPORT_RULE = ['title' => 'airports', 'promotion_type' => 'sector', 'departure_airports' => ['LHE'], 'arrival_airports' => ['DXB']];
const GEO_COUNTRY_RULE = ['title' => 'countries', 'promotion_type' => 'region', 'departure_countries' => ['PK'], 'arrival_countries' => ['AE']];

it('prefers a route rule over an airline-wide rule', function () {
    expect(geoWinner(GEO_COUNTRY_RULE, ['title' => 'airline', 'airline_id' => 7]))->toBe('countries');
});

it('prefers an airport rule over a country rule', function () {
    expect(geoWinner(GEO_AIRPORT_RULE, GEO_COUNTRY_RULE))->toBe('airports');
});

it('uses the airline to break a tie between equally precise route rules', function () {
    expect(geoWinner(['airline_id' => 7, 'title' => 'airline route'] + GEO_AIRPORT_RULE, GEO_AIRPORT_RULE))
        ->toBe('airline route');
});

it('adds the airport and country weights together', function () {
    $both = ['title' => 'both', 'departure_countries' => ['PK'], 'arrival_countries' => ['AE']] + GEO_AIRPORT_RULE;

    expect(geoWinner($both, GEO_AIRPORT_RULE))->toBe('both');
});

it('lets an airline rule with a travel window outrank a country route rule', function () {
    $airline = ['title' => 'airline', 'airline_id' => 7, 'travel_end_date' => '2099-12-31'];
    $itineraryRule = GEO_COUNTRY_RULE;
    geoTargetingMigration()->up();
    Capsule::table('airlines')->insert(['id' => 7, 'iata_code' => 'PK']);
    foreach ([$airline, $itineraryRule] as $rule) {
        Promotion::query()->create($rule + ['sale_channel' => 'AT']);
    }
    $trip = geoRoundTrip();
    $trip['leg']['flights'][0]['marketing_carrier'] = ['iata' => 'PK'];
    $trip['leg']['flights'][0]['departure_at'] = '2027-01-10T10:00:00';
    $trip['leg']['flights'][0]['arrival_at'] = '2027-01-10T14:00:00';
    $trip['leg']['flights'][0]['segments'] = [];

    $winner = geoPromotionService()->commercialRuleForItinerary(['identifier' => 'AT'], $trip, ['out-fare']);

    expect($winner['title'])->toBe('airline');
});

/** The round trip with a PKR 100,000 fare for two passengers on each leg, shown in USD. */
function geoMoneyTrip(): array
{
    $trip = geoRoundTrip() + ['provider' => ['identifier' => 'AT'], 'displayCurrencyCode' => 'USD'];

    foreach ($trip['leg']['flights'] as &$flight) {
        $flight['fares'][0] += [
            'passenger_counts' => ['ADT' => 2],
            'provider_booking_money' => ['amount' => '100000', 'currency' => 'PKR'],
        ];
    }

    return $trip;
}

function geoPricing(): CommercialPricingService
{
    $currency = new CurrencyConversionService();
    $margins = Mockery::mock(SegmentMarginService::class);
    $margins->shouldReceive('commercialRuleForItinerary')->andReturnNull();

    return new CommercialPricingService($currency, $margins, new PromotionService($currency));
}

/** Create a flat AED 50 per passenger discount unless overridden, then quote the given fares. */
function geoQuote(array $rule, array $fares = ['out-fare'], string $net = '100000'): array
{
    geoTargetingMigration()->up();
    Promotion::query()->create($rule + [
        'title' => 'Money rule', 'sale_channel' => 'AT', 'price_option' => 'discount',
        'commission_type' => 'amount', 'commission_value' => 50,
    ]);

    return geoPricing()->quoteTotals(geoMoneyTrip(), $fares, $net, $net, 'PKR', 'USD');
}

dataset('money rules', [
    'flat discount' => [['price_option' => 'discount', 'commission_type' => 'amount', 'commission_value' => 50], '1200.00', '326.75'],
    'flat markup' => [['price_option' => 'markup', 'commission_type' => 'amount', 'commission_value' => 50], '1400.00', '381.21'],
    'percentage discount' => [['price_option' => 'discount', 'commission_type' => 'percentage', 'commission_value' => 10], '1170.00', '318.58'],
    'percentage markup' => [['price_option' => 'markup', 'commission_type' => 'percentage', 'commission_value' => 10], '1430.00', '389.38'],
]);

it('prices a route rule exactly like the same rule without a route', function (array $value, string $aed, string $usd) {
    $routed = geoQuote($value + GEO_AIRPORT_RULE);
    Promotion::query()->delete();
    Promotion::query()->create($value + ['title' => 'Plain', 'sale_channel' => 'AT']);
    $plain = geoPricing()->quoteTotals(geoMoneyTrip(), ['out-fare'], '100000', '100000', 'PKR', 'USD');

    foreach ([$routed, $plain] as $quote) {
        expect($quote['selling_base_money'])->toMatchArray(['amount' => $aed, 'currency' => 'AED'])
            ->and($quote['selling_display_money'])->toMatchArray(['amount' => $usd, 'currency' => 'USD'])
            ->and($quote['provider_cost_base_money']['amount'])->toBe('1300.00');
    }
})->with('money rules');

it('leaves the price alone when the route does not match', function () {
    $quote = geoQuote(['promotion_type' => 'sector', 'departure_airports' => ['KHI']]);

    expect($quote['selling_base_money']['amount'])->toBe('1300.00')
        ->and($quote['adjustments'])->toBe([]);
});

it('applies a flat discount once on every matching leg', function (array $rule, string $aed) {
    $quote = geoQuote($rule, ['out-fare', 'in-fare'], '200000');

    expect($quote['selling_base_money']['amount'])->toBe($aed);
})->with([
    'outbound route only' => [GEO_AIRPORT_RULE, '2500.00'],
    'every leg' => [[], '2400.00'],
]);

it('splits a freshly repriced total across legs before applying each leg\'s percentage', function () {
    geoTargetingMigration()->up();
    foreach ([['LHE', 'DXB', 10], ['DXB', 'LHE', 20]] as [$from, $to, $percent]) {
        Promotion::query()->create([
            'title' => "$from-$to", 'sale_channel' => 'AT', 'price_option' => 'discount',
            'commission_type' => 'percentage', 'commission_value' => $percent,
            'promotion_type' => 'sector', 'departure_airports' => [$from], 'arrival_airports' => [$to],
        ]);
    }

    // Search fares were 100,000 each; the provider now asks 220,000 = AED 2860.
    $quote = geoPricing()->quoteTotals(geoMoneyTrip(), ['out-fare', 'in-fare'], '220000', '220000', 'PKR', 'USD');

    expect($quote['selling_base_money']['amount'])->toBe('2431.00')
        ->and(array_column($quote['adjustments'], 'signed_aed_amount'))->toBe(['-143.00', '-286.00'])
        ->and(array_column($quote['adjustments'], 'fare_reference'))->toBe(['out-fare', 'in-fare'])
        ->and(array_column($quote['adjustments'], 'application_order'))->toBe([1, 2]);
});

it('shows search prices that add up to the locked quote', function () {
    $quote = geoQuote([], ['out-fare', 'in-fare'], '200000');
    $search = geoPricing()->applyToProviderFlights([geoMoneyTrip()]);
    $legs = array_map(
        fn (array $flight): string => $flight['fares'][0]['selling_base_money']['amount'],
        $search[0]['leg']['flights'],
    );

    expect($legs)->toBe(['1200.00', '1200.00'])
        ->and($quote['selling_base_money']['amount'])->toBe('2400.00');
});

it('prices a combined return fare leg by leg', function () {
    geoTargetingMigration()->up();
    Promotion::query()->create([
        'title' => 'Every leg', 'sale_channel' => 'AT', 'price_option' => 'discount', 'commission_value' => 50,
    ]);
    $trip = geoMoneyTrip();
    $trip['leg']['fare_combinations'] = [['fare_references' => ['out-fare', 'in-fare']]];

    $search = geoPricing()->applyToProviderFlights([$trip]);

    expect($search[0]['leg']['fare_combinations'][0]['combined_base_money']['amount'])->toBe('2400.00');
});

it('converts a flat AED discount into the fare currency on the per-leg search path', function (array $departure, float $expected) {
    geoTargetingMigration()->up();
    Promotion::query()->create([
        'title' => 'Money rule', 'sale_channel' => 'AT', 'price_option' => 'discount', 'commission_value' => 50,
        'promotion_type' => 'sector', 'departure_airports' => $departure,
    ]);
    $trip = geoRoundTrip() + ['provider' => ['identifier' => 'AT']];
    $trip['leg']['flights'][0]['fares'][0] += [
        'base_price' => 100000, 'currency' => ['code' => 'PKR'], 'passenger_counts' => ['ADT' => 2],
    ];

    $result = (new PromotionService(new CurrencyConversionService()))->applyPromotions([$trip]);

    expect((float) $result[0]['leg']['flights'][0]['fares'][0]['base_price'])->toBe($expected);
})->with([
    'matching route' => [['LHE'], 92307.7],
    'other route' => [['KHI'], 100000.0],
]);

it('classifies each flight the way Dreamscape does', function (string $flightNumber, string $expected) {
    $flight = geoRoundTrip()['leg']['flights'][1];
    $flight['marketing_carrier'] = ['iata' => 'EK'];
    $flight['segments'][0] += ['operating_carrier' => ['iata' => 'FZ'], 'flight_number' => $flightNumber];

    expect(geoFlightContext($flight)['reservation_type'])->toBe($expected);
})->with([
    'four digit number on another operator is a code share' => ['EK2030', 'CODE-SHARE'],
    'other number on another operator is interline' => ['EK615', 'INTERLINE'],
]);
