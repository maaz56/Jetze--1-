@extends('public.layout')

@push('head')
    <link rel="preload" as="image" type="image/webp" fetchpriority="high" media="(max-width: 639px)" href="/images/hero/banner-v2-mobile.webp">
    <link rel="preload" as="image" type="image/webp" fetchpriority="high" media="(min-width: 640px)"
        imagesrcset="/images/hero/banner-v2-1280.webp 1280w, /images/hero/banner-v2-1920.webp 1920w, /images/hero/banner-v2-2560.webp 2560w"
        imagesizes="100vw">
@endpush

@section('content')
    {{-- Hero --}}
    <div class="relative z-10 w-full bg-gradient-to-br from-[#163f75] via-[#2a62a6] to-[#5b8fca]">
        <picture class="pointer-events-none absolute inset-0">
            <source media="(max-width: 639px)" srcset="/images/hero/banner-v2-mobile.webp" type="image/webp">
            <source srcset="/images/hero/banner-v2-1280.webp 1280w, /images/hero/banner-v2-1920.webp 1920w, /images/hero/banner-v2-2560.webp 2560w" sizes="100vw" type="image/webp">
            <img src="/banner-v2.jpg" alt="" fetchpriority="high" class="h-full w-full object-cover object-center">
        </picture>
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-slate-950/[.38] via-slate-950/[.12] to-slate-900/[.05]"></div>

        <div class="site-width relative z-20 pb-8 pt-[86px] sm:pb-14 sm:pt-[140px] lg:pb-20 lg:pt-[155px]">
            <div class="mb-4 max-w-3xl text-left text-white sm:mb-8 sm:pl-2 lg:mb-10">
                <h1 class="text-[1.65rem] font-extrabold leading-[1.18] tracking-tight [text-shadow:0_2px_4px_rgba(15,23,42,0.35)] sm:whitespace-nowrap sm:text-[2.4rem] lg:text-[2.85rem]">
                    Discover the World with
                    <span class="inline text-amber-300 sm:block">Jetze</span>
                </h1>
                <p class="mt-2 max-w-md text-xs leading-relaxed text-white/90 sm:mt-4 sm:text-sm lg:text-base">
                    Better fares, more choices and unforgettable journeys.
                    <span class="block">Flights, hotels and holidays — all in one place.</span>
                </p>
            </div>

            {{-- The Vue search box; the height stops the page jumping while it loads --}}
            <div id="home-search" class="min-h-[300px]"></div>
        </div>
    </div>

    {{-- Offers: every offer is in the HTML; the script adds tabs and paging --}}
    <section class="site-width mt-8 py-4 sm:mt-10 sm:py-6" data-offers>
        <div class="mb-4 flex flex-col gap-3 sm:mb-6 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h2 class="text-2xl font-extrabold tracking-tight text-gray-900 sm:text-3xl">Jetze Offers</h2>
                <p class="mt-1 text-sm text-gray-500 sm:text-base">Curated travel discounts & limited-time deals</p>
            </div>
            <div class="flex max-w-full items-center gap-1 self-start overflow-x-auto rounded-full border border-gray-200 bg-white p-1 shadow-sm lg:self-auto">
                @foreach (['All', 'Flights', 'Hotels', 'Holidays'] as $tab)
                    <button type="button" data-offer-tab="{{ $tab }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                        class="shrink-0 cursor-pointer whitespace-nowrap rounded-full px-3.5 py-1.5 text-sm font-bold text-gray-600 transition-colors aria-pressed:bg-primary aria-pressed:text-white sm:px-5 sm:py-2">
                        {{ $tab === 'All' ? 'All Offers' : $tab }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="grid auto-rows-[230px] grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4" data-offer-grid>
            @foreach ($offers as $offer)
                <article data-offer="{{ $offer['category'] }}" class="group relative isolate overflow-hidden rounded-2xl bg-slate-800 shadow-sm transition-shadow hover:shadow-xl">
                    <img src="{{ $offer['image'] }}" alt="{{ $offer['title'] }}" loading="lazy" onerror="this.remove()" class="absolute inset-0 -z-10 h-full w-full object-cover transition-transform duration-500 group-hover:scale-105">
                    <div class="absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/90 via-slate-950/45 to-slate-950/10"></div>
                    <a href="{{ $offer['link'] }}" class="flex h-full flex-col justify-between p-4 text-white">
                        <span class="flex items-start justify-between gap-2">
                            <span class="rounded-full bg-white/95 px-2.5 py-1 text-xs font-extrabold uppercase tracking-wider text-slate-800">{{ $offer['category'] }}</span>
                            @if ($offer['routeId'])
                                <span data-price-route="{{ $offer['routeId'] }}" data-prefix="from " class="truncate rounded-full bg-amber-300 px-2.5 py-1 text-xs font-extrabold text-slate-900 empty:hidden">{{ $offer['price'] ? 'from ' . $offer['price'] : '' }}</span>
                            @endif
                        </span>
                        <span class="block">
                            <span class="line-clamp-2 text-lg font-extrabold leading-snug">{{ $offer['title'] }}</span>
                            <span class="mt-1 line-clamp-1 block text-sm text-white/80">{{ $offer['description'] }}</span>
                            <span class="mt-3 inline-block rounded-full bg-white px-4 py-2 text-xs font-extrabold uppercase tracking-wider text-primary group-hover:bg-primary group-hover:text-white">Book now</span>
                        </span>
                    </a>
                </article>
            @endforeach
        </div>

        <div class="mt-4 hidden items-center justify-end gap-3" data-offer-pager>
            <span class="text-sm font-bold text-slate-500" data-offer-count></span>
            <button type="button" data-offer-step="-1" class="cursor-pointer rounded-full border border-gray-200 bg-white px-4 py-2 text-sm font-bold text-gray-700 hover:border-primary hover:text-primary">Previous</button>
            <button type="button" data-offer-step="1" class="cursor-pointer rounded-full border border-gray-200 bg-white px-4 py-2 text-sm font-bold text-gray-700 hover:border-primary hover:text-primary">Next</button>
        </div>
    </section>

    {{-- Trust features: a running carousel --}}
    <section class="site-width py-2 sm:py-4">
        <ul class="flex gap-4 overflow-x-auto scroll-smooth py-1 [scrollbar-width:none]" data-carousel>
            @foreach (config('home.features') as [$art, $title, $text])
                <li class="flex w-[265px] shrink-0 items-center gap-4 rounded-xl border border-gray-200/90 bg-white p-4 md:w-[calc((100%-2rem)/3)]">
                    <img src="/assets/art/{{ $art }}.png" alt="" loading="lazy" class="h-12 w-12 shrink-0 object-contain">
                    <div class="min-w-0">
                        <h3 class="truncate text-sm font-extrabold uppercase tracking-wide text-gray-900">{{ $title }}</h3>
                        <p class="truncate text-xs font-medium text-gray-500">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="mt-4 w-full border-t border-slate-200 bg-white py-10 sm:mt-6 sm:py-14">
        <div class="site-width space-y-10 sm:space-y-14">

            {{-- Airlines --}}
            <div>
                <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Airlines</h2>
                <p class="mb-4 mt-1 text-base text-slate-500 sm:mb-6">Compare fares across leading carriers</p>
                <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
                    @foreach ($airlines as $code => $name)
                        <li>
                            <a href="/flight/search?airline={{ $code }}" class="group flex h-28 flex-col items-center justify-between rounded-xl border border-slate-200 bg-white p-3 transition hover:-translate-y-0.5 hover:border-primary hover:shadow-lg">
                                <span class="flex w-full flex-1 items-center justify-center">
                                    <img src="/images/airlines/{{ $code }}.{{ file_exists(public_path("images/airlines/{$code}.png")) ? 'png' : 'svg' }}" alt="{{ $name }} logo" loading="lazy" class="max-h-11 w-full object-contain">
                                </span>
                                <span class="w-full truncate text-center text-xs font-bold text-slate-500 group-hover:text-primary">{{ $name }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Top flight routes, grouped by destination --}}
            <div>
                <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Top flight routes</h2>
                <p class="mb-5 mt-1 text-base text-slate-500 sm:mb-6">Popular destinations and where you can fly there from</p>

                <ul class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($destinations as $destination)
                        <li class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition-shadow hover:shadow-xl">
                            <div class="relative h-40 bg-slate-800">
                                <img src="{{ $destination['image'] }}" alt="" loading="lazy" onerror="this.remove()" class="absolute inset-0 h-full w-full object-cover">
                                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/80 via-slate-950/10 to-transparent"></div>
                                <h3 class="absolute bottom-3 left-4 right-4 truncate text-xl font-extrabold text-white">Flights to {{ $destination['city'] }}</h3>
                            </div>
                            <ul class="divide-y divide-slate-100 px-4">
                                @foreach ($destination['routes']->take(3) as $r)
                                    @include('public.partials.origin-link')
                                @endforeach
                            </ul>
                            @if ($destination['routes']->count() > 3)
                                <details class="mt-auto border-t border-slate-100">
                                    <summary class="cursor-pointer list-none py-2.5 text-center text-sm font-bold text-primary hover:bg-slate-50">+{{ $destination['routes']->count() - 3 }} more</summary>
                                    <ul class="divide-y divide-slate-100 px-4">
                                        @foreach ($destination['routes']->slice(3) as $r)
                                            @include('public.partials.origin-link')
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if ($otherRoutes->isNotEmpty())
                    <div class="mt-6 flex flex-wrap items-center gap-2">
                        <span class="mr-2 text-sm font-extrabold text-slate-900">More routes</span>
                        @foreach ($otherRoutes as $r)
                            <a href="{{ $r['link'] }}" class="rounded-full border border-slate-200 bg-white px-4 py-1.5 text-sm font-semibold text-slate-600 transition-colors hover:border-primary hover:text-primary">{{ $r['fromCity'] }} to {{ $r['toCity'] }}</a>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="grid gap-8 rounded-2xl bg-slate-50 p-6 sm:p-10 md:grid-cols-2 md:gap-12">
                <div>
                    <h2 class="mb-3 text-xl font-extrabold text-slate-900">Why Jetze?</h2>
                    <p class="text-base leading-relaxed text-slate-600">
                        Established as Pakistan's premier online travel platform, Jetze has positioned itself as the go-to destination for modern travelers by providing great offers, competitive airfares, exclusive discounts, and a seamless online booking experience. Booking flight tickets, luxury hotel stays, Umrah packages, and vacation tours through our web or mobile app can be done with complete ease and zero hassle. We deliver amazing value with low fare alerts, instant discounts, transparent pricing, and flexible payment solutions.
                    </p>
                </div>
                <div>
                    <h2 class="mb-3 text-xl font-extrabold text-slate-900">Booking flights with Jetze</h2>
                    <p class="text-base leading-relaxed text-slate-600">
                        At Jetze, you can find the best travel deals and cheap air tickets to any destination worldwide by booking on our web or mobile platform. Comparing fares across 450+ leading domestic and international airlines, Jetze helps you secure affordable flights customized to your travel schedule. With customer satisfaction as our priority, our 24/7 dedicated support team is always on standby to assist with queries, ticket reissues, and travel assistance.
                    </p>
                </div>
            </div>

            <nav aria-label="About the site" class="flex flex-wrap justify-center gap-x-8 gap-y-2 border-t border-slate-200 pt-6 text-sm font-bold text-slate-600">
                @foreach (['/about/us' => 'About Us', '/contact/us' => 'Contact Us', '/our/services' => 'Our Services', '/how-to-use-abhi-pay-bank-transfer' => 'How to Pay', '/privacy-policy' => 'Privacy Policy', '/terms-condition' => 'Terms & Conditions'] as $href => $label)
                    <a href="{{ $href }}" class="hover:text-primary">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    </section>
@endsection
