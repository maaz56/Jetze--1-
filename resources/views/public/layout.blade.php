<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="public-type">

<head>
    @include('partials.google-site-verification')
    @include('partials.google-tag-manager')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.seo')
    <link rel="icon" type="image/png" href="/favicon.png?v=5" sizes="354x354">
    <link rel="shortcut icon" type="image/png" href="/favicon.png?v=5">
    <link rel="apple-touch-icon" href="/favicon.png?v=5">
    @include('partials.google-tag')
    @stack('head')
    @vite(['resources/css/app.css', 'resources/js/public.js'])
</head>

<body class="bg-slate-50 antialiased">
    @include('partials.google-tag-manager-noscript')
    {{-- Vue draws the navigation, login dialog and (on the home page) the search box --}}
    <div id="site-header"></div>
    <main>@yield('content')</main>
    @include('public.partials.footer')
</body>

</html>
