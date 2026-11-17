<?php

namespace Database\Seeders;

use App\Enums\AttributeInputType;
use App\Models\AttributeOption;
use App\Models\CatalogAttribute;
use App\Models\Category;
use Illuminate\Database\Seeder;

class CatalogTaxonomySeeder extends Seeder
{
    public function run(): void
    {
        $fashion = Category::query()->updateOrCreate(
            ['slug' => 'fashion'],
            ['name' => 'Fashion', 'is_active' => true, 'sort_order' => 1],
        );

        $tops = Category::query()->updateOrCreate(
            ['slug' => 'kaos-atasan'],
            [
                'parent_id' => $fashion->id,
                'name' => 'Kaos & Atasan',
                'is_active' => true,
                'sort_order' => 1,
            ],
        );

        $electronics = Category::query()->updateOrCreate(
            ['slug' => 'elektronik'],
            ['name' => 'Elektronik', 'is_active' => true, 'sort_order' => 2],
        );

        $laptops = Category::query()->updateOrCreate(
            ['slug' => 'laptop-komputer'],
            [
                'parent_id' => $electronics->id,
                'name' => 'Laptop & Komputer',
                'is_active' => true,
                'sort_order' => 1,
            ],
        );

        $pcParts = Category::query()->updateOrCreate(
            ['slug' => 'komponen-pc'],
            [
                'parent_id' => $electronics->id,
                'name' => 'Komponen & Printilan PC',
                'is_active' => true,
                'sort_order' => 2,
            ],
        );

        $color = $this->upsertSelectAttribute('color', 'Warna', true, true, [
            'hitam' => 'Hitam',
            'putih' => 'Putih',
            'navy' => 'Navy',
        ]);

        $size = $this->upsertSelectAttribute('size', 'Ukuran', true, true, [
            's' => 'S',
            'm' => 'M',
            'l' => 'L',
            'xl' => 'XL',
        ]);

        $material = CatalogAttribute::query()->updateOrCreate(
            ['code' => 'material'],
            [
                'name' => 'Bahan',
                'input_type' => AttributeInputType::TEXT,
                'unit' => null,
                'is_variant' => false,
                'is_filterable' => false,
            ],
        );

        $ram = $this->upsertSelectAttribute('ram', 'RAM', true, true, [
            '8gb' => '8GB',
            '16gb' => '16GB',
            '32gb' => '32GB',
            '64gb' => '64GB',
        ]);

        $storage = $this->upsertSelectAttribute('storage', 'Penyimpanan', true, true, [
            '256gb-ssd' => '256GB SSD',
            '512gb-ssd' => '512GB SSD',
            '1tb-ssd' => '1TB SSD',
            '1tb-hdd' => '1TB HDD',
            '2tb-hdd' => '2TB HDD',
        ]);

        $condition = $this->upsertSelectAttribute('condition', 'Kondisi Unit', false, true, [
            'baru' => 'Baru',
            'bekas' => 'Bekas',
            'cabutan' => 'Cabutan / Copotan',
        ]);

        $processor = CatalogAttribute::query()->updateOrCreate(
            ['code' => 'processor'],
            [
                'name' => 'Processor',
                'input_type' => AttributeInputType::TEXT,
                'unit' => null,
                'is_variant' => false,
                'is_filterable' => false,
            ],
        );

        $warranty = CatalogAttribute::query()->updateOrCreate(
            ['code' => 'warranty'],
            [
                'name' => 'Garansi',
                'input_type' => AttributeInputType::NUMBER,
                'unit' => 'bulan',
                'is_variant' => false,
                'is_filterable' => false,
            ],
        );

        $tops->attributes()->sync([
            $color->id => ['is_required' => true, 'sort_order' => 1],
            $size->id => ['is_required' => true, 'sort_order' => 2],
            $material->id => ['is_required' => false, 'sort_order' => 3],
        ]);

        $laptops->attributes()->sync([
            $ram->id => ['is_required' => true, 'sort_order' => 1],
            $storage->id => ['is_required' => true, 'sort_order' => 2],
            $color->id => ['is_required' => false, 'sort_order' => 3],
            $condition->id => ['is_required' => false, 'sort_order' => 4],
            $processor->id => ['is_required' => true, 'sort_order' => 5],
            $warranty->id => ['is_required' => false, 'sort_order' => 6],
        ]);

        $pcParts->attributes()->sync([
            $condition->id => ['is_required' => false, 'sort_order' => 1],
            $ram->id => ['is_required' => false, 'sort_order' => 2],
            $storage->id => ['is_required' => false, 'sort_order' => 3],
            $warranty->id => ['is_required' => false, 'sort_order' => 4],
        ]);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function upsertSelectAttribute(
        string $code,
        string $name,
        bool $isVariant,
        bool $isFilterable,
        array $options,
    ): CatalogAttribute {
        $attribute = CatalogAttribute::query()->updateOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'input_type' => AttributeInputType::SELECT,
                'unit' => null,
                'is_variant' => $isVariant,
                'is_filterable' => $isFilterable,
            ],
        );

        $order = 1;
        foreach ($options as $optionCode => $value) {
            AttributeOption::query()->updateOrCreate(
                [
                    'attribute_id' => $attribute->id,
                    'code' => $optionCode,
                ],
                [
                    'value' => $value,
                    'sort_order' => $order++,
                ],
            );
        }

        return $attribute;
    }
}
