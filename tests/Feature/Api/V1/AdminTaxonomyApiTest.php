<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Models\User;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTaxonomyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_can_manage_categories_and_attributes(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/admin/categories', ['name' => 'Aksesoris'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        Sanctum::actingAs($superAdmin);

        $attrResponse = $this->postJson('/api/v1/admin/attributes', [
            'code' => 'berat_bersih',
            'name' => 'Berat Bersih',
            'input_type' => 'select',
            'unit' => 'gram',
            'is_variant' => true,
            'is_filterable' => true,
            'options' => [
                ['code' => '250g', 'value' => '250 gram'],
                ['code' => '500g', 'value' => '500 gram'],
            ],
        ]);

        $attrResponse
            ->assertStatus(201)
            ->assertJsonPath('data.code', 'berat_bersih')
            ->assertJsonCount(2, 'data.options');

        $attributeId = $attrResponse->json('data.id');

        $catResponse = $this->postJson('/api/v1/admin/categories', [
            'name' => 'Makanan & Minuman',
            'sort_order' => 5,
        ]);

        $catResponse
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'makanan-minuman');

        $categoryId = $catResponse->json('data.id');

        $this->putJson("/api/v1/admin/categories/{$categoryId}/attributes", [
            'attributes' => [
                ['attribute_id' => $attributeId, 'is_required' => true, 'sort_order' => 1],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.attributes.0.code', 'berat_bersih')
            ->assertJsonPath('data.attributes.0.is_required', true);
    }
}
