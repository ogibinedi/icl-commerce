<?php

namespace App\Services;

use App\Enums\StoreRole;
use App\Models\StoreMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreMemberService
{
    /**
     * @return Collection<int, StoreMember>
     */
    public function listForStore(int $storeId): Collection
    {
        return StoreMember::query()
            ->where('store_id', $storeId)
            ->with('user:id,name,email,phone,is_active')
            ->orderByRaw("CASE role WHEN 'owner' THEN 1 WHEN 'admin' THEN 2 ELSE 3 END")
            ->orderBy('id')
            ->get();
    }

    public function upsertByEmail(int $storeId, string $email, StoreRole $role, User $actor): StoreMember
    {
        $normalizedEmail = strtolower(trim($email));
        $targetUser = User::query()->where('email', $normalizedEmail)->first();

        if ($targetUser === null) {
            throw ValidationException::withMessages([
                'email' => ['Akun pengguna dengan email tersebut belum terdaftar. Minta anggota mendaftar akun terlebih dahulu.'],
            ]);
        }

        if (! (bool) ($targetUser->is_active ?? true)) {
            throw ValidationException::withMessages([
                'email' => ['Akun pengguna tersebut sedang dinonaktifkan.'],
            ]);
        }

        $member = DB::transaction(function () use ($storeId, $targetUser, $role): StoreMember {
            $members = StoreMember::query()
                ->where('store_id', $storeId)
                ->lockForUpdate()
                ->get();

            /** @var ?StoreMember $existing */
            $existing = $members->firstWhere('user_id', $targetUser->id);

            if ($existing !== null) {
                if ($existing->role === StoreRole::OWNER && $role !== StoreRole::OWNER) {
                    $otherActiveOwners = $members->filter(
                        static fn (StoreMember $m): bool => $m->id !== $existing->id
                            && $m->role === StoreRole::OWNER
                            && $m->is_active,
                    )->count();

                    if ($otherActiveOwners === 0) {
                        throw ValidationException::withMessages([
                            'role' => ['Toko harus tetap memiliki minimal satu pemilik (Owner) aktif.'],
                        ]);
                    }
                }

                $existing->role = $role;
                $existing->is_active = true;
                $existing->save();

                return $existing;
            }

            return StoreMember::query()->create([
                'store_id' => $storeId,
                'user_id' => $targetUser->id,
                'role' => $role,
                'is_active' => true,
            ]);
        });

        return $member->load('user:id,name,email,phone,is_active');
    }

    /**
     * @param  array{role?: StoreRole|string, is_active?: bool}  $data
     */
    public function updateMember(int $storeId, int $memberId, array $data, User $actor): StoreMember
    {
        $updated = DB::transaction(function () use ($storeId, $memberId, $data, $actor): StoreMember {
            $members = StoreMember::query()
                ->where('store_id', $storeId)
                ->lockForUpdate()
                ->get();

            /** @var ?StoreMember $member */
            $member = $members->firstWhere('id', $memberId);
            if ($member === null) {
                throw (new ModelNotFoundException)->setModel(StoreMember::class, [$memberId]);
            }

            $nextRole = $member->role;
            if (isset($data['role'])) {
                $nextRole = $data['role'] instanceof StoreRole
                    ? $data['role']
                    : StoreRole::from((string) $data['role']);
            }

            $nextActive = array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : (bool) $member->is_active;

            if ($member->user_id === $actor->id && ! $nextActive) {
                throw ValidationException::withMessages([
                    'is_active' => ['Anda tidak dapat menonaktifkan keanggotaan milik Anda sendiri.'],
                ]);
            }

            if ($member->role === StoreRole::OWNER && ($nextRole !== StoreRole::OWNER || ! $nextActive)) {
                $otherActiveOwners = $members->filter(
                    static fn (StoreMember $m): bool => $m->id !== $member->id
                        && $m->role === StoreRole::OWNER
                        && $m->is_active,
                )->count();

                if ($otherActiveOwners === 0) {
                    throw ValidationException::withMessages([
                        'role' => ['Toko harus tetap memiliki minimal satu pemilik (Owner) aktif.'],
                    ]);
                }
            }

            $member->role = $nextRole;
            $member->is_active = $nextActive;
            $member->save();

            return $member;
        });

        return $updated->load('user:id,name,email,phone,is_active');
    }
}
