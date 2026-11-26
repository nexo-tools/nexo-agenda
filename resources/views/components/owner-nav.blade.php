{{-- Nexo Agenda's own navigation: the `nav` slot of <x-nexo-header> (chrome v2).
     On a computer it sits in the header; on a phone, inside the sheet.

     Every layout passes it for an owner who already has a business, not only
     the panel: the header with a session is the same on every page (STANDARD
     «Header», HeaderEverywhereTest), so from the help center or the legal pages
     the schedule is still one click away. A guest, or an owner still in the
     onboarding, gets no nav (those routes would only send them back there). --}}
<x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">{{ __('Schedule') }}</x-nav-link>
<x-nav-link :href="route('services.index')" :active="request()->routeIs('services.*')">{{ __('Services') }}</x-nav-link>
<x-nav-link :href="route('professionals.index')" :active="request()->routeIs('professionals.*')">{{ __('Team') }}</x-nav-link>
<x-nav-link :href="route('clients.index')" :active="request()->routeIs('clients.*')">{{ __('Clients') }}</x-nav-link>
<x-nav-link :href="route('stats')" :active="request()->routeIs('stats')">{{ __('Statistics') }}</x-nav-link>
<x-nav-link :href="route('reviews.index')" :active="request()->routeIs('reviews.*')">{{ __('Reviews') }}</x-nav-link>
<x-nav-link :href="route('settings.edit')" :active="request()->routeIs('settings.*')">{{ __('Settings') }}</x-nav-link>
