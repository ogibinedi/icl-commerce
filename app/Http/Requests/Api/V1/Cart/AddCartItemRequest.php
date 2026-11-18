<?php

namespace App\Http\Requests\Api\V1\Cart;

use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $trimmed = trim($this->input('note'));
            $this->merge(['note' => $trimmed !== '' ? $trimmed : null]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', 'min:1'],
            'qty' => ['required', 'integer', 'min:1', 'max:999'],
            'addon_option_ids' => ['sometimes', 'array', 'max:50'],
            'addon_option_ids.*' => ['integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
