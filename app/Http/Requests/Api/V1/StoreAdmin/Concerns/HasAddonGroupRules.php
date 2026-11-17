<?php

namespace App\Http\Requests\Api\V1\StoreAdmin\Concerns;

use Illuminate\Validation\Rule;

trait HasAddonGroupRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function addonGroupRules(): array
    {
        return [
            'addon_groups' => ['nullable', 'array', 'max:20'],
            'addon_groups.*.name' => ['required_with:addon_groups', 'string', 'max:120'],
            'addon_groups.*.is_required' => ['nullable', 'boolean'],
            'addon_groups.*.selection_mode' => ['nullable', 'string', Rule::in(['single', 'multiple'])],
            'addon_groups.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'addon_groups.*.options' => ['required_with:addon_groups', 'array', 'min:1', 'max:50'],
            'addon_groups.*.options.*.label' => ['required', 'string', 'max:150'],
            'addon_groups.*.options.*.condition_label' => ['nullable', 'string', 'max:40'],
            'addon_groups.*.options.*.price' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'addon_groups.*.options.*.weight_grams' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'addon_groups.*.options.*.linked_variant_id' => ['nullable', 'integer'],
            'addon_groups.*.options.*.is_default' => ['nullable', 'boolean'],
            'addon_groups.*.options.*.is_active' => ['nullable', 'boolean'],
            'addon_groups.*.options.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
