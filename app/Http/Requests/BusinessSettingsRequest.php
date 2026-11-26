<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BusinessSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $business = $this->user()?->business;

        return [
            'name' => ['required', 'string', 'max:255'],
            // The page address can change only while it is a draft: once
            // published, the link may already be in clients' hands, and a new
            // address would break it. The controller ignores it otherwise.
            'slug' => [
                'sometimes', 'required', 'string', 'max:60',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(config('nexo.reserved_slugs')),
                Rule::unique('businesses', 'slug')->ignore($business?->id),
            ],
            'category' => ['required', Rule::in(config('nexo.categories'))],
            'city' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            ...Phone::rules('whatsapp_phone', $this),
            'description' => ['nullable', 'string', 'max:500'],
            'brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
            'in_directory' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...Phone::messages('whatsapp_phone'),
            'slug.regex' => __('Use only lowercase letters, numbers and hyphens (no spaces or accents).'),
            'slug.not_in' => __('That address is reserved. Choose another one.'),
            'slug.unique' => __('That address is already taken. Choose another one.'),
        ];
    }

    // Field names live in lang/{locale}/validation.php under 'attributes'.
}
