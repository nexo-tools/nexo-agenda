{{-- The first screen of an owner without a business — usually somebody who
     just came in from Nexo ID to look around. Every /app route lands here
     until the business exists (EnsureBusiness), so it says who is signed in,
     why it is here, and offers a way out that is not "create it anyway"
     (H-nexoagenda-05). --}}
@php
    $user = auth()->user();
    // Inside the Nexo ecosystem the way out is the hub; a standalone instance
    // (no ecosystem identity) sends the person to its own home page.
    $inEcosystem = config('nexo-ecosystem.current') !== null;
    $exitUrl = $inEcosystem ? config('nexo-ecosystem.hub_url') : route('home');
    $exitLabel = $inEcosystem ? __('Not now — back to Nexo Tools') : __('Not now — back to the home page');
@endphp

<x-guest-layout :title="__('Create your business')">
    @if (session('status'))
        <p class="nexo-flash mb-4" role="status">{{ session('status') }}</p>
    @endif

    <p class="mb-3 text-xs text-muted" data-signed-in-as>
        {{ __('You are in Nexo Agenda as :email', ['email' => $user->email]) }}
    </p>

    <h1 class="mb-1 text-xl font-bold">{{ __('Create your business') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('First step: to use the schedule, create your business. It takes four fields and you can change them later.') }}</p>

    <form method="POST" action="{{ route('onboarding.store') }}" class="space-y-4">
        @csrf

        {{-- Where the page will live, shown while typing, and that it starts as
             a draft (H-nexoagenda-04): before, the page went public at an
             address nobody had been shown. --}}
        <div x-data="slugPreview(@js(old('business_name', '')))">
            <x-field :label="__('Business name')" name="business_name" required x-model="name" aria-describedby="business_name-url" />
            <p id="business_name-url" class="mt-1 text-xs text-muted">
                {{ __('Your booking page will be at') }}
                <span class="break-all font-medium text-ink">{{ preg_replace('#^https?://#', '', url('/')) }}/<span x-text="slug">{{ \Illuminate\Support\Str::slug(old('business_name', '')) ?: 'negocio' }}</span></span>.
                {{ __('It starts as a draft: nobody sees it until you publish it, and until then you can change its address in Settings.') }}
            </p>
        </div>
        <x-select :label="__('Category')" name="category" required :placeholder="__('Choose a category')"
                  :options="collect(config('nexo.categories'))->mapWithKeys(fn ($c) => [$c => __('nexo.categories.'.$c)])" />
        <x-city-field />
        <x-phone-field :label="__('WhatsApp (optional)')" name="whatsapp_phone" :hint="__('It shows on your booking page so clients can write to you.')" />

        <x-button>{{ __('Create business') }}</x-button>
    </form>

    <div class="mt-6 flex flex-col items-center gap-1 border-t border-line pt-4 text-sm">
        <a href="{{ $exitUrl }}" class="inline-flex min-h-11 items-center font-medium text-link hover:underline" data-onboarding-exit>{{ $exitLabel }}</a>
        <form method="POST" action="{{ config('nexo-sso.enabled') ? route('nexo-sso.logout') : route('logout') }}">
            @csrf
            <button type="submit" class="inline-flex min-h-11 items-center text-muted hover:underline">{{ __('Sign out') }}</button>
        </form>
    </div>
</x-guest-layout>
