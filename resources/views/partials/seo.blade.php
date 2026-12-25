    @php
        // Route pages pass their own $seo; the home page gets these defaults
        $seo = $seo ?? (request()->is('/') ? [
            'title' => 'Cheap flight, Best rate hotel booking and holidays trip',
            'description' => 'Better fares, more choices and unforgettable journeys. Book flights, hotels and holidays with Jetze, all in one place.',
            'canonical' => url('/'),
        ] : []);
        $ogTitle = $seo['og_title'] ?? ($seo['title'] ?? null);
        $ogDescription = $seo['og_description'] ?? ($seo['description'] ?? null);
    @endphp
    <title>{{ $seo['title'] ?? 'Jetze' }}</title>
    @if(!empty($seo['description']))<meta name="description" content="{{ $seo['description'] }}">@endif
    @if(!empty($seo['keywords']))<meta name="keywords" content="{{ $seo['keywords'] }}">@endif
    @if(!empty($seo['robots']))<meta name="robots" content="{{ $seo['robots'] }}">@endif
    @if(!empty($seo['canonical']))<link rel="canonical" href="{{ $seo['canonical'] }}">@endif
    @if($ogTitle)<meta property="og:title" content="{{ $ogTitle }}">@endif
    @if($ogDescription)<meta property="og:description" content="{{ $ogDescription }}">@endif
    @if(!empty($seo['canonical']))<meta property="og:url" content="{{ $seo['canonical'] }}">@endif
    @if(!empty($seo['image']))<meta property="og:image" content="{{ $seo['image'] }}">
    <meta name="twitter:card" content="summary_large_image">@endif
