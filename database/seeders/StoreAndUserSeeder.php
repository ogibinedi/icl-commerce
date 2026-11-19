<?php

namespace Database\Seeders;

use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StoreAndUserSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::query()->updateOrCreate(
            ['slug' => 'toko-utama'],
            [
                'name' => 'Toko Utama ICL',
                'status' => StoreStatus::ACTIVE,
                'origin_destination_code' => '151',
                'address_line' => 'Jakarta Barat, DKI Jakarta',
                'phone' => '628110000001',
                'supports_pickup' => false,
                'is_default' => true,
            ],
        );

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $superAdmin = User::query()->updateOrCreate(
            ['email' => 'superadmin@icl-commerce.local'],
            [
                'name' => 'Platform Super Admin',
                'phone' => '628110000000',
                'password' => Hash::make('password'),
            ],
        );
        $superAdmin->forceFill([
            'is_super_admin' => true,
            'email_verified_at' => now(),
        ])->save();

        $owner = User::query()->updateOrCreate(
            ['email' => 'owner@icl-commerce.local'],
            [
                'name' => 'Pemilik Toko Utama',
                'phone' => '628110000002',
                'password' => Hash::make('password'),
            ],
        );
        $owner->forceFill(['email_verified_at' => now()])->save();

        StoreMember::query()->updateOrCreate(
            [
                'store_id' => $store->id,
                'user_id' => $owner->id,
            ],
            [
                'role' => StoreRole::OWNER,
                'is_active' => true,
            ],
        );

        $storeAdmin = User::query()->updateOrCreate(
            ['email' => 'admin@icl-commerce.local'],
            [
                'name' => 'Admin Toko Utama',
                'phone' => '628110000004',
                'password' => Hash::make('password'),
            ],
        );
        $storeAdmin->forceFill(['email_verified_at' => now()])->save();

        StoreMember::query()->updateOrCreate(
            [
                'store_id' => $store->id,
                'user_id' => $storeAdmin->id,
            ],
            [
                'role' => StoreRole::ADMIN,
                'is_active' => true,
            ],
        );

        $storeStaff = User::query()->updateOrCreate(
            ['email' => 'staff@icl-commerce.local'],
            [
                'name' => 'Staf Toko Utama',
                'phone' => '628110000005',
                'password' => Hash::make('password'),
            ],
        );
        $storeStaff->forceFill(['email_verified_at' => now()])->save();

        StoreMember::query()->updateOrCreate(
            [
                'store_id' => $store->id,
                'user_id' => $storeStaff->id,
            ],
            [
                'role' => StoreRole::STAFF,
                'is_active' => true,
            ],
        );

        $customer = User::query()->updateOrCreate(
            ['email' => 'pembeli@icl-commerce.local'],
            [
                'name' => 'Pembeli Demo',
                'phone' => '628110000003',
                'password' => Hash::make('password'),
            ],
        );
        $customer->forceFill(['email_verified_at' => now()])->save();
    }
}
