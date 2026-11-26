{{-- Draft or published, and the one control that changes it
     (H-nexoagenda-04). Rendered on the schedule and in Settings, so the owner
     always knows whether clients can see the page — before 2026-11-26 it went
     public the moment the business was created and could not be taken back.

     compact: the schedule shows the draft callout only; Settings always shows
     the full panel. --}}
@props(['business', 'compact' => false])

@php($published = $business->isPublished())

@if (! ($compact && $published))
    <section {{ $attributes->class([
        'rounded-2xl border p-4',
        'border-line' => $published,
        'border-warning bg-warning-subtle text-warning-subtle-fg' => ! $published,
    ]) }} aria-labelledby="page-publication-heading" data-page-publication="{{ $published ? 'published' : 'draft' }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="page-publication-heading" class="font-semibold">{{ __('Your booking page') }}</h2>
            <span @class([
                'rounded px-2 py-0.5 text-xs font-medium',
                'bg-success-subtle text-success-subtle-fg' => $published,
                'bg-surface text-ink' => ! $published,
            ])>{{ $published ? __('Published') : __('Draft') }}</span>
        </div>

        @if ($published)
            <p class="mt-2 text-sm text-muted">{{ __('Anyone with the link can see it and book.') }}</p>
            <p class="mt-1 break-all text-sm">
                <a href="{{ route('public.business', $business) }}" class="font-medium text-link hover:underline">{{ url('/'.$business->slug) }}</a>
            </p>

            <form method="POST" action="{{ route('settings.unpublish') }}" class="mt-3"
                  x-data x-on:submit="if (! confirm(@js(__('Unpublish your page? Nobody else will be able to see it or book. The appointments already booked stay as they are.')))) $event.preventDefault()">
                @csrf
                <x-button variant="ghost" size="inline">{{ __('Unpublish page') }}</x-button>
            </form>
        @else
            <p class="mt-2 text-sm">
                {{ __('It is a draft: only you can see it, and nobody can book yet. Publish it when your services and team are ready.') }}
            </p>
            <p class="mt-1 break-all text-sm">
                {{ __('Its address will be') }} <span class="font-medium">{{ url('/'.$business->slug) }}</span>
            </p>

            <div class="mt-3 flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('settings.publish') }}">
                    @csrf
                    <x-button size="inline">{{ __('Publish page') }}</x-button>
                </form>
                <x-button :href="route('public.business', $business)" variant="ghost" size="inline">{{ __('Preview') }}</x-button>
            </div>
        @endif
    </section>
@endif
