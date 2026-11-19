<?php

namespace App\Services;

use App\Enums\AttributeInputType;
use App\Enums\ProductType;
use App\Exceptions\InsufficientStockException;
use App\Models\CatalogAttribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAddonGroup;
use App\Models\ProductAddonOption;
use App\Models\ProductAttributeValue;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\VariantOptionValue;
use App\Repositories\Contracts\InventoryRepositoryContract;
use App\Repositories\Contracts\ProductRepositoryContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CatalogService
{
    public function __construct(
        private readonly ProductRepositoryContract $products,
        private readonly InventoryRepositoryContract $inventories,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listStoreProducts(int $storeId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->products->paginateForStore($storeId, $filters, $perPage);
    }

    public function getStoreProductOrFail(int $storeId, int $productId): Product
    {
        $product = $this->products->findForStore($storeId, $productId);
        if ($product === null) {
            abort(404, 'Produk tidak ditemukan di toko ini.');
        }

        return $product;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProduct(int $storeId, array $data, int $actorId): Product
    {
        $category = $this->loadCategorySchema((int) $data['category_id']);
        $slug = $this->resolveSlugForCreate($storeId, (string) $data['name'], $data['slug'] ?? null);
        $productType = ProductType::from((string) ($data['product_type'] ?? ProductType::PHYSICAL->value));

        $specValues = $this->validateAndPrepareSpecifications($category, $data['specifications'] ?? []);
        $preparedVariants = $this->validateAndPrepareVariants($storeId, $category, $data['variants'] ?? [], null);
        $preparedAddons = $this->validateAndPrepareAddonGroups($storeId, $data['addon_groups'] ?? []);

        return DB::transaction(function () use (
            $storeId,
            $category,
            $productType,
            $data,
            $slug,
            $specValues,
            $preparedVariants,
            $preparedAddons,
            $actorId
        ): Product {
            $product = Product::query()->create([
                'store_id' => $storeId,
                'category_id' => $category->id,
                'product_type' => $productType,
                'name' => $data['name'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'requires_shipping' => $productType->requiresShipping(),
                'preorder_days' => $productType === ProductType::PREORDER
                    ? (int) ($data['preorder_days'] ?? 7)
                    : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncSpecificationRows($product, $specValues);

            foreach ($preparedVariants as $variantData) {
                $this->createVariantWithInventory($product, $variantData, $actorId);
            }

            if ($preparedAddons !== []) {
                $this->syncAddonGroups($product, $preparedAddons);
            }

            Cache::forget('seo:sitemap:xml:v1');

            return $this->getStoreProductOrFail($storeId, $product->id);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProduct(Product $product, array $data, int $actorId): Product
    {
        $categoryId = (int) ($data['category_id'] ?? $product->category_id);
        $category = $this->loadCategorySchema($categoryId);
        $productType = isset($data['product_type'])
            ? ProductType::from((string) $data['product_type'])
            : $product->product_type;

        $slug = $product->slug;
        if (isset($data['slug'])) {
            $slug = Str::slug((string) $data['slug']);
            if ($slug === '' || $this->products->slugExistsInStore($product->store_id, $slug, $product->id)) {
                throw ValidationException::withMessages([
                    'slug' => ['Slug produk tidak valid atau sudah digunakan di toko ini.'],
                ]);
            }
        }

        $categoryChanged = $categoryId !== $product->category_id;
        $specValues = ($categoryChanged || array_key_exists('specifications', $data))
            ? $this->validateAndPrepareSpecifications($category, $data['specifications'] ?? [])
            : null;

        $preparedVariants = array_key_exists('variants', $data)
            ? $this->validateAndPrepareVariants($product->store_id, $category, $data['variants'] ?? [], $product)
            : null;
        $preparedAddons = array_key_exists('addon_groups', $data)
            ? $this->validateAndPrepareAddonGroups($product->store_id, $data['addon_groups'] ?? [])
            : null;

        return DB::transaction(function () use (
            $product,
            $category,
            $productType,
            $data,
            $slug,
            $specValues,
            $preparedVariants,
            $preparedAddons,
            $actorId
        ): Product {
            $product->fill([
                'category_id' => $category->id,
                'product_type' => $productType,
                'name' => $data['name'] ?? $product->name,
                'slug' => $slug,
                'description' => array_key_exists('description', $data) ? $data['description'] : $product->description,
                'requires_shipping' => $productType->requiresShipping(),
                'preorder_days' => $productType === ProductType::PREORDER
                    ? (int) ($data['preorder_days'] ?? $product->preorder_days ?? 7)
                    : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $product->is_active,
            ])->save();

            if ($specValues !== null) {
                $product->attributeValues()->delete();
                $this->syncSpecificationRows($product, $specValues);
            }

            if ($preparedVariants !== null) {
                $this->syncProductVariants($product, $preparedVariants, $actorId);
            }

            if ($preparedAddons !== null) {
                $product->addonGroups()->delete();
                $this->syncAddonGroups($product, $preparedAddons);
            }

            Cache::forget('seo:sitemap:xml:v1');

            return $this->getStoreProductOrFail($product->store_id, $product->id);
        });
    }

    public function deleteProduct(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $product->variants()->delete();
            $product->delete();
        });

        Cache::forget('seo:sitemap:xml:v1');
    }

    public function adjustVariantStock(
        int $storeId,
        int $variantId,
        int $delta,
        string $reason,
        ?string $note,
        int $actorId,
    ): ProductVariant {
        $variant = $this->products->findVariantForStore($storeId, $variantId);
        if ($variant === null) {
            abort(404, 'Varian produk tidak ditemukan di toko ini.');
        }

        return DB::transaction(function () use ($storeId, $variant, $delta, $reason, $note, $actorId): ProductVariant {
            $adjusted = $this->inventories->adjustOnHandStock($variant->id, $delta);
            if (! $adjusted) {
                throw new InsufficientStockException(
                    'Penyesuaian stok gagal: pengurangan melebihi stok tersedia yang belum direservasi.',
                    [['variant_id' => $variant->id, 'sku' => $variant->sku, 'delta' => $delta]],
                );
            }

            if ($delta !== 0) {
                StockMovement::query()->create([
                    'store_id' => $storeId,
                    'variant_id' => $variant->id,
                    'order_id' => null,
                    'actor_id' => $actorId,
                    'delta_on_hand' => $delta,
                    'delta_reserved' => 0,
                    'reason' => $reason,
                    'note' => $note,
                    'created_at' => now()->utc(),
                ]);
            }

            return $variant->fresh(['inventory', 'optionValues.attribute', 'optionValues.option']);
        });
    }

    private function loadCategorySchema(int $categoryId): Category
    {
        $category = Category::query()
            ->with(['attributes.options'])
            ->find($categoryId);

        if ($category === null || ! $category->is_active) {
            throw ValidationException::withMessages([
                'category_id' => ['Kategori tidak ditemukan atau sedang nonaktif.'],
            ]);
        }

        return $category;
    }

    private function resolveSlugForCreate(int $storeId, string $name, ?string $explicitSlug): string
    {
        if (is_string($explicitSlug) && trim($explicitSlug) !== '') {
            $slug = Str::slug($explicitSlug);
            if ($slug === '' || $this->products->slugExistsInStore($storeId, $slug)) {
                throw ValidationException::withMessages([
                    'slug' => ['Slug produk sudah digunakan di toko ini.'],
                ]);
            }

            return $slug;
        }

        $base = Str::slug($name);
        if ($base === '') {
            $base = 'produk';
        }

        $slug = $base;
        $counter = 2;
        while ($this->products->slugExistsInStore($storeId, $slug)) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    /**
     * @param  array<string, mixed>  $submittedSpecs
     * @return list<array{attribute_id: int, option_id: ?int, text_value: ?string}>
     */
    private function validateAndPrepareSpecifications(Category $category, array $submittedSpecs): array
    {
        $specAttributes = $category->attributes->where('is_variant', false);
        $prepared = [];

        /** @var CatalogAttribute $attribute */
        foreach ($specAttributes as $attribute) {
            $rawValue = $submittedSpecs[$attribute->code] ?? null;
            $isRequired = (bool) ($attribute->pivot->is_required ?? false);

            if ($rawValue === null || $rawValue === '') {
                if ($isRequired) {
                    throw ValidationException::withMessages([
                        'specifications.'.$attribute->code => [
                            sprintf('Spesifikasi %s wajib diisi untuk kategori %s.', $attribute->name, $category->name),
                        ],
                    ]);
                }

                continue;
            }

            $prepared[] = $this->normalizeSpecificationValue($attribute, $rawValue);
        }

        return $prepared;
    }

    /**
     * @return array{attribute_id: int, option_id: ?int, text_value: ?string}
     */
    private function normalizeSpecificationValue(CatalogAttribute $attribute, mixed $rawValue): array
    {
        $fieldKey = 'specifications.'.$attribute->code;

        if ($attribute->input_type === AttributeInputType::SELECT) {
            $option = $attribute->options->first(
                fn ($opt) => (is_int($rawValue) && $opt->id === $rawValue)
                    || (is_string($rawValue) && ($opt->code === strtolower($rawValue) || (string) $opt->id === $rawValue)),
            );

            if ($option === null) {
                throw ValidationException::withMessages([
                    $fieldKey => [sprintf('Opsi tidak valid untuk spesifikasi %s.', $attribute->name)],
                ]);
            }

            return [
                'attribute_id' => $attribute->id,
                'option_id' => $option->id,
                'text_value' => $option->value,
            ];
        }

        if ($attribute->input_type === AttributeInputType::NUMBER && ! is_numeric($rawValue)) {
            throw ValidationException::withMessages([
                $fieldKey => [sprintf('Spesifikasi %s harus berupa angka.', $attribute->name)],
            ]);
        }

        if ($attribute->input_type === AttributeInputType::BOOLEAN && ! in_array($rawValue, [true, false, 0, 1, '0', '1'], true)) {
            throw ValidationException::withMessages([
                $fieldKey => [sprintf('Spesifikasi %s harus berupa nilai boolean.', $attribute->name)],
            ]);
        }

        if ($attribute->input_type === AttributeInputType::DATE && strtotime((string) $rawValue) === false) {
            throw ValidationException::withMessages([
                $fieldKey => [sprintf('Spesifikasi %s harus berupa tanggal yang valid.', $attribute->name)],
            ]);
        }

        return [
            'attribute_id' => $attribute->id,
            'option_id' => null,
            'text_value' => trim((string) $rawValue),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $variantsInput
     * @return list<array<string, mixed>>
     */
    private function validateAndPrepareVariants(
        int $storeId,
        Category $category,
        array $variantsInput,
        ?Product $existingProduct,
    ): array {
        if ($variantsInput === []) {
            throw ValidationException::withMessages([
                'variants' => ['Produk wajib memiliki minimal 1 varian.'],
            ]);
        }

        $variantAttributes = $category->attributes->where('is_variant', true)->keyBy('code');
        $seenSkus = [];
        $seenCombinations = [];
        $prepared = [];

        foreach ($variantsInput as $index => $variantData) {
            $sku = strtoupper(trim((string) ($variantData['sku'] ?? '')));
            $variantId = isset($variantData['id']) ? (int) $variantData['id'] : null;

            if ($variantId !== null && $existingProduct !== null) {
                $belongs = $existingProduct->variants()->whereKey($variantId)->exists();
                if (! $belongs) {
                    throw ValidationException::withMessages([
                        "variants.$index.id" => ['Varian bukan milik produk ini.'],
                    ]);
                }
            }

            if ($sku === '' || in_array($sku, $seenSkus, true) || $this->products->skuExistsInStore($storeId, $sku, $variantId)) {
                throw ValidationException::withMessages([
                    "variants.$index.sku" => [sprintf('SKU %s kosong atau sudah digunakan di toko ini.', $sku)],
                ]);
            }
            $seenSkus[] = $sku;

            $optionsMap = is_array($variantData['options'] ?? null) ? $variantData['options'] : [];
            $optionRows = [];
            $snapshot = [];
            $combinationParts = [];

            /** @var CatalogAttribute $attribute */
            foreach ($variantAttributes as $code => $attribute) {
                $submitted = $optionsMap[$code] ?? null;
                $isRequired = (bool) ($attribute->pivot->is_required ?? false);

                if ($submitted === null || $submitted === '') {
                    if ($isRequired && count($variantsInput) > 1) {
                        throw ValidationException::withMessages([
                            "variants.$index.options.$code" => [
                                sprintf('Atribut varian %s wajib diisi.', $attribute->name),
                            ],
                        ]);
                    }

                    continue;
                }

                $option = $attribute->options->first(
                    fn ($opt) => (is_int($submitted) && $opt->id === $submitted)
                        || (is_string($submitted) && ($opt->code === strtolower($submitted) || (string) $opt->id === $submitted)),
                );

                if ($option === null) {
                    throw ValidationException::withMessages([
                        "variants.$index.options.$code" => [
                            sprintf('Opsi tidak valid untuk atribut varian %s.', $attribute->name),
                        ],
                    ]);
                }

                $optionRows[] = [
                    'attribute_id' => $attribute->id,
                    'option_id' => $option->id,
                ];
                $snapshot[$attribute->name] = $option->value;
                $combinationParts[] = $attribute->id.':'.$option->id;
            }

            if (count($variantsInput) > 1 && $combinationParts === []) {
                throw ValidationException::withMessages([
                    "variants.$index.options" => ['Produk dengan banyak varian harus memiliki kombinasi atribut varian.'],
                ]);
            }

            sort($combinationParts);
            $signature = implode('|', $combinationParts);
            if ($signature !== '' && in_array($signature, $seenCombinations, true)) {
                throw ValidationException::withMessages([
                    "variants.$index.options" => ['Kombinasi atribut varian tidak boleh duplikat dalam satu produk.'],
                ]);
            }
            if ($signature !== '') {
                $seenCombinations[] = $signature;
            }

            $prepared[] = [
                'id' => $variantId,
                'sku' => $sku,
                'is_default' => count($variantsInput) === 1 && $optionRows === [],
                'attributes_snapshot' => $snapshot,
                'option_rows' => $optionRows,
                'price' => (int) ($variantData['price'] ?? 0),
                'weight_grams' => (int) ($variantData['weight_grams'] ?? 0),
                'length_cm' => isset($variantData['length_cm']) ? (int) $variantData['length_cm'] : null,
                'width_cm' => isset($variantData['width_cm']) ? (int) $variantData['width_cm'] : null,
                'height_cm' => isset($variantData['height_cm']) ? (int) $variantData['height_cm'] : null,
                'initial_stock' => max(0, (int) ($variantData['initial_stock'] ?? 0)),
                'is_active' => (bool) ($variantData['is_active'] ?? true),
            ];
        }

        return $prepared;
    }

    /**
     * @param  list<array{attribute_id: int, option_id: ?int, text_value: ?string}>  $rows
     */
    private function syncSpecificationRows(Product $product, array $rows): void
    {
        foreach ($rows as $row) {
            ProductAttributeValue::query()->create([
                'product_id' => $product->id,
                'attribute_id' => $row['attribute_id'],
                'option_id' => $row['option_id'],
                'text_value' => $row['text_value'],
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $preparedVariants
     */
    private function syncProductVariants(Product $product, array $preparedVariants, int $actorId): void
    {
        foreach ($preparedVariants as $variantData) {
            if ($variantData['id'] === null) {
                $this->createVariantWithInventory($product, $variantData, $actorId);

                continue;
            }

            $variant = ProductVariant::query()
                ->where('product_id', $product->id)
                ->whereKey($variantData['id'])
                ->firstOrFail();

            $variant->fill([
                'sku' => $variantData['sku'],
                'is_default' => $variantData['is_default'],
                'attributes_snapshot' => $variantData['attributes_snapshot'],
                'price' => $variantData['price'],
                'weight_grams' => $variantData['weight_grams'],
                'length_cm' => $variantData['length_cm'],
                'width_cm' => $variantData['width_cm'],
                'height_cm' => $variantData['height_cm'],
                'is_active' => $variantData['is_active'],
            ])->save();

            $variant->optionValues()->delete();
            $this->insertVariantOptions($variant, $variantData['option_rows']);
        }
    }

    /**
     * @param  array<string, mixed>  $variantData
     */
    private function createVariantWithInventory(Product $product, array $variantData, int $actorId): ProductVariant
    {
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $product->store_id,
            'sku' => $variantData['sku'],
            'is_default' => $variantData['is_default'],
            'attributes_snapshot' => $variantData['attributes_snapshot'],
            'price' => $variantData['price'],
            'weight_grams' => $variantData['weight_grams'],
            'length_cm' => $variantData['length_cm'],
            'width_cm' => $variantData['width_cm'],
            'height_cm' => $variantData['height_cm'],
            'is_active' => $variantData['is_active'],
        ]);

        $this->insertVariantOptions($variant, $variantData['option_rows']);

        $initialStock = (int) $variantData['initial_stock'];
        $this->inventories->createInitial($variant->id, $initialStock);

        if ($initialStock > 0) {
            StockMovement::query()->create([
                'store_id' => $product->store_id,
                'variant_id' => $variant->id,
                'order_id' => null,
                'actor_id' => $actorId,
                'delta_on_hand' => $initialStock,
                'delta_reserved' => 0,
                'reason' => 'initial_stock',
                'note' => 'Stok awal varian produk',
                'created_at' => now()->utc(),
            ]);
        }

        return $variant;
    }

    /**
     * @param  list<array{attribute_id: int, option_id: int}>  $optionRows
     */
    private function insertVariantOptions(ProductVariant $variant, array $optionRows): void
    {
        foreach ($optionRows as $row) {
            VariantOptionValue::query()->create([
                'variant_id' => $variant->id,
                'attribute_id' => $row['attribute_id'],
                'option_id' => $row['option_id'],
            ]);
        }
    }

    /**
     * Validate standalone/modular add-on groups and verify linked variants belong to the store.
     *
     * @param  list<array<string, mixed>>  $groupsInput
     * @return list<array<string, mixed>>
     */
    private function validateAndPrepareAddonGroups(int $storeId, array $groupsInput): array
    {
        if ($groupsInput === []) {
            return [];
        }

        $linkedIds = [];
        foreach ($groupsInput as $group) {
            foreach ($group['options'] ?? [] as $option) {
                if (! empty($option['linked_variant_id'])) {
                    $linkedIds[] = (int) $option['linked_variant_id'];
                }
            }
        }

        $ownedVariantIds = $linkedIds !== []
            ? ProductVariant::query()
                ->where('store_id', $storeId)
                ->whereIn('id', array_values(array_unique($linkedIds)))
                ->pluck('id')
                ->all()
            : [];

        $prepared = [];
        foreach ($groupsInput as $gIndex => $group) {
            $name = trim((string) ($group['name'] ?? ''));
            $optionsInput = is_array($group['options'] ?? null) ? $group['options'] : [];
            if ($name === '' || $optionsInput === []) {
                throw ValidationException::withMessages([
                    "addon_groups.$gIndex" => ['Setiap grup add-on wajib memiliki nama dan minimal 1 opsi.'],
                ]);
            }

            $rawMode = (string) ($group['selection_mode'] ?? 'single');
            $selectionMode = in_array($rawMode, ['single', 'multiple'], true)
                ? $rawMode
                : 'single';

            $preparedOptions = [];
            foreach ($optionsInput as $oIndex => $opt) {
                $linkedVariantId = ! empty($opt['linked_variant_id']) ? (int) $opt['linked_variant_id'] : null;
                if ($linkedVariantId !== null && ! in_array($linkedVariantId, $ownedVariantIds, true)) {
                    throw ValidationException::withMessages([
                        "addon_groups.$gIndex.options.$oIndex.linked_variant_id" => ['Varian komponen tertaut tidak ditemukan di toko ini.'],
                    ]);
                }

                $cond = isset($opt['condition_label']) && is_string($opt['condition_label']) && trim($opt['condition_label']) !== ''
                    ? trim($opt['condition_label'])
                    : null;

                $preparedOptions[] = [
                    'linked_variant_id' => $linkedVariantId,
                    'label' => trim((string) ($opt['label'] ?? '')),
                    'condition_label' => $cond,
                    'price' => max(0, (int) ($opt['price'] ?? 0)),
                    'weight_grams' => max(0, (int) ($opt['weight_grams'] ?? 0)),
                    'is_default' => (bool) ($opt['is_default'] ?? false),
                    'is_active' => (bool) ($opt['is_active'] ?? true),
                    'sort_order' => isset($opt['sort_order']) ? (int) $opt['sort_order'] : $oIndex,
                ];
            }

            $prepared[] = [
                'name' => $name,
                'is_required' => (bool) ($group['is_required'] ?? false),
                'selection_mode' => $selectionMode,
                'sort_order' => isset($group['sort_order']) ? (int) $group['sort_order'] : $gIndex,
                'options' => $preparedOptions,
            ];
        }

        return $prepared;
    }

    /**
     * @param  list<array<string, mixed>>  $preparedGroups
     */
    private function syncAddonGroups(Product $product, array $preparedGroups): void
    {
        foreach ($preparedGroups as $groupData) {
            $options = $groupData['options'];
            unset($groupData['options']);

            $group = ProductAddonGroup::query()->create(array_merge($groupData, [
                'product_id' => $product->id,
            ]));

            foreach ($options as $optionData) {
                ProductAddonOption::query()->create(array_merge($optionData, [
                    'addon_group_id' => $group->id,
                ]));
            }
        }
    }
}
