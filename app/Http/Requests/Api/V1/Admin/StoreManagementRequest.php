<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\StoreStatus;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManagementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim((string) $this->input('name')) : $this->input('name'),
            'slug' => is_string($this->input('slug')) ? strtolower(trim((string) $this->input('slug'))) : $this->input('slug'),
            'origin_destination_code' => is_string($this->input('origin_destination_code'))
                ? trim((string) $this->input('origin_destination_code'))
                : $this->input('origin_destination_code'),
            'owner_email' => is_string($this->input('owner_email'))
                ? strtolower(trim((string) $this->input('owner_email')))
                : $this->input('owner_email'),
            'phone' => is_string($this->input('phone'))
                ? PhoneNormalizer::normalize((string) $this->input('phone'))
                : $this->input('phone'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'regex:/^[a-z0-9-]+$/'],
            'status' => ['sometimes', Rule::enum(StoreStatus::class)],
            'origin_destination_code' => ['nullable', 'string', 'max:64'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
            'supports_pickup' => ['sometimes', 'boolean'],
            'owner_email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }
}
