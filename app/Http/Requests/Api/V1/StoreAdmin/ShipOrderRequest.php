<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use Illuminate\Foundation\Http\FormRequest;

class ShipOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        if (is_string($this->input('courier'))) {
            $merged['courier'] = strtolower(trim((string) $this->input('courier')));
        }
        if (is_string($this->input('tracking_number'))) {
            $merged['tracking_number'] = trim((string) $this->input('tracking_number'));
        }
        if (is_string($this->input('service'))) {
            $merged['service'] = trim((string) $this->input('service'));
        }
        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'courier' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            'tracking_number' => ['required', 'string', 'min:4', 'max:100'],
            'service' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
