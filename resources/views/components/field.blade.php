@props(['label', 'name', 'type' => 'text', 'value' => null, 'required' => false, 'autocomplete' => null])

{{-- A hint passed as aria-describedby is merged with the error id, never
     repeated as a second attribute (the browser would keep only the first). --}}
@php
    $describedBy = trim(implode(' ', array_filter([
        $attributes->get('aria-describedby'),
        $errors->has($name) ? $name.'-error' : null,
    ])));
@endphp

<div>
    <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
           value="{{ $type !== 'password' ? old($name, $value) : '' }}"
           @if ($required) required @endif
           @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
           @error($name) aria-invalid="true" @enderror
           @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
           {{ $attributes->except('aria-describedby')->class([
               'w-full rounded-lg border-control bg-surface text-ink shadow-sm focus:border-brand-500 focus:ring-brand-500',
           ]) }}>
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
    @enderror
</div>
