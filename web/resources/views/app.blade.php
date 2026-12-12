<!DOCTYPE html>
{{-- data-mode / data-theme pick the design-system palette (resources/css/tailwind-theme.css): all
     four combinations of conventional / Shariah and light / dark.
     data-mode comes from the same shared prop React reads (App\Support\PlatformMode), and so does
     the theme (PB-55, PB-57): the user's last choice (light, dark, or none) and the device's
     setting when they made it. The most recent change wins, and the small script below decides
     before anything is painted: no choice, or a device setting that has changed since the choice
     → follow the device; otherwise keep the choice. The server writes the choice (or light) so a
     page without JavaScript still has a theme. --}}
{{-- PB-65: Reduce motion (data-motion="reduce" for on, "full" for off, none to follow the
     device) and the rail's default on desktop (data-rail), from the user's settings, so neither
     the motion nor the rail's width changes once the page has loaded. --}}
@php
    $theme = $page['props']['theme'] ?? ['choice' => null, 'systemAtChoice' => null];
    $preferences = $page['props']['preferences'] ?? ['reduceMotion' => 'system', 'sidebar' => 'collapsed'];
    $motion = ['on' => 'reduce', 'off' => 'full'][$preferences['reduceMotion']] ?? null;
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-mode="{{ $page['props']['mode'] ?? 'conventional' }}" data-theme="{{ $theme['choice'] ?? 'light' }}" data-theme-choice="{{ $theme['choice'] }}" data-theme-system-at-choice="{{ $theme['systemAtChoice'] }}" @if ($motion) data-motion="{{ $motion }}" @endif data-rail="{{ $preferences['sidebar'] }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <script nonce="{{ Vite::cspNonce() }}">
            (function () {
                var d = document.documentElement.dataset;
                var device = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                d.theme = d.themeChoice && (!d.themeSystemAtChoice || d.themeSystemAtChoice === device) ? d.themeChoice : device;
            })();
        </script>

        {{-- Public pages pass their SEO meta as view data (PB-64: the landing page), so it is in the
             server's HTML for crawlers and link previews. --}}
        @isset($meta)
            <meta name="description" content="{{ $meta['description'] }}">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="{{ $meta['siteName'] }}">
            <meta property="og:title" content="{{ $meta['title'] }}">
            <meta property="og:description" content="{{ $meta['description'] }}">
            <meta property="og:url" content="{{ $meta['url'] }}">
        @endisset

        <title inertia>{{ $meta['title'] ?? config('app.name') }}</title>

        @include('partials.favicons', ['mode' => $page['props']['mode'] ?? null])

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
