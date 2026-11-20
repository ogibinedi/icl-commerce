<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Jobs\ProcessProductImageJob;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Support\WebpImageProcessor;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreAdminProductApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_owner_can_create_multi_variant_and_dynamic_spec_products(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $laptops = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();

        Sanctum::actingAs($owner);

        // 1. Multi-variant fashion product
        $fashion = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Polos Premium',
            'description' => 'Kaos harian nyaman.',
            'specifications' => [
                'material' => 'Cotton Combed 30s',
            ],
            'variants' => [
                [
                    'sku' => 'KAO-HITAM-M',
                    'price' => 89000,
                    'weight_grams' => 250,
                    'initial_stock' => 15,
                    'options' => ['color' => 'hitam', 'size' => 'm'],
                ],
                [
                    'sku' => 'KAO-PUTIH-L',
                    'price' => 92000,
                    'weight_grams' => 260,
                    'initial_stock' => 10,
                    'options' => ['color' => 'putih', 'size' => 'l'],
                ],
            ],
        ]);

        $fashion
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'kaos-polos-premium')
            ->assertJsonPath('data.specifications.0.value', 'Cotton Combed 30s')
            ->assertJsonCount(2, 'data.variants')
            ->assertJsonPath('data.variants.0.inventory.qty_on_hand', 15);

        $this->assertDatabaseHas('stock_movements', [
            'variant_id' => $fashion->json('data.variants.0.id'),
            'delta_on_hand' => 15,
            'reason' => 'initial_stock',
        ]);

        $productId = $fashion->json('data.id');
        $variantId = $fashion->json('data.variants.0.id');

        $this->getJson('/api/v1/stores/toko-utama/admin/products?search=KAO-HITAM')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $productId);

        $this->patchJson("/api/v1/stores/toko-utama/admin/products/{$productId}", [
            'name' => 'Kaos Polos Premium Edisi 2',
            'specifications' => ['material' => 'Cotton Combed 24s'],
            'variants' => [
                [
                    'id' => $variantId,
                    'sku' => 'KAO-HITAM-M',
                    'price' => 95000,
                    'weight_grams' => 250,
                    'options' => ['color' => 'hitam', 'size' => 'm'],
                ],
                [
                    'sku' => 'KAO-NAVY-XL',
                    'price' => 99000,
                    'weight_grams' => 270,
                    'initial_stock' => 3,
                    'options' => ['color' => 'navy', 'size' => 'xl'],
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Kaos Polos Premium Edisi 2')
            ->assertJsonPath('data.specifications.0.value', 'Cotton Combed 24s');

        $this->deleteJson("/api/v1/stores/toko-utama/admin/products/{$productId}")
            ->assertOk();

        $this->assertSoftDeleted('products', ['id' => $productId]);
    }

    public function test_dynamic_validation_and_volumetric_weight_on_electronics_product(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $laptops = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();

        Sanctum::actingAs($owner);

        // Missing required 'processor' and non-numeric 'warranty' must return 422.
        $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $laptops->id,
            'name' => 'Ultrabook 14',
            'specifications' => [
                'warranty' => 'dua tahun',
            ],
            'variants' => [
                [
                    'sku' => 'LPT-001',
                    'price' => 12500000,
                    'weight_grams' => 1200,
                ],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // Valid simple 1-variant product with volumetric dimensions (40x30x15 / 6000 = 3kg = 3000g > 1200g)
        $created = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $laptops->id,
            'name' => 'Ultrabook 14',
            'specifications' => [
                'processor' => 'Intel Core i7',
                'warranty' => 24,
            ],
            'variants' => [
                [
                    'sku' => 'lpt-001',
                    'price' => 12500000,
                    'weight_grams' => 1200,
                    'length_cm' => 40,
                    'width_cm' => 30,
                    'height_cm' => 15,
                    'initial_stock' => 4,
                ],
            ],
        ]);

        $created
            ->assertStatus(201)
            ->assertJsonPath('data.variants.0.sku', 'LPT-001')
            ->assertJsonPath('data.variants.0.is_default', true)
            ->assertJsonPath('data.variants.0.chargeable_weight_grams', 3000);
    }

    public function test_variant_stock_adjustment_protects_reserved_stock(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        Sanctum::actingAs($owner);

        $created = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Uji Mutasi',
            'variants' => [
                [
                    'sku' => 'MUT-001',
                    'price' => 50000,
                    'weight_grams' => 200,
                    'initial_stock' => 5,
                ],
            ],
        ])->assertStatus(201);

        $variantId = $created->json('data.variants.0.id');

        Inventory::query()->where('variant_id', $variantId)->update(['qty_reserved' => 3]);

        // Reducing by 3 when only 2 are available (5 - 3 = 2) must fail with 409.
        $this->patchJson("/api/v1/stores/toko-utama/admin/variants/{$variantId}/stock", [
            'delta' => -3,
            'reason' => 'admin_damage',
            'note' => 'Rusak gudang',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', ApiErrorCode::INSUFFICIENT_STOCK->value);

        // Restocking +5 succeeds and writes StockMovement.
        $this->patchJson("/api/v1/stores/toko-utama/admin/variants/{$variantId}/stock", [
            'delta' => 5,
            'reason' => 'admin_restock',
            'note' => 'Tambah stok baru',
        ])
            ->assertOk()
            ->assertJsonPath('data.inventory.qty_on_hand', 10)
            ->assertJsonPath('data.inventory.qty_available', 7);

        $this->assertDatabaseHas('stock_movements', [
            'variant_id' => $variantId,
            'delta_on_hand' => 5,
            'reason' => 'admin_restock',
        ]);
    }

    public function test_image_upload_reencodes_to_webp_generates_thumbnails_and_deletes_cleanly(): void
    {
        Storage::fake('public');
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        Sanctum::actingAs($owner);

        $created = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Foto WebP',
            'variants' => [
                ['sku' => 'IMG-001', 'price' => 75000, 'weight_grams' => 200, 'initial_stock' => 1],
            ],
        ])->assertStatus(201);

        $productId = $created->json('data.id');
        $file = UploadedFile::fake()->image('produk.png', 1000, 500);

        $upload = $this->postJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images", [
            'image' => $file,
            'is_primary' => true,
        ]);

        $upload
            ->assertStatus(201)
            ->assertJsonPath('data.is_primary', true);

        $imageId = $upload->json('data.id');
        $product = Product::query()->findOrFail($productId);
        $image = $product->images()->findOrFail($imageId);

        Storage::disk('public')->assertExists($image->path_original);
        Storage::disk('public')->assertExists($image->path_medium);
        Storage::disk('public')->assertExists($image->path_thumb);

        $thumbInfo = getimagesizefromstring(Storage::disk('public')->get($image->path_thumb));
        $this->assertSame(IMAGETYPE_WEBP, $thumbInfo[2]);
        $this->assertSame(300, $thumbInfo[0]);
        $this->assertSame(150, $thumbInfo[1]);

        $this->deleteJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images/{$imageId}")
            ->assertOk();

        Storage::disk('public')->assertMissing($image->path_original);
        Storage::disk('public')->assertMissing($image->path_medium);
        Storage::disk('public')->assertMissing($image->path_thumb);
    }

    public function test_image_replace_deletes_old_files_creates_new_uuid_and_supports_metadata_update(): void
    {
        Storage::fake('public');
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        Sanctum::actingAs($owner);

        $created = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Ganti Gambar',
            'variants' => [
                ['sku' => 'RPL-001', 'price' => 89000, 'weight_grams' => 220, 'initial_stock' => 3],
            ],
        ])->assertStatus(201);

        $productId = $created->json('data.id');

        $firstUpload = $this->postJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images", [
            'image' => UploadedFile::fake()->image('awal.png', 900, 900),
            'is_primary' => true,
        ])->assertStatus(201);

        $secondUpload = $this->postJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images", [
            'image' => UploadedFile::fake()->image('kedua.png', 900, 900),
            'is_primary' => false,
        ])->assertStatus(201);

        $firstImageId = (int) $firstUpload->json('data.id');
        $secondImageId = (int) $secondUpload->json('data.id');

        $firstImageBefore = ProductImage::query()->findOrFail($firstImageId);
        $oldOriginal = $firstImageBefore->path_original;
        $oldMedium = $firstImageBefore->path_medium;
        $oldThumb = $firstImageBefore->path_thumb;

        Storage::disk('public')->assertExists($oldOriginal);
        Storage::disk('public')->assertExists($oldMedium);
        Storage::disk('public')->assertExists($oldThumb);

        // Replace image 1 with a brand-new image file: generates new UUID paths & deletes all 3 old files permanently.
        $replaced = $this->postJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images/{$firstImageId}", [
            'image' => UploadedFile::fake()->image('baru.jpg', 1200, 800),
        ])->assertOk();

        $firstImageAfter = ProductImage::query()->findOrFail($firstImageId);
        $this->assertNotSame($oldOriginal, $firstImageAfter->path_original);
        $this->assertNotSame($oldMedium, $firstImageAfter->path_medium);
        $this->assertNotSame($oldThumb, $firstImageAfter->path_thumb);
        $this->assertNotSame($firstUpload->json('data.url_original'), $replaced->json('data.url_original'));

        Storage::disk('public')->assertMissing($oldOriginal);
        Storage::disk('public')->assertMissing($oldMedium);
        Storage::disk('public')->assertMissing($oldThumb);

        Storage::disk('public')->assertExists($firstImageAfter->path_original);
        Storage::disk('public')->assertExists($firstImageAfter->path_medium);
        Storage::disk('public')->assertExists($firstImageAfter->path_thumb);

        // Promote image 2 to primary via PATCH without touching its file paths.
        $secondBefore = ProductImage::query()->findOrFail($secondImageId);
        $this->patchJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images/{$secondImageId}", [
            'is_primary' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_primary', true);

        $this->assertFalse((bool) ProductImage::query()->findOrFail($firstImageId)->is_primary);
        $this->assertSame($secondBefore->path_original, ProductImage::query()->findOrFail($secondImageId)->path_original);

        // Empty update payload fails validation (422).
        $this->patchJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images/{$secondImageId}", [])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // Cross-store image update fails with 403.
        $otherStore = Store::query()->create([
            'name' => 'Toko Tetangga',
            'slug' => 'toko-tetangga',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '23',
        ]);
        $otherOwner = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $otherStore->id,
            'user_id' => $otherOwner->id,
            'role' => StoreRole::OWNER,
            'is_active' => true,
        ]);

        Sanctum::actingAs($otherOwner);
        $this->patchJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images/{$secondImageId}", [
            'is_primary' => false,
        ])->assertStatus(403);
    }

    public function test_process_product_image_job_cleans_up_orphans_if_image_deleted_or_replaced(): void
    {
        Storage::fake('public');
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        Sanctum::actingAs($owner);

        $created = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Kaos Uji Anti Orphan',
            'variants' => [
                ['sku' => 'ORP-001', 'price' => 55000, 'weight_grams' => 200, 'initial_stock' => 2],
            ],
        ])->assertStatus(201);

        $productId = (int) $created->json('data.id');
        $upload = $this->postJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images", [
            'image' => UploadedFile::fake()->image('uji.png', 800, 800),
            'is_primary' => true,
        ])->assertStatus(201);

        $imageId = (int) $upload->json('data.id');
        $firstImage = ProductImage::query()->findOrFail($imageId);
        $staleOriginalPath = $firstImage->path_original;
        $staleBase = preg_replace('/-orig\.webp$/', '', $staleOriginalPath);

        // Replace image so path_original changes, then simulate a delayed worker with the stale expectedOriginalPath.
        $this->postJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images/{$imageId}", [
            'image' => UploadedFile::fake()->image('pengganti.png', 800, 800),
        ])->assertOk();

        // Even if stale original bytes lingered, stale worker exits early without creating orphan thumbnails.
        Storage::disk('public')->put($staleOriginalPath, Storage::disk('public')->get(ProductImage::query()->findOrFail($imageId)->path_original));
        (new ProcessProductImageJob($imageId, $staleOriginalPath))->handle(app(WebpImageProcessor::class));

        Storage::disk('public')->assertMissing($staleBase.'-medium.webp');
        Storage::disk('public')->assertMissing($staleBase.'-thumb.webp');

        // Also test deleted image: worker must exit cleanly with zero files written.
        Storage::disk('public')->delete($staleOriginalPath);
        $this->deleteJson("/api/v1/stores/toko-utama/admin/products/{$productId}/images/{$imageId}")
            ->assertOk();

        (new ProcessProductImageJob($imageId))->handle(app(WebpImageProcessor::class));
        $this->assertNull(ProductImage::query()->find($imageId));
    }

    public function test_cross_store_isolation_prevents_accessing_other_store_products(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);
        $ownerA = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        $storeB = Store::query()->create([
            'name' => 'Toko Kedua',
            'slug' => 'toko-kedua',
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
        $productB = $this->postJson('/api/v1/stores/toko-kedua/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Produk Toko Kedua',
            'variants' => [
                ['sku' => 'SHARED-SKU-01', 'price' => 60000, 'weight_grams' => 200, 'initial_stock' => 2],
            ],
        ])->assertStatus(201);

        $productBId = $productB->json('data.id');

        // Same SKU in Store A must be allowed!
        Sanctum::actingAs($ownerA);
        $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $tops->id,
            'name' => 'Produk Toko Utama',
            'variants' => [
                ['sku' => 'SHARED-SKU-01', 'price' => 65000, 'weight_grams' => 200, 'initial_stock' => 2],
            ],
        ])->assertStatus(201);

        // Owner A cannot access Store B's product via Store A route (404) or Store B route (403).
        $this->getJson("/api/v1/stores/toko-utama/admin/products/{$productBId}")
            ->assertStatus(404);

        $this->getJson("/api/v1/stores/toko-kedua/admin/products/{$productBId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);
    }

    public function test_store_admin_can_add_custom_attribute_options_and_modular_addon_groups(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $pcParts = Category::query()->where('slug', 'komponen-pc')->firstOrFail();

        // Non-store member cannot add options to attributes.
        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/stores/toko-utama/admin/attributes/ram/options', ['value' => '128GB'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        // Store owner can add new custom option idempotently.
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/stores/toko-utama/admin/attributes/ram/options', ['value' => '128GB'])
            ->assertStatus(201)
            ->assertJsonPath('data.code', '128gb')
            ->assertJsonPath('data.value', '128GB');

        $this->postJson('/api/v1/stores/toko-utama/admin/attributes/ram/options', ['value' => '128GB'])
            ->assertOk()
            ->assertJsonPath('data.code', '128gb');

        // Standalone RAM product using custom option + standalone Barebone linking it as modular add-on.
        $ramProduct = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $pcParts->id,
            'name' => 'RAM Server 128GB ECC',
            'specifications' => ['condition' => 'cabutan'],
            'variants' => [
                [
                    'sku' => 'RAM-128-ECC',
                    'price' => 2800000,
                    'weight_grams' => 60,
                    'initial_stock' => 3,
                    'options' => ['ram' => '128gb'],
                ],
            ],
        ])->assertStatus(201);

        $linkedVariantId = $ramProduct->json('data.variants.0.id');

        $barebone = $this->postJson('/api/v1/stores/toko-utama/admin/products', [
            'category_id' => $pcParts->id,
            'name' => 'Workstation Barebone Xeon',
            'slug' => 'workstation-barebone-xeon',
            'variants' => [
                ['sku' => 'WS-XEON-BASE', 'price' => 6500000, 'weight_grams' => 5500, 'initial_stock' => 2],
            ],
            'addon_groups' => [
                [
                    'name' => 'Pilih RAM (Opsional)',
                    'is_required' => false,
                    'selection_mode' => 'single',
                    'options' => [
                        [
                            'label' => 'RAM 128GB ECC Cabutan',
                            'condition_label' => 'Cabutan',
                            'price' => 2800000,
                            'weight_grams' => 60,
                            'linked_variant_id' => $linkedVariantId,
                        ],
                    ],
                ],
            ],
        ]);

        $barebone
            ->assertStatus(201)
            ->assertJsonPath('data.addon_groups.0.name', 'Pilih RAM (Opsional)')
            ->assertJsonPath('data.addon_groups.0.options.0.linked_sku', 'RAM-128-ECC')
            ->assertJsonPath('data.addon_groups.0.options.0.available_stock', 3);

        // Public catalog exposes safe availability and hides internal inventory columns.
        $publicDetail = $this->getJson('/api/v1/products/workstation-barebone-xeon')
            ->assertOk()
            ->assertJsonPath('data.addon_groups.0.options.0.in_stock', true)
            ->assertJsonPath('data.addon_groups.0.options.0.available_stock', 3);

        $raw = $publicDetail->getContent();
        $this->assertStringNotContainsString('qty_on_hand', $raw);
        $this->assertStringNotContainsString('qty_reserved', $raw);

        // Cross-store IDOR guard: linking a variant owned by another store must fail validation (422).
        $otherStore = Store::query()->create([
            'name' => 'Toko Luar',
            'slug' => 'toko-luar',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '23',
        ]);
        $otherOwner = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $otherStore->id,
            'user_id' => $otherOwner->id,
            'role' => StoreRole::OWNER,
            'is_active' => true,
        ]);
        Sanctum::actingAs($otherOwner);
        $this->postJson('/api/v1/stores/toko-luar/admin/products', [
            'category_id' => $pcParts->id,
            'name' => 'Produk Penyerang',
            'variants' => [
                ['sku' => 'ATK-01', 'price' => 100000, 'weight_grams' => 100, 'initial_stock' => 1],
            ],
            'addon_groups' => [
                [
                    'name' => 'RAM Curian',
                    'options' => [
                        ['label' => 'Test', 'price' => 1000, 'linked_variant_id' => $linkedVariantId],
                    ],
                ],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);
    }
}
