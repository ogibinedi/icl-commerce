<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use App\Enums\StoreRole;
use App\Support\PhoneNormalizer;
use App\Support\StoreContext;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStoreProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return StoreContext::roleFromRequest($this) === StoreRole::OWNER;
    }

    protected function prepareForValidation(): void
    {
        $fields = [];
        if ($this->has('name') && is_string($this->input('name'))) {
            $fields['name'] = trim((string) $this->input('name'));
        }
        if ($this->has('origin_destination_code') && is_string($this->input('origin_destination_code'))) {
            $fields['origin_destination_code'] = trim((string) $this->input('origin_destination_code'));
        }
        if ($this->has('contact_email') && is_string($this->input('contact_email'))) {
            $fields['contact_email'] = strtolower(trim((string) $this->input('contact_email')));
        }
        if ($this->has('phone') && is_string($this->input('phone'))) {
            $fields['phone'] = PhoneNormalizer::normalize((string) $this->input('phone'));
        }

        if ($fields !== []) {
            $this->merge($fields);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'origin_destination_code' => ['required', 'string', 'max:64'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:1000'],
            'announcement_text' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'contact_email' => ['nullable', 'string', 'email', 'max:120'],
            'supports_pickup' => ['sometimes', 'boolean'],
        ];
    }
}
