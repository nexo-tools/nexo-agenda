{{-- Public storefront shell: a business's booking page, its booking funnel and
     the client's own booking link (/t/{token}). D8 (chrome v2): whoever opens
     these is a client of that business, not a user of Nexo, so there is no tool
     header — only <x-nexo-public-footer> (language, theme, «Hecho con Nexo
     Agenda») and, for the business owner with a session, the «Editar» chip to
     the page settings. The directory and the contact form are Nexo's own pages
     and wear the tool chrome (site-layout).
     $title/$description/$noindex are declared props on purpose — an attribute a
     component does not declare never becomes a variable, so before this every
     storefront page silently rendered the generic site title and no SEO block. --}}
@props([
    'business' => null,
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
            'themeColor' => $business?->brand_color ?: '#0f766e',
        ], fn ($value) => $value !== null))

        {{-- Public storefront accent. The Nexo brand violet is the app CHROME accent
             (owner dashboard, auth, errors, marketing) — it must never reach a
             business storefront, so the whole brand-* scale is re-derived here from
             one accent: teal by default, the business's configured colour when it
             has one.

             Redefining the scale variables, not overriding a handful of utility
             classes: the previous version patched .bg-brand-700 / .text-brand-700
             with !important, so everything else on the scale (the slot hover ring,
             the tinted chips) stayed teal and a single booking step showed two
             accents at once. It also forced the light accent into dark mode, where
             a dark accent like #134e4a rendered unreadable on a dark page. --}}
        @php($accent = $business?->brand_color ?: '#0f766e')
        <style>
            :root {
                --accent: {{ $accent }};
                --color-brand-fg: {{ $business?->accentTextColor() ?? '#ffffff' }};
                --color-brand-50: color-mix(in srgb, var(--accent) 8%, #fff);
                --color-brand-100: color-mix(in srgb, var(--accent) 16%, #fff);
                --color-brand-200: color-mix(in srgb, var(--accent) 30%, #fff);
                --color-brand-300: color-mix(in srgb, var(--accent) 45%, #fff);
                --color-brand-400: color-mix(in srgb, var(--accent) 62%, #fff);
                --color-brand-500: color-mix(in srgb, var(--accent) 80%, #fff);
                --color-brand-600: color-mix(in srgb, var(--accent) 92%, #fff);
                --color-brand-700: var(--accent);
                --color-brand-800: color-mix(in srgb, var(--accent) 88%, #000);
                --color-brand-900: color-mix(in srgb, var(--accent) 72%, #000);
            }
            {{-- Dark: the accent moves up the scale instead of staying put. Text and
                 borders take the lightened tints (brand-300/400, what dark:text-brand-400
                 already asks for) and the tinted fills go down to brand-900. --}}
            :root[data-theme="dark"] {
                --color-brand-50: color-mix(in srgb, var(--accent) 22%, #000);
                --color-brand-100: color-mix(in srgb, var(--accent) 30%, #000);
                --color-brand-200: color-mix(in srgb, var(--accent) 45%, #000);
                --color-brand-300: color-mix(in srgb, var(--accent) 50%, #fff);
                --color-brand-400: color-mix(in srgb, var(--accent) 62%, #fff);
                --color-brand-500: color-mix(in srgb, var(--accent) 74%, #fff);
                --color-brand-600: color-mix(in srgb, var(--accent) 86%, #fff);
                --color-brand-800: color-mix(in srgb, var(--accent) 40%, #000);
                --color-brand-900: color-mix(in srgb, var(--accent) 26%, #000);
            }
        </style>
    </head>
    <body class="min-h-screen bg-bg font-sans text-ink antialiased">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-surface focus:px-4 focus:py-2 focus:text-brand-700">
            {{ __('Skip to content') }}
        </a>

        <main id="contenido" class="mx-auto max-w-xl px-4 py-6">
            {{ $slot }}
        </main>

        {{-- The storefront carries no ecosystem chrome, so the legal links the
             standard puts in nexo-footer are repeated here — and this is exactly
             where they matter, since this is where a client leaves their data. --}}
        <nav class="mx-auto flex max-w-xl flex-wrap justify-center gap-x-4 gap-y-1 px-4 pb-2 text-xs text-muted" aria-label="{{ __('Site links') }}">
            <a href="{{ route('legal.privacy') }}" class="inline-flex min-h-11 items-center hover:underline">{{ __('Privacy') }}</a>
            <a href="{{ route('legal.terms') }}" class="inline-flex min-h-11 items-center hover:underline">{{ __('Terms') }}</a>
        </nav>

        @php($ownsPage = $business !== null && auth()->check() && auth()->id() === $business->user_id)
        <x-nexo-public-footer class="mx-auto max-w-xl px-4 pb-8" :edit-url="$ownsPage ? route('settings.edit') : null" />
    </body>
</html>
