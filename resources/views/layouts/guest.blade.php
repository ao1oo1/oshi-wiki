<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
    @include('partials.favicon')
    @include('partials.google-analytics')
    @if (request()->is('writer', 'writer/*'))
        {{-- 執筆補助ツール（/writer 配下）のログイン・登録画面にも AdSense を入れる --}}
        @include('partials.google-adsense')
    @endif
    @include('partials.seo-meta', ['forceNoindex' => true])


        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Oshi-Wiki') }}</title>
<!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
    <body class="font-sans text-gray-900 antialiased">
        <div id="page-top"></div>

        @include(
            'partials.page-jump-navigation',
            ['position' => 'top']
        )

        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-gray-100">
            <div>
                <a href="/">
                    <img
                    src="{{ asset('images/oshiwiki-logo.svg') }}"
                    alt="Oshi-Wiki"
                    style="width:220px;max-width:100%;height:auto;"
                >
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-6 px-6 py-4 bg-white shadow-md overflow-hidden sm:rounded-lg">
                {{ $slot }}
            </div>
        </div>

        <div id="page-bottom"></div>

        @include(
            'partials.page-jump-navigation',
            ['position' => 'bottom']
        )
    @include('public.partials.legal-footer')
</body>
</html>
