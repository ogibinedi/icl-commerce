<?php

namespace App\Http\Requests\Api\V1\Account;

use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'label' => is_string($this->input('label')) ? trim($this->input('label')) : $this->input('label'),
            'recipient_name' => is_string($this->input('recipient_name')) ? trim($this->input('recipient_name')) : $this->input('recipient_name'),
            'phone' => PhoneNormalizer::normalize(is_string($this->input('phone')) ? $this->input('phone') : null),
            'address_line' => is_string($this->input('address_line')) ? trim($this->input('address_line')) : $this->input('address_line'),
            'province' => is_string($this->input('province')) ? trim($this->input('province')) : $this->input('province'),
            'city' => is_string($this->input('city')) ? trim($this->input('city')) : $this->input('city'),
            'district' => is_string($this->input('district')) ? trim($this->input('district')) : $this->input('district'),
            'postal_code' => is_string($this->input('postal_code')) ? trim($this->input('postal_code')) : $this->input('postal_code'),
            'destination_code' => is_string($this->input('destination_code')) ? trim($this->input('destination_code')) : $this->input('destination_code'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:60'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^628[1-9][0-9]{7,11}$/'],
            'address_line' => ['required', 'string', 'max:500'],
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:15'],
            'destination_code' => ['required', 'string', 'max:64'],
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
