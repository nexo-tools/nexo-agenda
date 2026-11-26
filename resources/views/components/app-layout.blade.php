{{-- The owner's panel. The header is the canonical v2 one (chrome v2,
     templates/nexo-ui) — the same on every layout — with this app's own nav in
     its `nav` slot; the account menu (and, on a phone, the sheet) carries
     «Cerrar sesión», so there is no logout button of its own any more.
     `title` names the page in the tab («<Página> — Nexo Agenda»). --}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        {{-- The owner chrome is private: noindex (which also drops the JSON-LD),
             on top of the robots.txt Disallow: /app. --}}
        @include('partials.head', ['title' => $title, 'noindex' => true])
        @include('partials.beacon')
    </head>
    <body class="flex min-h-screen flex-col bg-bg font-sans text-ink antialiased">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-surface focus:px-4 focus:py-2 focus:text-brand-700">
            {{ __('Skip to content') }}
        </a>

        <x-nexo-header>
            @if (rescue(fn () => auth()->user()?->business !== null, false, false))
                <x-slot:nav><x-owner-nav /></x-slot:nav>
            @endif
        </x-nexo-header>

        <main id="contenido" class="mx-auto w-full max-w-5xl flex-1 px-4 py-6">
            {{-- The one-time outcome of «Unir mi cuenta» (nexo-sso-client v2.1);
                 renders nothing otherwise. --}}
            @if (config('nexo-sso.enabled'))
                <x-nexo-sso.transition-banner class="mb-4" />
            @endif

            @if (session('status'))
                <p class="nexo-flash mb-4" role="status">{{ session('status') }}</p>
            @endif
            {{ $slot }}
        </main>

        <x-nexo-footer />
    </body>
</html>
