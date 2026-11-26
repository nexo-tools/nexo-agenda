{{-- City, free text with the cities already listed in the directory as
     suggestions (H-nexoagenda-14). The directory filters by exact city, so
     "Palermo" and "palermo, caba" used to become two cities; offering the
     existing spelling first keeps them one. Only cities of published,
     listed businesses are suggested — those are public already. --}}
@props(['value' => null])

@php($cities = \App\Models\Business::directoryCities())

<div>
    <x-field :label="__('City')" name="city" :value="$value" required autocomplete="address-level2"
             list="city-options" aria-describedby="city-hint" />
    <p id="city-hint" class="mt-1 text-xs text-muted">{{ __('Write it the way your clients would look for it; if it shows up in the list, choose it from there.') }}</p>
    @if ($cities->isNotEmpty())
        <datalist id="city-options">
            @foreach ($cities as $city)
                <option value="{{ $city }}"></option>
            @endforeach
        </datalist>
    @endif
</div>
