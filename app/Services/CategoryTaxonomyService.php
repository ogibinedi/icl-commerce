<?php

namespace App\Services;

use App\Enums\AttributeInputType;
use App\Models\AttributeOption;
use App\Models\CatalogAttribute;
use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryTaxonomyService
{
    /**
     * @return Collection<int, Category>
     */
    public function listTree(): Collection
    {
        return Category::query()
            ->whereNull('parent_id')
            ->with(['children.attributes.options', 'attributes.options'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCategory(array $data): Category
    {
        $slug = $this->resolveUniqueCategorySlug($data['slug'] ?? $data['name']);

        $category = DB::transaction(fn (): Category => Category::query()->create([
            'parent_id' => $data['parent_id'] ?? null,
            'name' => $data['name'],
            'slug' => $slug,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
        ]));

        Cache::forget('seo:sitemap:xml:v1');

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCategory(Category $category, array $data): Category
    {
        if (isset($data['parent_id']) && (int) $data['parent_id'] === $category->id) {
            throw ValidationException::withMessages([
                'parent_id' => ['Kategori tidak boleh menjadi induk bagi dirinya sendiri.'],
            ]);
        }

        if (isset($data['slug'])) {
            $slug = Str::slug((string) $data['slug']);
            $exists = Category::query()
                ->where('slug', $slug)
                ->where('id', '!=', $category->id)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'slug' => ['Slug kategori sudah digunakan.'],
                ]);
            }

            $data['slug'] = $slug;
        }

        $updated = DB::transaction(function () use ($category, $data): Category {
            $category->fill($data)->save();

            return $category->refresh();
        });

        Cache::forget('seo:sitemap:xml:v1');

        return $updated;
    }

    /**
     * @return Collection<int, CatalogAttribute>
     */
    public function listAttributes(): Collection
    {
        return CatalogAttribute::query()
            ->with('options')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAttribute(array $data): CatalogAttribute
    {
        return DB::transaction(function () use ($data): CatalogAttribute {
            $attribute = CatalogAttribute::query()->create([
                'code' => strtolower(trim((string) $data['code'])),
                'name' => $data['name'],
                'input_type' => $data['input_type'],
                'unit' => $data['unit'] ?? null,
                'is_variant' => (bool) ($data['is_variant'] ?? false),
                'is_filterable' => (bool) ($data['is_filterable'] ?? false),
            ]);

            if (! empty($data['options']) && is_array($data['options'])) {
                foreach ($data['options'] as $index => $option) {
                    AttributeOption::query()->create([
                        'attribute_id' => $attribute->id,
                        'code' => strtolower(trim((string) $option['code'])),
                        'value' => $option['value'],
                        'sort_order' => $option['sort_order'] ?? ($index + 1),
                    ]);
                }
            }

            return $attribute->load('options');
        });
    }

    /**
     * @param  list<array{attribute_id: int, is_required?: bool, sort_order?: int}>  $assignments
     */
    public function syncCategoryAttributes(Category $category, array $assignments): Category
    {
        $syncPayload = [];
        foreach ($assignments as $index => $item) {
            $syncPayload[(int) $item['attribute_id']] = [
                'is_required' => (bool) ($item['is_required'] ?? false),
                'sort_order' => (int) ($item['sort_order'] ?? ($index + 1)),
            ];
        }

        DB::transaction(function () use ($category, $syncPayload): void {
            $category->attributes()->sync($syncPayload);
        });

        return $category->load('attributes.options');
    }

    /**
     * Add a new option to an existing select attribute idempotently for store catalog customization.
     */
    public function addAttributeOption(string $attributeCode, string $value, ?string $explicitCode = null): AttributeOption
    {
        $attribute = CatalogAttribute::query()
            ->where('code', strtolower(trim($attributeCode)))
            ->first();

        if ($attribute === null) {
            abort(404, 'Atribut tidak ditemukan.');
        }

        if ($attribute->input_type !== AttributeInputType::SELECT) {
            throw ValidationException::withMessages([
                'attribute' => ['Hanya atribut bertipe pilihan (select) yang mendukung penambahan opsi.'],
            ]);
        }

        $cleanValue = trim($value);
        $resolvedCode = Str::slug($explicitCode !== null && trim($explicitCode) !== '' ? $explicitCode : $cleanValue);
        if ($cleanValue === '' || $resolvedCode === '') {
            throw ValidationException::withMessages([
                'value' => ['Nilai opsi atribut wajib diisi dan mengandung karakter valid.'],
            ]);
        }

        return DB::transaction(function () use ($attribute, $resolvedCode, $cleanValue): AttributeOption {
            $existing = AttributeOption::query()
                ->where('attribute_id', $attribute->id)
                ->where('code', $resolvedCode)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $nextOrder = (int) AttributeOption::query()
                ->where('attribute_id', $attribute->id)
                ->max('sort_order') + 1;

            return AttributeOption::query()->create([
                'attribute_id' => $attribute->id,
                'code' => $resolvedCode,
                'value' => $cleanValue,
                'sort_order' => $nextOrder,
            ]);
        });
    }

    private function resolveUniqueCategorySlug(string $source): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'kategori';
        }

        $slug = $base;
        $counter = 2;
        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
