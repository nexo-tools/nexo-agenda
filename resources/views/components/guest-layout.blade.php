{{-- Auth shell: login, register, password reset, the onboarding form and the
     Nexo ID screens (sesión cerrada, ¿Primera vez?, ¿Unir esta cuenta?). The
     canonical v2 header (the same on every layout) + main + footer. Private
     surface: noindex, like /app. `title` names the page in the tab; `card`
     false leaves the card to the view (the nexo-sso screens bring their own). --}}
@props(['title' => null, 'card' => true])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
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

        <main id="contenido" class="flex flex-1 flex-col items-center justify-center px-4 py-10">
            @if ($card)
                <x-nexo-auth-card>
                    {{ $slot }}
                </x-nexo-auth-card>
            @else
                {{ $slot }}
            @endif
        </main>

        <x-nexo-footer />
    </body>
</html>
