<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSiteSettingsRequest extends FormRequest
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
            'site_name' => ['required', 'string', 'max:80'],
            'site_tagline' => ['nullable', 'string', 'max:120'],
            'announcement_enabled' => ['required', 'boolean'],
            'announcement_badge' => ['nullable', 'string', 'max:40'],
            'announcement_text' => ['nullable', 'string', 'max:255'],
            'announcement_cta_label' => ['nullable', 'string', 'max:60'],
            'announcement_cta_url' => [
                'nullable',
                'string',
                'max:255',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && trim((string) $value) !== '' && ! SafeUrl::isValid((string) $value)) {
                        $fail('URL tombol pengumuman harus berupa path lokal (/...) atau URL HTTP/HTTPS yang valid.');
                    }
                },
            ],
            'footer_description' => ['nullable', 'string', 'max:500'],
            'footer_copyright' => ['nullable', 'string', 'max:120'],
            'support_email' => ['nullable', 'string', 'email', 'max:120'],
            'support_phone' => ['nullable', 'string', 'max:40'],
            'newsletter_enabled' => ['required', 'boolean'],
            'newsletter_title' => ['nullable', 'string', 'max:120'],
            'newsletter_subtitle' => ['nullable', 'string', 'max:255'],
        ];
    }
}
