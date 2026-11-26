{{-- Handing the booking page out (H-nexoagenda-15): after setting things up,
     sending the link to clients is the owner's main job, and it used to be a
     line of text to select by hand. Copy, the phone's own share sheet where
     the browser has one, and a QR to print for the counter. Without
     JavaScript the link is still there to select and the QR still downloads.
     Only for a published page: a draft's link answers 404 to everybody else. --}}
@props(['business'])

@php($url = url('/'.$business->slug))

<div {{ $attributes->class(['flex flex-wrap items-center gap-x-3 gap-y-1']) }}
     x-data="sharePage(@js($url), @js($business->name))" data-share-page>
    <a href="{{ route('public.business', $business) }}" x-ref="link" class="break-all text-sm font-medium text-link hover:underline">{{ $url }}</a>
    <span class="flex flex-wrap items-center gap-1">
        <button type="button" class="nexo-btn nexo-btn--ghost nexo-btn--sm" x-on:click="copy()" data-share-copy>
            <x-icon name="copy" />
            <span x-text="copied ? @js(__('Link copied')) : @js(__('Copy link'))">{{ __('Copy link') }}</span>
        </button>
        <button type="button" class="nexo-btn nexo-btn--ghost nexo-btn--sm" x-show="canShare" x-cloak x-on:click="share()" data-share-native>
            <x-icon name="share" /> {{ __('Share') }}
        </button>
        <a href="{{ route('settings.qr') }}" class="nexo-btn nexo-btn--ghost nexo-btn--sm" download data-share-qr>
            <x-icon name="qr" /> {{ __('Download QR') }}
        </a>
    </span>
    <span class="sr-only" role="status" aria-live="polite" x-text="copied ? @js(__('Link copied')) : ''"></span>
</div>
