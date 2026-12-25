<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\CmsController;
use App\Models\PopularRoute;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Renders flight route pages on the server, so crawlers and link previews get the
 * content and SEO tags without running JavaScript.
 */
class RoutePageController extends Controller
{
    public function show(string $slug): Response
    {
        $route = PopularRoute::with('seo')->where('slug', $slug)->first();

        if (!$route) {
            return response()->view('welcome', [
                'seo' => ['title' => 'Route Not Found | Jetze', 'robots' => 'noindex, follow'],
            ], 404);
        }

        $seo = $route->seo;
        $origin = $route->from_city ?: $route->from_airport;
        $destination = $route->destination_name_en ?: ($route->to_city ?: $route->to_airport);

        $title = $seo?->meta_title ?: "Cheap Flights from {$origin} to {$destination} | Jetze";
        $description = $seo?->meta_description
            ?: "Compare and book cheap flight tickets from {$origin} ({$route->from_airport}) to {$destination} ({$route->to_airport}). Best fare deals updated daily on Jetze.";

        $image = $seo?->og_image ?: $route->image;
        if ($image && !Str::startsWith($image, ['http://', 'https://'])) {
            $image = asset('storage/' . ltrim($image, '/'));
        }

        $noIndex = $seo?->no_index || $route->is_active === false;

        $data = app(CmsController::class)
            ->getPublicPopularRoute(new Request(), $route->slug)
            ->getData(true)['data'];

        return response()->view('public.route', [
            'route' => $data,
            'seo' => [
                'title' => $title,
                'description' => $description,
                'keywords' => $seo?->meta_keywords,
                'canonical' => $seo?->canonical_url ?: url('/flights/' . $route->slug),
                'robots' => ($noIndex ? 'noindex' : 'index') . ', ' . ($seo?->no_follow ? 'nofollow' : 'follow'),
                'og_title' => $seo?->og_title ?: $title,
                'og_description' => $seo?->og_description ?: $description,
                'image' => $image,
            ],
        ]);
    }

    /** Old id-based addresses move permanently to the readable one. */
    public function legacy(int $id): RedirectResponse|Response
    {
        $route = PopularRoute::find($id);

        if (!$route || !$route->slug) {
            return $this->show('');
        }

        $query = request()->getQueryString();

        return redirect('/flights/' . $route->slug . ($query ? '?' . $query : ''), 301);
    }
}
