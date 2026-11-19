<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use App\Enums\StoreRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertStoreMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->input('email')) ? strtolower(trim((string) $this->input('email'))) : $this->input('email'),
            'role' => is_string($this->input('role')) ? strtolower(trim((string) $this->input('role'))) : $this->input('role'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(StoreRole::class)],
        ];
    }
}
