{{-- A phone with its country (copied from nexoevents' phone-field, PLAN 10.16,
     and adapted: any field name, an optional stored value to edit, an
     optional hint). The country comes first, starting on the instance's, then
     the number. One visible label for the pair; the selector is named for
     screen readers on its own. Stacked on a phone, so "Argentina (+54)" is
     never clipped; side by side from sm up. A number typed with "+" keeps its
     own country whatever the selector says. The selector posts as
     "<name>_country" (App\Support\Phone::rules). --}}
@props(['label', 'name', 'value' => null, 'hint' => null])

@php
    $countries = \App\Support\Phone::countryOptions();
    $default = (string) array_key_first($countries);
    $stored = \App\Support\Phone::forInput($value);
    $countryField = $name.'_country';
    $selected = (string) old($countryField, $stored['country']);
    $hasError = $errors->has($name) || $errors->has($countryField);
    $describedBy = trim(($hint !== null ? $name.'-hint' : '').($hasError ? ' '.$name.'-error' : ''));
    $control = 'rounded-lg border-control bg-surface text-ink shadow-sm focus:border-brand-500 focus:ring-brand-500';
@endphp
<div data-phone-field="{{ $name }}">
    <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <div class="flex flex-col gap-2 sm:flex-row">
        <label for="{{ $countryField }}" class="sr-only">{{ __('Phone country') }}</label>
        <select id="{{ $countryField }}" name="{{ $countryField }}"
                @if ($errors->has($countryField)) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
                class="{{ $control }} w-full sm:w-44 sm:shrink-0">
            <option value="{{ $default }}" @selected($selected === $default)>{{ $countries[$default] }}</option>
            <optgroup label="{{ __('All countries') }}">
                @foreach ($countries as $code => $option)
                    @continue($code === $default)
                    <option value="{{ $code }}" @selected($selected === $code)>{{ $option }}</option>
                @endforeach
            </optgroup>
        </select>
        <input id="{{ $name }}" name="{{ $name }}" type="tel" autocomplete="tel" inputmode="tel" maxlength="{{ \App\Support\Phone::MAX }}"
               value="{{ old($name, $stored['number']) }}"
               @if ($errors->has($name)) aria-invalid="true" @endif
               @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
               class="{{ $control }} w-full sm:min-w-0 sm:flex-1">
    </div>
    @if ($hint !== null)
        <p id="{{ $name }}-hint" class="mt-1 text-xs text-muted">{{ $hint }}</p>
    @endif
    @if ($hasError)
        <p id="{{ $name }}-error" class="mt-1 text-sm text-danger">{{ $errors->first($name) ?: $errors->first($countryField) }}</p>
    @endif
</div>
