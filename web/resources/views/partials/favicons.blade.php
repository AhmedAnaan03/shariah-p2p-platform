{{-- The tab icon, the "a." logo (scripts/brand/build-logo.py), on every page. favicon.svg draws
     its own tile for a light or a dark tab bar (prefers-color-scheme inside the SVG); in Shariah
     mode the dot is sage, picked here when the page loads (the server knows the mode, so no
     script is needed and the CSP is unchanged). A mode switch shows on the next full load.
     The ICO (16, 32, 48 px) is for browsers without SVG icons; sizes="32x32" stops Chrome
     preferring it over the SVG. --}}
@php($shariahIcon = ($mode ?? null) === 'shariah')
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="icon" href="{{ $shariahIcon ? '/favicon-shariah.svg' : '/favicon.svg' }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
