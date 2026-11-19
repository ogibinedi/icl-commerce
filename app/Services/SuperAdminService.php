<?php

namespace App\Services;

use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SuperAdminService
{
    public function paginateStores(?string $search = null, int $perPage = 15): LengthAwarePaginator
    {
        $normalized = $search !== null ? trim($search) : '';

        return Store::query()
            ->when($normalized !== '', static function ($query) use ($normalized): void {
                $like = '%'.addcslashes($normalized, '%_\\').'%';
                $query->where(static function ($nested) use ($like): void {
                    $nested->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('origin_destination_code', 'like', $like);
                });
            })
            ->withCount(['members', 'products', 'orders'])
            ->with(['members' => static function ($query): void {
                $query->where('role', StoreRole::OWNER->value)
                    ->where('is_active', true)
                    ->with('user:id,name,email');
            }])
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->paginate(min(max($perPage, 1), 50));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createStore(array $data): Store
    {
        $ownerEmail = isset($data['owner_email']) && trim((string) $data['owner_email']) !== ''
            ? strtolower(trim((string) $data['owner_email']))
            : null;

        $ownerUser = null;
        if ($ownerEmail !== null) {
            $ownerUser = User::query()->where('email', $ownerEmail)->first();
            if ($ownerUser === null) {
                throw ValidationException::withMessages([
                    'owner_email' => ['Akun pengguna dengan email owner tersebut belum terdaftar.'],
                ]);
            }
            if (! (bool) ($ownerUser->is_active ?? true)) {
                throw ValidationException::withMessages([
                    'owner_email' => ['Akun owner tersebut sedang dinonaktifkan.'],
                ]);
            }
        }

        $slug = isset($data['slug']) && trim((string) $data['slug']) !== ''
            ? Str::slug((string) $data['slug'])
            : Str::slug((string) $data['name']);

        if (Store::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'slug' => ['Slug toko sudah digunakan.'],
            ]);
        }

        $store = DB::transaction(function () use ($data, $slug, $ownerUser): Store {
            $store = Store::query()->create([
                'name' => trim((string) $data['name']),
                'slug' => $slug,
                'status' => isset($data['status']) ? StoreStatus::from((string) $data['status']) : StoreStatus::ACTIVE,
                'origin_destination_code' => isset($data['origin_destination_code']) && trim((string) $data['origin_destination_code']) !== ''
                    ? trim((string) $data['origin_destination_code'])
                    : null,
                'address_line' => $data['address_line'] ?? null,
                'phone' => isset($data['phone']) && is_string($data['phone']) ? PhoneNormalizer::normalize($data['phone']) : null,
                'supports_pickup' => (bool) ($data['supports_pickup'] ?? false),
                'is_default' => false,
            ]);

            if ($ownerUser !== null) {
                StoreMember::query()->create([
                    'store_id' => $store->id,
                    'user_id' => $ownerUser->id,
                    'role' => StoreRole::OWNER,
                    'is_active' => true,
                ]);
            }

            return $store;
        });

        Cache::forget('seo:sitemap:xml:v1');

        return $store->loadCount(['members', 'products', 'orders'])
            ->load(['members' => static function ($query): void {
                $query->where('role', StoreRole::OWNER->value)
                    ->where('is_active', true)
                    ->with('user:id,name,email');
            }]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStore(int $storeId, array $data): Store
    {
        $ownerEmail = isset($data['owner_email']) && trim((string) $data['owner_email']) !== ''
            ? strtolower(trim((string) $data['owner_email']))
            : null;

        $ownerUser = null;
        if ($ownerEmail !== null) {
            $ownerUser = User::query()->where('email', $ownerEmail)->first();
            if ($ownerUser === null) {
                throw ValidationException::withMessages([
                    'owner_email' => ['Akun pengguna dengan email owner tersebut belum terdaftar.'],
                ]);
            }
            if (! (bool) ($ownerUser->is_active ?? true)) {
                throw ValidationException::withMessages([
                    'owner_email' => ['Akun owner tersebut sedang dinonaktifkan.'],
                ]);
            }
        }

        $store = DB::transaction(function () use ($storeId, $data, $ownerUser): Store {
            $lockedStore = Store::query()->whereKey($storeId)->lockForUpdate()->first();
            if ($lockedStore === null) {
                throw (new ModelNotFoundException)->setModel(Store::class, [$storeId]);
            }

            $updates = [];
            if (array_key_exists('name', $data)) {
                $updates['name'] = trim((string) $data['name']);
            }
            if (array_key_exists('status', $data)) {
                $updates['status'] = StoreStatus::from((string) $data['status']);
            }
            if (array_key_exists('origin_destination_code', $data)) {
                $val = $data['origin_destination_code'];
                $updates['origin_destination_code'] = is_string($val) && trim($val) !== '' ? trim($val) : null;
            }
            if (array_key_exists('address_line', $data)) {
                $updates['address_line'] = $data['address_line'];
            }
            if (array_key_exists('phone', $data)) {
                $updates['phone'] = is_string($data['phone']) ? PhoneNormalizer::normalize($data['phone']) : null;
            }
            if (array_key_exists('supports_pickup', $data)) {
                $updates['supports_pickup'] = (bool) $data['supports_pickup'];
            }

            if ($updates !== []) {
                $lockedStore->fill($updates)->save();
            }

            if ($ownerUser !== null) {
                StoreMember::query()->updateOrCreate(
                    [
                        'store_id' => $lockedStore->id,
                        'user_id' => $ownerUser->id,
                    ],
                    [
                        'role' => StoreRole::OWNER,
                        'is_active' => true,
                    ],
                );
            }

            return $lockedStore;
        });

        Cache::forget('seo:sitemap:xml:v1');

        return $store->loadCount(['members', 'products', 'orders'])
            ->load(['members' => static function ($query): void {
                $query->where('role', StoreRole::OWNER->value)
                    ->where('is_active', true)
                    ->with('user:id,name,email');
            }]);
    }

    public function paginateUsers(?string $search = null, ?string $roleFilter = null, int $perPage = 15): LengthAwarePaginator
    {
        $normalized = $search !== null ? trim($search) : '';
        $filter = $roleFilter !== null ? strtolower(trim($roleFilter)) : '';

        return User::query()
            ->when($normalized !== '', static function ($query) use ($normalized): void {
                $like = '%'.addcslashes($normalized, '%_\\').'%';
                $query->where(static function ($nested) use ($like): void {
                    $nested->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($filter === 'super_admin', static fn ($query) => $query->where('is_super_admin', true))
            ->when($filter === 'store_member', static fn ($query) => $query->whereHas('storeMemberships', static fn ($q) => $q->where('is_active', true)))
            ->when($filter === 'customer', static fn ($query) => $query->where('is_super_admin', false)->whereDoesntHave('storeMemberships', static fn ($q) => $q->where('is_active', true)))
            ->with(['storeMemberships.store:id,name,slug'])
            ->withCount('orders')
            ->orderByDesc('is_super_admin')
            ->orderBy('id')
            ->paginate(min(max($perPage, 1), 50));
    }

    /**
     * @param  array{is_active?: bool, is_super_admin?: bool}  $data
     */
    public function updateUserAccess(int $userId, array $data, User $actor): User
    {
        if ($userId === $actor->id) {
            if (array_key_exists('is_active', $data) && ! (bool) $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => ['Anda tidak dapat menonaktifkan akun Super Admin Anda sendiri.'],
                ]);
            }

            if (array_key_exists('is_super_admin', $data) && ! (bool) $data['is_super_admin']) {
                throw ValidationException::withMessages([
                    'is_super_admin' => ['Anda tidak dapat mencabut hak Super Admin dari akun sendiri.'],
                ]);
            }
        }

        $user = DB::transaction(function () use ($userId, $data): User {
            $target = User::query()->whereKey($userId)->lockForUpdate()->first();
            if ($target === null) {
                throw (new ModelNotFoundException)->setModel(User::class, [$userId]);
            }

            $attributes = [];
            if (array_key_exists('is_active', $data)) {
                $attributes['is_active'] = (bool) $data['is_active'];
            }
            if (array_key_exists('is_super_admin', $data)) {
                $attributes['is_super_admin'] = (bool) $data['is_super_admin'];
            }

            if ($attributes !== []) {
                $target->forceFill($attributes)->save();
            }

            if (array_key_exists('is_active', $attributes) && ! $attributes['is_active']) {
                $target->tokens()->delete();
            }

            return $target;
        });

        return $user->load(['storeMemberships.store:id,name,slug'])->loadCount('orders');
    }
}
