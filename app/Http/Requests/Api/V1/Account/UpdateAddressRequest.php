<?php

namespace App\Http\Requests\Api\V1\Account;

use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $fields = [];
        foreach (['label', 'recipient_name', 'address_line', 'province', 'city', 'district', 'postal_code', 'destination_code'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $fields[$field] = trim((string) $this->input($field));
            }
        }

        if ($this->has('phone')) {
            $fields['phone'] = PhoneNormalizer::normalize(is_string($this->input('phone')) ? $this->input('phone') : null);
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
            'label' => ['sometimes', 'required', 'string', 'max:60'],
            'recipient_name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['sometimes', 'required', 'string', 'regex:/^628[1-9][0-9]{7,11}$/'],
            'address_line' => ['sometimes', 'required', 'string', 'max:500'],
            'province' => ['sometimes', 'required', 'string', 'max:100'],
            'city' => ['sometimes', 'required', 'string', 'max:100'],
            'district' => ['sometimes', 'required', 'string', 'max:100'],
            'postal_code' => ['sometimes', 'required', 'string', 'max:15'],
            'destination_code' => ['sometimes', 'required', 'string', 'max:64'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Format nomor telepon penerima tidak valid (gunakan nomor Indonesia 08xx / 628xx).',
        ];
    }
}
