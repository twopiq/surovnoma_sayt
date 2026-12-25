{{-- "Avtotest" "Ingliz tili" kabi alohida sahifa ko'rinishida ochiladi. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ __('Avtotest') }}</title>

        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <script>
            document.documentElement.dataset.theme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        </script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <link rel="stylesheet" href="{{ asset('avtotest-assets/avtotest.css') }}?v={{ filemtime(public_path('avtotest-assets/avtotest.css')) }}">
    </head>
    <body class="bg-canvas font-sans text-ink antialiased" data-role="{{ auth()->user()?->themeRole() ?? 'murojaatchi' }}">
        <div class="avt">
            <header>
                <a class="brand" href="{{ route('avtotest.index') }}">{{ __('Avtotest') }}</a>
                <a href="{{ route('avtotest.stats') }}">{{ __('Statistika') }}</a>
                <x-locale-switcher compact />
                <x-theme-toggle />
            </header>
            <main>@yield('content')</main>
            <a class="back" href="{{ route('app.home') }}">← {{ __("So'rovnoma") }}</a>
        </div>
    </body>
</html>
