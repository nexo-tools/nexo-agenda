<x-guest-layout :title="__('Create your business')">
    @if (session('status'))
        <p class="nexo-flash mb-4" role="status">{{ session('status') }}</p>
    @endif

    <h1 class="mb-1 text-xl font-bold">{{ __('Create your business') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('One last step: tell us about your business to start taking bookings.') }}</p>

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
        <x-select :label="__('Category')" name="category"
                  :options="collect(config('nexo.categories'))->mapWithKeys(fn ($c) => [$c => __('nexo.categories.'.$c)])" />
        <x-field :label="__('City')" name="city" required />
        <x-field :label="__('WhatsApp (optional)')" name="whatsapp_phone" type="tel" autocomplete="tel" />

        <x-button>{{ __('Create business') }}</x-button>
    </form>

    <form method="POST" action="{{ config('nexo-sso.enabled') ? route('nexo-sso.logout') : route('logout') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-sm text-muted hover:underline">{{ __('Sign out') }}</button>
    </form>
</x-guest-layout>
