<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\StoreStatus;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
        if ($this->has('owner_email') && is_string($this->input('owner_email'))) {
            $fields['owner_email'] = strtolower(trim((string) $this->input('owner_email')));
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
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'status' => ['sometimes', Rule::enum(StoreStatus::class)],
            'origin_destination_code' => ['nullable', 'string', 'max:64'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
            'supports_pickup' => ['sometimes', 'boolean'],
            'owner_email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }
}
