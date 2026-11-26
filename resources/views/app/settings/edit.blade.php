<x-app-layout :title="__('Business settings')">
    <x-slot:title>{{ __('Settings') }}</x-slot:title>

    <h1 class="text-2xl font-bold">{{ __('Business settings') }}</h1>

    <x-page-publication :business="$business" class="mt-6 max-w-lg" />

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="mt-6 max-w-lg space-y-4">
        @csrf
        @method('PUT')

        <x-field :label="__('Business name')" name="name" :value="$business->name" required />

        {{-- The address can change only while the page is a draft: once it is
             published the link may already be in clients' hands. --}}
        @if ($business->isPublished())
            <div>
                <p class="mb-1 block text-sm font-medium">{{ __('Page address') }}</p>
                <p class="break-all text-sm">{{ url('/'.$business->slug) }}</p>
                <p class="mt-1 text-xs text-muted">{{ __('To change it, unpublish the page first: the links you already shared would stop working.') }}</p>
            </div>
        @else
            <div>
                <label for="slug" class="mb-1 block text-sm font-medium">{{ __('Page address') }}</label>
                <div class="flex items-stretch overflow-hidden rounded-lg border border-control bg-surface shadow-sm focus-within:border-brand-500 focus-within:ring-1 focus-within:ring-brand-500">
                    <span class="flex items-center bg-bg-subtle px-3 text-sm text-muted">{{ preg_replace('#^https?://#', '', url('/')) }}/</span>
                    <input id="slug" name="slug" type="text" value="{{ old('slug', $business->slug) }}" required maxlength="60"
                           autocapitalize="none" spellcheck="false" aria-describedby="slug-hint{{ $errors->has('slug') ? ' slug-error' : '' }}"
                           @error('slug') aria-invalid="true" @enderror
                           class="min-w-0 flex-1 border-0 bg-transparent text-ink focus:ring-0">
                </div>
                <p id="slug-hint" class="mt-1 text-xs text-muted">{{ __('Lowercase letters, numbers and hyphens. You can change it while the page is a draft.') }}</p>
                @error('slug')
                    <p id="slug-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>
        @endif
        <x-select :label="__('Category')" name="category" :selected="$business->category"
                  :options="collect(config('nexo.categories'))->mapWithKeys(fn ($c) => [$c => __('nexo.categories.'.$c)])" />
        <x-city-field :value="$business->city" />
        <x-field :label="__('Address (optional)')" name="address" :value="$business->address" />
        <x-phone-field :label="__('WhatsApp (optional)')" name="whatsapp_phone" :value="$business->whatsapp_phone" :hint="__('It shows on your booking page so clients can write to you.')" />

        <div>
            <label for="description" class="mb-1 block text-sm font-medium">{{ __('Description (optional)') }}</label>
            <textarea id="description" name="description" rows="3" maxlength="500"
                      class="w-full rounded-lg border-control bg-surface text-ink shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old('description', $business->description) }}</textarea>
            @error('description')
                <p class="mt-1 text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        <fieldset class="rounded-2xl border border-line p-4">
            <legend class="px-1 text-sm font-semibold">{{ __('Your brand on the public page') }}</legend>

            <div class="flex items-center gap-3">
                <div>
                    <label for="brand_color" class="mb-1 block text-sm font-medium">{{ __('Accent color') }}</label>
                    <input type="color" id="brand_color" name="brand_color"
                           value="{{ old('brand_color', $business->brand_color ?? '#0f766e') }}"
                           class="h-10 w-16 cursor-pointer rounded border-control">
                    @error('brand_color')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex-1">
                    <label for="logo" class="mb-1 block text-sm font-medium">{{ __('Logo (optional, max 1 MB)') }}</label>
                    <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml"
                           class="block w-full text-sm text-muted file:mr-3 file:rounded-lg file:border-0 file:bg-primary-subtle file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-subtle-fg">
                    @error('logo')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            @if ($business->logo_path)
                <div class="mt-3 flex items-center gap-3">
                    <img src="{{ Storage::url($business->logo_path) }}" alt="{{ __('Current logo') }}" class="h-12 w-12 rounded-lg object-contain">
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="remove_logo" value="1" class="rounded border-control text-brand-600 focus:ring-brand-500">
                        {{ __('Remove logo') }}
                    </label>
                </div>
            @endif
        </fieldset>

        <label class="flex items-start gap-2 text-sm">
            <input type="hidden" name="in_directory" value="0">
            <input type="checkbox" name="in_directory" value="1" @checked(old('in_directory', $business->in_directory))
                   class="mt-0.5 rounded border-control text-brand-600 focus:ring-brand-500">
            <span>
                {{ __('Appear in the public directory') }}
                <span class="block text-xs text-muted">
                    {{ __('Your business will be findable in /explorar by category and city. Free, no commissions.') }}
                    @unless ($business->isPublished())
                        {{ __('It shows up there once your page is published.') }}
                    @endunless
                </span>
            </span>
        </label>

        <x-button>{{ __('Save settings') }}</x-button>
    </form>

    {{-- Delete (H-nexoagenda-04). Blocked while confirmed appointments are
         still ahead: the clients would lose them without a word. Unpublishing
         is the reversible way out and is offered right there. --}}
    @php($upcoming = $business->upcomingBookingsCount())
    <section class="mt-10 max-w-lg rounded-2xl border border-danger p-4" aria-labelledby="delete-business-heading" data-delete-business>
        <h2 id="delete-business-heading" class="font-semibold text-danger">{{ __('Delete business') }}</h2>
        <p class="mt-2 text-sm text-muted">
            {{ __('Deletes your page, services, team, schedules, appointments, client history and statistics. This cannot be undone. Your account stays, and you can create another business later.') }}
        </p>

        @if ($upcoming > 0)
            <p class="nexo-flash nexo-flash--warning mt-3" role="status">
                {{ trans_choice('You have :count upcoming appointment. Cancel it from the schedule first (the client gets an email), or unpublish the page instead.|You have :count upcoming appointments. Cancel them from the schedule first (each client gets an email), or unpublish the page instead.', $upcoming) }}
            </p>
        @else
            <form method="POST" action="{{ route('settings.destroy') }}" class="mt-3 space-y-3"
                  x-data x-on:submit="if (! confirm(@js(__('Delete the business and all its data? This cannot be undone.')))) $event.preventDefault()">
                @csrf
                @method('DELETE')
                <div>
                    <label for="confirm_name" class="mb-1 block text-sm font-medium">
                        {{ __('To confirm, type the business name: :name', ['name' => $business->name]) }}
                    </label>
                    <input id="confirm_name" name="confirm_name" type="text" required autocomplete="off"
                           @if ($errors->delete->has('confirm_name')) aria-invalid="true" aria-describedby="confirm_name-error" @endif
                           class="w-full rounded-lg border-control bg-surface text-ink shadow-sm focus:border-brand-500 focus:ring-brand-500">
                    @if ($errors->delete->has('confirm_name'))
                        <p id="confirm_name-error" class="mt-1 text-sm text-danger">{{ $errors->delete->first('confirm_name') }}</p>
                    @endif
                </div>
                <x-button variant="danger" size="inline">{{ __('Delete business') }}</x-button>
            </form>
        @endif
    </section>
</x-app-layout>
