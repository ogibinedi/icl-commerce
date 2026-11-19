<?php

namespace Tests\Feature\Web;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase6PortalWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_store_admin_and_super_admin_web_pages_enforce_rbac_boundaries(): void
    {
        $this->seed([StoreAndUserSeeder::class]);

        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();

        $staff = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $staff->id,
            'role' => StoreRole::STAFF,
            'is_active' => true,
        ]);

        // Unauthenticated redirects to login
        $this->get('/stores/toko-utama/admin/orders')->assertRedirect('/login');
        $this->get('/stores/toko-utama/admin/members')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');

        // Customer can access /account with Vue island, blocked from store & super admin (403)
        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertSee('account-portal');

        $this->actingAs($customer)
            ->get('/stores/toko-utama/admin/orders')
            ->assertStatus(403);

        $this->actingAs($customer)
            ->get('/admin')
            ->assertStatus(403);

        // Staff can open orders page, but NOT members page (403) or /admin (403)
        $this->actingAs($staff)
            ->get('/stores/toko-utama/admin/orders')
            ->assertOk()
            ->assertSee('store-order-manager');

        $this->actingAs($staff)
            ->get('/stores/toko-utama/admin/members')
            ->assertStatus(403);

        // Owner can access orders & members page, NOT /admin (403)
        $this->actingAs($owner)
            ->get('/stores/toko-utama/admin/orders')
            ->assertOk();

        $this->actingAs($owner)
            ->get('/stores/toko-utama/admin/members')
            ->assertOk()
            ->assertSee('store-member-manager');

        $this->actingAs($owner)
            ->get('/admin')
            ->assertStatus(403);

        // Super admin accesses /admin and sees Panel Pusat on /account
        $this->actingAs($superAdmin)
            ->get('/account')
            ->assertOk()
            ->assertSee('Panel Pusat');

        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('super-admin-panel');
    }
}
