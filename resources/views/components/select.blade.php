@props(['label', 'name', 'options', 'selected' => null, 'placeholder' => null])

{{-- placeholder: an empty first option ("Choose a category") that starts
     selected when there is no value yet, so a required choice is never made
     for the person by whatever happens to be first (H-nexoagenda-14). --}}
@php($current = old($name, $selected))

<div>
    <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}"
            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
            {{ $attributes->class([
                'w-full rounded-lg border-control bg-surface text-ink shadow-sm focus:border-brand-500 focus:ring-brand-500',
            ]) }}>
        @if ($placeholder !== null)
            <option value="" disabled @selected($current === null || $current === '')>{{ $placeholder }}</option>
        @endif
        @foreach ($options as $key => $option)
            <option value="{{ $key }}" @selected($current == $key)>{{ $option }}</option>
        @endforeach
    </select>
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
    @enderror
</div>
