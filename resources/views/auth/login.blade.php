{{-- Sign-in, chrome v2: «Continuar con Nexo ID» first and primary when SSO is
     on (x-nexo-sign-in-options, STANDARD «Login», LoginNexoIdFirstTest); the
     local form follows as the secondary way in, with a ghost submit so the
     screen has one violet button. The auth mode (NEXO_AUTH_MODE) decides
     whether the local form shows, folds or disappears; «Recordarme» only where
     NexoChrome::allowsRemember() says so (and LoginRequest asks the same). --}}
@php($ssoFirst = \App\Support\NexoChrome::ssoSignInUrl() !== null)
<x-guest-layout :title="__('Sign in')">
    <h1 class="mb-6 text-xl font-semibold">{{ __('Sign in to your account') }}</h1>

    @if (session('status'))
        <p class="nexo-flash mb-4" role="status">{{ session('status') }}</p>
    @endif

    @if (config('nexo-sso.enabled'))
        {{-- While «Ya tengo una cuenta con otro email» waits, says which Nexo ID
             this password sign-in will offer to join. --}}
        <x-nexo-sso.link-notice class="mb-4" />
    @endif

    {{-- password-open: after «Ya tengo una cuenta con otro email» (transition)
         the person came to type a password, so the fold starts open. --}}
    <x-nexo-sign-in-options :password-open="\App\Services\NexoSso\NexoSsoNewAccount::awaitsPasswordSignIn(request())">
        <form method="POST" action="{{ route('login') }}" class="space-y-4"
              x-data="{ sending: false }" @submit="$nextTick(() => sending = true)">
            @csrf

            <x-field :label="__('Email')" name="email" type="email" required autocomplete="username" />
            <x-field :label="__('Password')" name="password" type="password" required autocomplete="current-password" />

            @if (\App\Support\NexoChrome::allowsRemember())
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="remember" class="rounded border-control text-brand-600 focus:ring-brand-500">
                    {{ __('Remember me') }}
                </label>
            @endif

            @if ($ssoFirst)
                <button type="submit" class="nexo-btn nexo-btn--ghost w-full" :disabled="sending" :aria-busy="sending">{{ __('Sign in') }}</button>
            @else
                <x-button ::disabled="sending" ::aria-busy="sending">{{ __('Sign in') }}</x-button>
            @endif

            <p class="text-center text-sm">
                <a href="{{ route('password.request') }}" class="inline-flex min-h-11 items-center text-brand-700 hover:underline dark:text-brand-400">
                    {{ __('Forgot your password?') }}
                </a>
            </p>
        </form>
    </x-nexo-sign-in-options>
</x-guest-layout>
