<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use App\Enums\ProductType;
use App\Http\Requests\Api\V1\StoreAdmin\Concerns\HasAddonGroupRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    use HasAddonGroupRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'product_type' => ['nullable', Rule::enum(ProductType::class)],
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220'],
            'description' => ['nullable', 'string', 'max:20000'],
            'preorder_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'is_active' => ['nullable', 'boolean'],
            'specifications' => ['nullable', 'array'],
            'variants' => ['required', 'array', 'min:1', 'max:100'],
            'variants.*.sku' => ['required', 'string', 'max:100'],
            'variants.*.price' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'variants.*.weight_grams' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.length_cm' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'variants.*.width_cm' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'variants.*.height_cm' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'variants.*.initial_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.is_active' => ['nullable', 'boolean'],
            'variants.*.options' => ['nullable', 'array'],
        ], $this->addonGroupRules());
    }
}
