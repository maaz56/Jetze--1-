@extends('public.layout')

@php
    use App\Support\PublicContent;

    $originCity = $route['from']['city'] ?: $route['from']['iata'];
    $destinationCity = $route['destination_name'] ?: ($route['to']['city'] ?: $route['to']['iata']);
    $journey = $route['journey_type'] === 'round' ? 'Round Trip' : 'One Way';
    $cabin = ucfirst($route['travel_class'] ?: 'economy');
    $price = PublicContent::money($route['price'] ?? null);
    $search = $route['search'] ?? [];
    $searchUrl = '/flight/search?' . http_build_query([
        'airline' => 'AT',
        'origin' => $search['origin'] ?? $route['from']['iata'],
        'destination' => $search['destination'] ?? $route['to']['iata'],
        'departure_date' => $search['departure_date'] ?? '',
        'return_date' => $search['return_date'] ?? '',
        'flightType' => $search['flight_type'] ?? ($route['journey_type'] === 'round' ? 'return' : 'one-way'),
        'cabin_class' => $search['cabin_class'] ?? 'Y',
        'adults' => 1, 'children' => 0, 'infants' => 0,
    ]);
    $departure = !empty($search['departure_date']) ? \Illuminate\Support\Carbon::parse($search['departure_date'])->format('j M Y') : 'Flexible';
    $minutes = $route['meta']['duration_minutes'] ?? null;
    $stops = $route['meta']['stops'] ?? null;
    $image = $route['image']['url'] ?? PublicContent::photo('photo-1512453979798-5ea266f8880c', 1600);

    $summary = [
        ['From', "{$originCity} ({$route['from']['iata']})", 'airplane-departure'],
        ['To', "{$destinationCity} ({$route['to']['iata']})", 'airplane-arrival'],
        ['Departure', $departure, 'spiral-calendar'],
        ['Travellers', "1 Adult · {$cabin}", 'luggage'],
    ];
    $highlights = array_filter([
        ['Airline', $route['airline']['name'] ?? 'Multiple Airlines', $route['airline']['logo_url'] ?? '/assets/art/airplane-departure.png'],
        $minutes ? ['Flight time', intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm', '/assets/art/stopwatch.png'] : null,
        $stops !== null ? ['Stops', $stops === 0 ? 'Non-stop Direct' : $stops . ($stops === 1 ? ' Stop' : ' Stops'), '/assets/art/world-map.png'] : null,
        ['Trip type', $journey, '/assets/art/admission-tickets.png'],
    ]);

    $faqs = collect($route['faqs'])->filter(fn ($f) => !empty($f['question']));
    $blogs = collect($route['blogs']);

    $schemas = [[
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Flights', 'item' => url('/flight/search')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => "{$originCity} to {$destinationCity}", 'item' => url()->current()],
        ],
    ]];
    if ($faqs->isNotEmpty()) {
        $schemas[] = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $faqs->map(fn ($f) => [
                '@type' => 'Question',
                'name' => $f['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(strip_tags($f['answer'] ?? ''))],
            ])->values()->all(),
        ];
    }
@endphp

@push('head')
    <script type="application/ld+json">{!! json_encode($schemas, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
    <div class="site-width pb-28 pt-3 sm:pb-16 sm:pt-4">
        <nav class="mb-3 flex items-center gap-2 text-sm text-slate-500" aria-label="Breadcrumb">
            <a href="/" class="hover:text-primary">Home</a>
            <span class="text-slate-300">/</span>
            <a href="/flight/search" class="hover:text-primary">Flights</a>
            <span class="text-slate-300">/</span>
            <span class="truncate font-bold text-slate-800">{{ $originCity }} to {{ $destinationCity }}</span>
        </nav>

        <section class="relative isolate flex min-h-[320px] flex-col justify-end overflow-hidden rounded-2xl bg-slate-800 px-5 pb-20 pt-8 text-white sm:min-h-[420px] sm:px-10 sm:pb-24">
            <img src="{{ $image }}" alt="{{ $destinationCity }} skyline" fetchpriority="high" class="absolute inset-0 -z-10 h-full w-full object-cover">
            <div class="absolute inset-0 -z-10 bg-gradient-to-r from-slate-950/85 via-slate-950/50 to-slate-950/10"></div>
            <p class="text-sm font-bold uppercase tracking-[0.2em] text-amber-300">{{ $journey }} · {{ $cabin }} Class{{ $route['type'] ? ' · ' . $route['type'] : '' }}</p>
            <h1 class="mt-3 max-w-3xl text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl">Cheap Flights from {{ $originCity }} to {{ $destinationCity }}</h1>
        </section>

        <section class="relative z-10 mx-3 -mt-12 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xl sm:mx-8 sm:-mt-14 sm:p-6">
            <div class="flex flex-col gap-5 xl:flex-row xl:items-center">
                <dl class="grid flex-1 grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($summary as [$label, $value, $art])
                        <div class="flex min-w-0 items-center gap-3">
                            <img src="/assets/art/{{ $art }}.png" alt="" class="h-12 w-12 shrink-0 object-contain">
                            <div class="min-w-0">
                                <dt class="text-xs font-bold uppercase tracking-wider text-slate-400">{{ $label }}</dt>
                                <dd class="text-base font-extrabold text-slate-900">{{ $value }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
                <div class="flex items-center justify-between gap-6 border-t border-slate-100 pt-4 xl:border-l xl:border-t-0 xl:pl-6 xl:pt-0">
                    <p>
                        <span data-price-route="{{ $route['id'] }}" data-prefix="from " data-empty="Check prices" class="block text-2xl font-extrabold text-primary">{{ $price ? 'from ' . $price : 'Check prices' }}</span>
                        <span class="text-xs text-slate-500">per person</span>
                    </p>
                    <a href="{{ $searchUrl }}" rel="nofollow" class="shrink-0 rounded-full bg-primary px-8 py-4 text-base font-extrabold text-white shadow-lg hover:bg-primary/90">Search Flights</a>
                </div>
            </div>
        </section>

        <section class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-{{ count($highlights) === 4 ? '4' : '2' }}" aria-label="Route key facts">
            @foreach ($highlights as [$label, $value, $art])
                <div class="flex flex-col items-center rounded-2xl border border-slate-200/80 bg-white px-3 py-6 text-center shadow-sm">
                    <img src="{{ $art }}" alt="" class="h-16 w-16 object-contain">
                    <span class="mt-4 text-xs font-bold uppercase tracking-wider text-slate-400">{{ $label }}</span>
                    <span class="mt-1 text-lg font-extrabold text-slate-900">{{ $value }}</span>
                </div>
            @endforeach
        </section>

        @if ($blogs->isNotEmpty() || $faqs->isNotEmpty())
            <div class="mt-10 grid gap-6 sm:mt-14 lg:grid-cols-3 lg:gap-8">
                <div class="min-w-0 space-y-6 lg:col-span-2">
                    @foreach ($blogs as $blog)
                        <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-8">
                            <h2 class="mb-4 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">{{ $blog['title'] ?? '' }}</h2>
                            <div class="prose max-w-none text-base leading-relaxed text-slate-700 [&_a]:text-primary [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mb-4 [&_ul]:list-disc [&_ul]:pl-6">{!! PublicContent::html($blog['content'] ?? '') !!}</div>
                        </article>
                    @endforeach

                    @if ($faqs->isNotEmpty())
                        <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-8">
                            <h2 class="mb-2 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Flights from {{ $originCity }} to {{ $destinationCity }} FAQ</h2>
                            @foreach ($faqs as $faq)
                                <details class="border-b border-slate-100 last:border-b-0">
                                    <summary class="cursor-pointer py-4 text-base font-extrabold text-slate-900 hover:text-primary">{{ $faq['question'] }}</summary>
                                    <div class="pb-4 text-base leading-relaxed text-slate-700">{!! PublicContent::html($faq['answer'] ?? '') !!}</div>
                                </details>
                            @endforeach
                        </section>
                    @endif
                </div>

                <aside class="hidden self-start overflow-hidden rounded-2xl bg-gradient-to-br from-[#163f75] to-[#2a62a6] text-center text-white shadow-lg lg:sticky lg:top-28 lg:block">
                    <img src="/images/hero/banner-v2-1280.webp" alt="" loading="lazy" class="h-52 w-full object-cover object-[70%_center]">
                    <div class="p-7">
                        <h2 class="text-2xl font-extrabold">{{ $originCity }} to {{ $destinationCity }}</h2>
                        <p class="mt-2 text-base text-white/80">Check the latest live fares</p>
                        <a href="{{ $searchUrl }}" rel="nofollow" class="mt-6 block rounded-full bg-white px-6 py-3.5 text-base font-extrabold text-primary hover:bg-amber-300 hover:text-slate-900">Search Flights</a>
                    </div>
                </aside>
            </div>
        @endif

        @if (!empty($route['related_routes']))
            <section class="mt-10 sm:mt-14">
                <h2 class="mb-4 text-2xl font-extrabold tracking-tight text-slate-900 sm:mb-6 sm:text-3xl">Related Flight Deals</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
                    @foreach ($route['related_routes'] as $related)
                        @php
                            $relatedCity = $related['destination_name'] ?: $related['to']['iata'];
                            $relatedPrice = PublicContent::money($related['price'] ?? null);
                        @endphp
                        <a href="/flights/{{ $related['slug'] }}" class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl">
                            <div class="h-44 overflow-hidden bg-slate-100">
                                <img src="{{ $related['image']['url'] ?? '/assets/no-data.webp' }}" alt="{{ $relatedCity }}" loading="lazy" onerror="this.remove()" class="h-full w-full object-cover">
                            </div>
                            <div class="flex flex-1 flex-col justify-between gap-4 p-4">
                                <h3 class="line-clamp-2 text-lg font-extrabold text-slate-900">{{ $related['from']['city'] ?: $related['from']['iata'] }} to {{ $relatedCity }}</h3>
                                <span data-price-route="{{ $related['id'] }}" data-prefix="from " data-empty="Check prices" class="border-t border-slate-100 pt-3 text-base font-extrabold text-primary">{{ $relatedPrice ? 'from ' . $relatedPrice : 'Check prices' }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="fixed bottom-0 left-0 right-0 z-50 flex items-center justify-between border-t border-slate-200 bg-white/95 p-3 px-4 shadow-2xl sm:hidden">
            <span data-price-route="{{ $route['id'] }}" data-empty="Check live fares" class="text-lg font-extrabold text-primary">{{ $price ?: 'Check live fares' }}</span>
            <a href="{{ $searchUrl }}" rel="nofollow" class="rounded-full bg-primary px-5 py-2.5 text-sm font-bold text-white">Search Flights</a>
        </div>
    </div>
@endsection
