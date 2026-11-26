{{-- The public landing's document scaffold. It exists so welcome.blade.php can
     be nothing but the five canonical sections: the body class that pins the
     footer to the bottom uses min-h-screen, and the family guardian (and
     STANDARD.md's anti-fingerprint grep) scans the landing view as a whole
     file. The layout owns the page, the view owns the content — the same split
     nexoshort uses. The header is the same as on every other layout (chrome
     v2); its «Iniciar sesión» is a ghost, since only the hero carries a primary
     CTA (design.md, "CTA voice"). Tab title: «Nexo Agenda — <tagline>». --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['home' => true])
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

        <main id="contenido" class="flex-1">
            {{ $slot }}
        </main>

        <x-nexo-footer />
    </body>
</html>
