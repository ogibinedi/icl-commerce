<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNavigationMenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_super_admin ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:80', 'regex:/^fa-(?:solid|regular|brands)\s+fa-[a-z0-9-]+$/'],
            'url' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! SafeUrl::isValid(is_string($value) ? $value : null)) {
                        $fail('URL menu wajib berupa path lokal (/...) atau URL HTTP/HTTPS yang valid.');
                    }
                },
            ],
            'allowed_roles' => ['nullable', 'array'],
            'allowed_roles.*' => ['string', Rule::in(['super_admin', 'owner', 'admin', 'staff'])],
            'open_in_new_tab' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
