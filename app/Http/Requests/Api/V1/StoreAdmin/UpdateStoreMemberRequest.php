<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use App\Enums\StoreRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStoreMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('role'))) {
            $this->merge([
                'role' => strtolower(trim((string) $this->input('role'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => ['sometimes', Rule::enum(StoreRole::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
