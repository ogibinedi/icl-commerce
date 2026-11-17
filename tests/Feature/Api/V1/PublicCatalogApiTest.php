<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicCatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_categories_attributes_and_store_endpoints(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/categories/kaos-atasan/attributes')
            ->assertOk()
            ->assertJsonPath('data.category.slug', 'kaos-atasan')
            ->assertJsonCount(3, 'data.attributes');

        $this->getJson('/api/v1/stores/toko-utama')
            ->assertOk()
            ->assertJsonPath('data.slug', 'toko-utama')
            ->assertJsonPath('data.origin_destination_code', '151');

        Store::query()->create([
            'name' => 'Toko Nonaktif',
            'slug' => 'toko-nonaktif',
            'status' => StoreStatus::SUSPENDED,
            'origin_destination_code' => '23',
        ]);

        $this->getJson('/api/v1/stores/toko-nonaktif')
            ->assertStatus(404)
            ->assertJsonPath('error_code', ApiErrorCode::NOT_FOUND->value);
    }

    public function test_public_product_listing_filtering_sorting_and_security(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $laptops = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();

        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Hitam Harian',
            'specifications' => ['material' => 'Katun 30s'],
            'variants' => [
                [
                    'sku' => 'KH-01',
                    'price' => 80000,
                    'weight_grams' => 220,
                    'initial_stock' => 10,
                    'options' => ['color' => 'hitam', 'size' => 'm'],
                ],
                [
                    'sku' => 'KH-02',
                    'price' => 95000,
                    'weight_grams' => 230,
                    'initial_stock' => 0,
                    'options' => ['color' => 'putih', 'size' => 'l'],
                ],
            ],
        ])->assertStatus(201);

        $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $laptops->id,
            'name' => 'Laptop Kerja 14',
            'specifications' => ['processor' => 'Ryzen 7', 'warranty' => 24],
            'variants' => [
                [
                    'sku' => 'LP-14',
                    'price' => 9500000,
                    'weight_grams' => 1300,
                    'initial_stock' => 0,
                    'options' => ['ram' => '16gb', 'storage' => '512gb-ssd'],
                ],
            ],
        ])->assertStatus(201);

        $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Draft Nonaktif',
            'is_active' => false,
            'variants' => [
                ['sku' => 'DRAFT-01', 'price' => 50000, 'weight_grams' => 200, 'initial_stock' => 5],
            ],
        ])->assertStatus(201);

        // Parent category 'fashion' includes child 'kaos-atasan' and excludes inactive draft.
        $fashionList = $this->getJson('/api/v1/products?category=fashion')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'kaos-hitam-harian')
            ->assertJsonPath('data.0.price_min', 80000)
            ->assertJsonPath('data.0.price_max', 95000)
            ->assertJsonPath('data.0.in_stock', true);

        $fashionList->assertJsonMissingPath('data.0.description');

        // Filter by dynamic attribute & stock & price sorting on MariaDB.
        $this->getJson('/api/v1/products?attrs[color]=hitam&in_stock=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'kaos-hitam-harian');

        $this->getJson('/api/v1/products?attrs[ram]=16gb&in_stock=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/products?sort=price_desc')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'laptop-kerja-14')
            ->assertJsonPath('data.1.slug', 'kaos-hitam-harian');

        // Unwhitelisted sort or excessive per_page rejected with 422.
        $this->getJson('/api/v1/products?sort=id;drop_table')
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        $this->getJson('/api/v1/products?per_page=500')
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);
    }

    public function test_public_product_detail_returns_variant_axes_hides_internal_stock_and_supports_multi_store(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);
        $ownerA = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        Sanctum::actingAs($ownerA);
        $createdA = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Polos Andalan',
            'slug' => 'kaos-andalan',
            'specifications' => ['material' => 'Cotton Combed 30s'],
            'variants' => [
                [
                    'sku' => 'AND-BLK-M',
                    'price' => 89000,
                    'weight_grams' => 250,
                    'initial_stock' => 7,
                    'options' => ['color' => 'hitam', 'size' => 'm'],
                ],
                [
                    'sku' => 'AND-WHT-L',
                    'price' => 92000,
                    'weight_grams' => 250,
                    'initial_stock' => 4,
                    'options' => ['color' => 'putih', 'size' => 'l'],
                ],
            ],
        ])->assertStatus(201);

        $variantId = $createdA->json('data.variants.0.id');
        Inventory::query()->where('variant_id', $variantId)->update(['qty_reserved' => 2]);

        $detail = $this->getJson('/api/v1/products/kaos-andalan')
            ->assertOk()
            ->assertJsonPath('data.store.slug', 'toko-utama')
            ->assertJsonPath('data.specifications.0.value', 'Cotton Combed 30s')
            ->assertJsonCount(2, 'data.variant_axes')
            ->assertJsonPath('data.variants.0.available_stock', 5)
            ->assertJsonPath('data.variants.0.in_stock', true);

        // Internal inventory columns must never leak to public API.
        $rawBody = $detail->getContent();
        $this->assertStringNotContainsString('qty_on_hand', $rawBody);
        $this->assertStringNotContainsString('qty_reserved', $rawBody);

        // Multi-store same-slug resolution via store-scoped route.
        $storeB = Store::query()->create([
            'name' => 'Toko Cabang',
            'slug' => 'toko-cabang',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '23',
        ]);
        $ownerB = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $storeB->id,
            'user_id' => $ownerB->id,
            'role' => StoreRole::OWNER,
            'is_active' => true,
        ]);

        Sanctum::actingAs($ownerB);
        $this->postJson('/api/v1/stores/toko-cabang/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Polos Cabang',
            'slug' => 'kaos-andalan',
            'variants' => [
                ['sku' => 'CBG-01', 'price' => 99000, 'weight_grams' => 250, 'initial_stock' => 3],
            ],
        ])->assertStatus(201);

        $this->getJson('/api/v1/stores/toko-cabang/products/kaos-andalan')
            ->assertOk()
            ->assertJsonPath('data.store.slug', 'toko-cabang')
            ->assertJsonPath('data.price_min', 99000);
    }
}
