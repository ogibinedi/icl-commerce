<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NavigationMenu extends Model
{
    public const LOCATION_STOREFRONT_HEADER = 'storefront_header';

    public const LOCATION_STOREFRONT_FOOTER = 'storefront_footer';

    public const LOCATION_ADMIN_SIDEBAR_PLATFORM = 'admin_sidebar_platform';

    public const LOCATION_ADMIN_SIDEBAR_STORE = 'admin_sidebar_store';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'location',
        'menu_key',
        'label',
        'icon',
        'url',
        'allowed_roles',
        'open_in_new_tab',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allowed_roles' => 'array',
            'open_in_new_tab' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
