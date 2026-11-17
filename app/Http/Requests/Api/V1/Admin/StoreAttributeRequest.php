<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\AttributeInputType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAttributeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_super_admin;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:attributes,code'],
            'name' => ['required', 'string', 'max:120'],
            'input_type' => ['required', Rule::enum(AttributeInputType::class)],
            'unit' => ['nullable', 'string', 'max:32'],
            'is_variant' => ['nullable', 'boolean'],
            'is_filterable' => ['nullable', 'boolean'],
            'options' => ['nullable', 'array'],
            'options.*.code' => ['required_with:options', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
            'options.*.value' => ['required_with:options', 'string', 'max:120'],
            'options.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
