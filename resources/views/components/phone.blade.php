{{-- A stored phone as the owner reads and taps it (App\Support\Phone::present):
     the way its country writes it, a tel: link, the country named when it is
     not the instance's, and WhatsApp unless it is a plain landline. message:
     optional text WhatsApp opens with. Numbers stored before 2026-11-26 are
     raw and are read here, never migrated. --}}
@props(['number', 'message' => null])

@php($phone = \App\Support\Phone::present((string) $number))

<span {{ $attributes->class(['inline-flex flex-wrap items-center gap-x-2']) }} data-phone>
    <a href="{{ $phone['tel'] }}" class="whitespace-nowrap text-link hover:underline">{{ $phone['display'] }}</a>
    @if ($phone['country'])
        <span class="whitespace-nowrap text-muted">({{ $phone['country'] }})</span>
    @endif
    @if ($phone['whatsapp'])
        <a href="{{ $phone['whatsapp'] }}{{ $message !== null ? '?text='.rawurlencode($message) : '' }}"
           class="whitespace-nowrap text-link hover:underline" rel="noopener noreferrer" target="_blank"><x-icon name="phone" /> WhatsApp</a>
    @endif
</span>
