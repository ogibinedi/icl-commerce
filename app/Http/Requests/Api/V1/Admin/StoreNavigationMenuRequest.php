<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Models\NavigationMenu;
use App\Support\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNavigationMenuRequest extends FormRequest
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
            'location' => [
                'required',
                'string',
                Rule::in([
                    NavigationMenu::LOCATION_STOREFRONT_HEADER,
                    NavigationMenu::LOCATION_STOREFRONT_FOOTER,
                    NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM,
                    NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE,
                ]),
            ],
            'label' => ['required', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:80', 'regex:/^fa-(?:solid|regular|brands)\s+fa-[a-z0-9-]+$/'],
            'url' => [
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
