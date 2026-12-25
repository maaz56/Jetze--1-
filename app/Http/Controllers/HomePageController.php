<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\CmsController;
use App\Models\PopularRoute;
use App\Support\PublicContent;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class HomePageController extends Controller
{
    public function __invoke(CmsController $cms): View
    {
        // Same data the Vue page used, taken from the public API method
        $popular = collect($cms->getPublicPopularRoutes(new Request(['limit' => 50]))->getData(true)['data'] ?? []);
        $routes = $this->routes($popular);

        [$featured, $others] = $this->destinations($routes, $popular);

        return view('public.home', [
            'seo' => [
                'title' => 'Cheap flight, Best rate hotel booking and holidays trip',
                'description' => 'Better fares, more choices and unforgettable journeys. Book flights, hotels and holidays with Jetze, all in one place.',
                'canonical' => url('/'),
            ],
            'offers' => $this->offers($popular),
            'airlines' => config('home.airlines'),
            'destinations' => $featured,
            'otherRoutes' => $others,
        ]);
    }

    /** Admin routes first, then the built-in list, without repeating an airport pair. */
    private function routes(Collection $popular): Collection
    {
        $admin = $popular->map(fn (array $r) => [
            'from' => $r['from']['iata'],
            'fromCity' => $r['from']['city'] ?: $r['from']['iata'],
            'to' => $r['to']['iata'],
            'toCity' => $r['destination_name'] ?: ($r['to']['city'] ?: $r['to']['iata']),
            'link' => '/flights/' . $r['slug'],
        ]);

        // These have no page of their own yet, so they open a search
        $builtIn = collect(config('home.routes'))->map(fn (array $r) => [
            'from' => $r[0],
            'fromCity' => $r[1],
            'to' => $r[2],
            'toCity' => $r[3],
            'link' => '/flight/search?' . http_build_query([
                'origin' => $r[0],
                'destination' => $r[2],
                'departure_date' => now()->addDays(3)->toDateString(),
                'flightType' => 'one-way',
                'cabin_class' => 'Y',
                'adults' => 1,
            ]),
        ]);

        return $admin->concat($builtIn)->unique(fn (array $r) => $r['from'] . $r['to'])->values();
    }

    /** One card per destination (busiest first); the rest become a plain list. */
    private function destinations(Collection $routes, Collection $popular): array
    {
        $photos = collect(config('home.destination_photos'))
            ->map(fn (string $id) => PublicContent::photo($id, 600))
            ->merge($popular->filter(fn ($r) => !empty($r['image']['url']))->mapWithKeys(
                fn ($r) => [$r['to']['iata'] => $r['image']['url']]
            ));

        $groups = $routes->groupBy('to')->map(fn (Collection $group, string $code) => [
            'code' => $code,
            'city' => $group->first()['toCity'],
            'image' => $photos->get($code),
            'routes' => $group->values(),
        ])->sortByDesc(fn (array $d) => $d['routes']->count())->values();

        $featured = $groups->whereNotNull('image')->take(8)->values();
        $others = $groups->whereNotIn('code', $featured->pluck('code'))->pluck('routes')->flatten(1)->values();

        return [$featured, $others];
    }

    /** Flight routes interleaved with the hotel and holiday offers. */
    private function offers(Collection $popular): Collection
    {
        $flights = $popular->map(fn (array $r) => [
            'category' => 'Flights',
            'title' => ($r['from']['city'] ?: $r['from']['iata']) . ' to ' . ($r['destination_name'] ?: $r['to']['iata'])
                . " ({$r['from']['iata']} ✈ {$r['to']['iata']})",
            'description' => ($r['journey_type'] === 'round' ? 'Round trip' : 'One way')
                . ' (' . ucfirst($r['travel_class'] ?: 'economy') . ')'
                . (!empty($r['airline']['name']) ? ' · ' . $r['airline']['name'] : ''),
            'image' => $r['image']['url'] ?? PublicContent::photo('photo-1436491865332-7a61a109cc05'),
            'link' => '/flights/' . $r['slug'],
            'routeId' => $r['id'],
            'price' => PublicContent::money($r['price'] ?? null),
        ]);

        $others = collect(config('home.offers'))->map(fn (array $o) => [
            'category' => $o[0],
            'title' => $o[1],
            'description' => $o[2],
            'image' => PublicContent::photo($o[3]),
            'link' => $o[4],
            'routeId' => null,
            'price' => '',
        ]);

        return collect(range(0, max($flights->count(), $others->count()) - 1))
            ->flatMap(fn (int $i) => [$flights->get($i), $others->get($i)])
            ->filter()
            ->values();
    }
}
