<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'professional_id' => ['required', 'integer'],
            'start' => ['required', 'date_format:Y-m-d H:i'],
            'client_name' => ['required', 'string', 'max:255'],
            'client_email' => ['required', 'email', 'max:255'],
            // With its country, read as a number that country hands out and
            // stored as E.164 (App\Support\Phone).
            ...Phone::rules('client_phone', $this),
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return Phone::messages('client_phone');
    }

    /** The client's phone to store: E.164, or null when left empty. */
    public function clientPhone(): ?string
    {
        return Phone::fromRequest($this, 'client_phone');
    }

    // Field names live in lang/{locale}/validation.php under 'attributes'.
}
