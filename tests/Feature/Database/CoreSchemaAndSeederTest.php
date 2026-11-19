<?php

namespace Tests\Feature\Database;

use App\Enums\StoreRole;
use App\Models\CatalogAttribute;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Repositories\Contracts\StoreRepositoryContract;
use App\Repositories\Eloquent\EloquentStoreRepository;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoreSchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_idempotent_and_populates_default_store_and_taxonomy(): void
    {
        Storage::fake('public');

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('stores', 1);
        $this->assertDatabaseCount('categories', 5);
        $this->assertDatabaseCount('attributes', 8);
        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('store_members', 3);
        $this->assertDatabaseCount('products', 8);

        $store = Store::query()->where('is_default', true)->firstOrFail();
        $this->assertSame('toko-utama', $store->slug);

        $laptopCategory = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();
        $this->assertCount(6, $laptopCategory->attributes);

        $ram = CatalogAttribute::query()->where('code', 'ram')->firstOrFail();
        $this->assertCount(4, $ram->options);
    }

    public function test_eloquent_store_repository_and_store_policy_enforce_membership(): void
    {
        $this->seed(DatabaseSeeder::class);

        $repo = app(StoreRepositoryContract::class);
        $this->assertInstanceOf(EloquentStoreRepository::class, $repo);

        $defaultContext = $repo->findDefaultContext();
        $this->assertNotNull($defaultContext);
        $this->assertSame('toko-utama', $defaultContext->slug);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $admin = User::query()->where('email', 'admin@icl-commerce.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@icl-commerce.local')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();

        $this->assertSame(StoreRole::OWNER, $repo->findMemberRole($store->id, $owner->id));
        $this->assertSame(StoreRole::ADMIN, $repo->findMemberRole($store->id, $admin->id));
        $this->assertSame(StoreRole::STAFF, $repo->findMemberRole($store->id, $staff->id));
        $this->assertNull($repo->findMemberRole($store->id, $customer->id));

        $this->assertTrue(Gate::forUser($owner)->allows('viewAdmin', $store));
        $this->assertTrue(Gate::forUser($owner)->allows('manageCatalog', $store));
        $this->assertTrue(Gate::forUser($owner)->allows('manageMembers', $store));

        $this->assertTrue(Gate::forUser($admin)->allows('viewAdmin', $store));
        $this->assertTrue(Gate::forUser($admin)->allows('manageOrders', $store));
        $this->assertFalse(Gate::forUser($admin)->allows('manageMembers', $store));

        $this->assertTrue(Gate::forUser($staff)->allows('viewAdmin', $store));
        $this->assertTrue(Gate::forUser($staff)->allows('manageOrders', $store));
        $this->assertFalse(Gate::forUser($staff)->allows('manageMembers', $store));

        $this->assertFalse(Gate::forUser($customer)->allows('viewAdmin', $store));
        $this->assertFalse(Gate::forUser($customer)->allows('manageOrders', $store));

        $this->assertTrue(Gate::forUser($superAdmin)->allows('manageMembers', $store));

        StoreMember::query()
            ->where('store_id', $store->id)
            ->where('user_id', $owner->id)
            ->update(['is_active' => false]);

        $this->assertNull($repo->findMemberRole($store->id, $owner->id));
        $this->assertFalse(Gate::forUser($owner)->allows('manageCatalog', $store));
    }

    public function test_mariadb_check_constraint_blocks_reserved_exceeding_on_hand(): void
    {
        $this->seed(DatabaseSeeder::class);

        $store = Store::query()->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Kaos Uji Stok',
            'slug' => 'kaos-uji-stok',
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'TEST-SKU-001',
            'is_default' => true,
            'price' => 100000,
            'weight_grams' => 250,
        ]);

        $inventory = Inventory::query()->create([
            'variant_id' => $variant->id,
            'qty_on_hand' => 5,
            'qty_reserved' => 2,
        ]);

        $this->assertSame(3, $inventory->availableQty());

        $this->expectException(QueryException::class);

        Inventory::query()
            ->whereKey($inventory->id)
            ->update(['qty_reserved' => 6]);
    }
}
