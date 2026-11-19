<?php

namespace App\Services;

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class AddressService
{
    /**
     * @return Collection<int, Address>
     */
    public function listForUser(User $user): Collection
    {
        return Address::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForUser(User $user, array $data): Address
    {
        return DB::transaction(function () use ($user, $data): Address {
            $hasExisting = Address::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->exists();

            $shouldBeDefault = ! $hasExisting || (bool) ($data['is_default'] ?? false);

            if ($shouldBeDefault && $hasExisting) {
                Address::query()
                    ->where('user_id', $user->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return Address::query()->create([
                'user_id' => $user->id,
                'label' => (string) $data['label'],
                'recipient_name' => (string) $data['recipient_name'],
                'phone' => (string) $data['phone'],
                'address_line' => (string) $data['address_line'],
                'province' => (string) $data['province'],
                'city' => (string) $data['city'],
                'district' => (string) $data['district'],
                'postal_code' => (string) $data['postal_code'],
                'destination_code' => (string) $data['destination_code'],
                'is_default' => $shouldBeDefault,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateForUser(User $user, int $addressId, array $data): Address
    {
        return DB::transaction(function () use ($user, $addressId, $data): Address {
            $address = $this->findForUserForUpdateOrFail($user, $addressId);

            $makeDefault = array_key_exists('is_default', $data) ? (bool) $data['is_default'] : (bool) $address->is_default;

            if ($makeDefault && ! $address->is_default) {
                Address::query()
                    ->where('user_id', $user->id)
                    ->whereKeyNot($address->id)
                    ->update(['is_default' => false]);
            }

            $address->fill([
                'label' => $data['label'] ?? $address->label,
                'recipient_name' => $data['recipient_name'] ?? $address->recipient_name,
                'phone' => $data['phone'] ?? $address->phone,
                'address_line' => $data['address_line'] ?? $address->address_line,
                'province' => $data['province'] ?? $address->province,
                'city' => $data['city'] ?? $address->city,
                'district' => $data['district'] ?? $address->district,
                'postal_code' => $data['postal_code'] ?? $address->postal_code,
                'destination_code' => $data['destination_code'] ?? $address->destination_code,
                'is_default' => $makeDefault,
            ])->save();

            return $address->refresh();
        });
    }

    public function setDefaultForUser(User $user, int $addressId): Address
    {
        return DB::transaction(function () use ($user, $addressId): Address {
            $address = $this->findForUserForUpdateOrFail($user, $addressId);

            Address::query()
                ->where('user_id', $user->id)
                ->whereKeyNot($address->id)
                ->update(['is_default' => false]);

            if (! $address->is_default) {
                $address->is_default = true;
                $address->save();
            }

            return $address->refresh();
        });
    }

    public function deleteForUser(User $user, int $addressId): void
    {
        DB::transaction(function () use ($user, $addressId): void {
            $address = $this->findForUserForUpdateOrFail($user, $addressId);
            $wasDefault = (bool) $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $replacement = Address::query()
                    ->where('user_id', $user->id)
                    ->orderBy('id')
                    ->first();

                if ($replacement !== null) {
                    $replacement->is_default = true;
                    $replacement->save();
                }
            }
        });
    }

    private function findForUserForUpdateOrFail(User $user, int $addressId): Address
    {
        $address = Address::query()
            ->where('id', $addressId)
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->first();

        if ($address === null) {
            throw (new ModelNotFoundException)->setModel(Address::class, [$addressId]);
        }

        return $address;
    }
}
