<?php

namespace App\Http\Requests\Api\V1\StoreAdmin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProductImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxKb = (int) config('commerce.catalog.image_max_kb', 5120);

        return [
            'image' => [
                'nullable',
                'file',
                'mimes:jpeg,jpg,png,webp',
                'max:'.$maxKb,
                'dimensions:min_width=100,min_height=100,max_width=8000,max_height=8000',
            ],
            'variant_id' => ['sometimes', 'nullable', 'integer'],
            'is_primary' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasFile('image') && ! $this->hasAny(['variant_id', 'is_primary', 'sort_order'])) {
                    $validator->errors()->add(
                        'image',
                        'Unggah berkas gambar baru atau kirim atribut gambar yang ingin diperbarui.',
                    );
                }
            },
        ];
    }
}
