<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use Illuminate\Foundation\Http\FormRequest;

class PackOrderRequest extends FormRequest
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
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
