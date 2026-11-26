{{-- The product's own pages that are not the panel, the landing or an auth
     screen: the help center, the legal pages, the directory (/explorar) and the
     contact form. Same canonical v2 header as every other layout (chrome v2,
     STANDARD «Header»): the directory and the contact form used to borrow the
     storefront shell, so they lost the switcher, the theme and the account
     (H-nexoagenda-08). A business's own booking pages are the other way round
     (D8): they use public-layout, without this header.

     $title/$description/$noindex are declared props on purpose — an attribute a
     component does not declare never becomes a variable (see AGENTS.md). --}}
@props([
    'title' => null,
    'description' => null,
    'noindex' => false,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', array_filter([
            'title' => $title,
            'description' => $description,
            'noindex' => $noindex,
        ], fn ($value) => $value !== null))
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

        <main id="contenido" {{ $attributes->merge(['class' => 'flex-1']) }}>
            {{ $slot }}
        </main>

        <x-nexo-footer />
    </body>
</html>
