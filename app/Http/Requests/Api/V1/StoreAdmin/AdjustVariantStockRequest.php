<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustVariantStockRequest extends FormRequest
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
            'delta' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'reason' => ['required', 'string', Rule::in(['admin_restock', 'admin_damage', 'admin_adjustment'])],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
