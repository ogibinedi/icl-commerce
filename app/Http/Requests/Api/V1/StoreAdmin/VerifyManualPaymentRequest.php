<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use Illuminate\Foundation\Http\FormRequest;

class VerifyManualPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
