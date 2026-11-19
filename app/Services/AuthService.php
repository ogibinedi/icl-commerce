<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    /**
     * @param  array{name: string, email: string, phone?: ?string, password: string}  $data
     */
    public function register(array $data): User
    {
        return DB::transaction(fn (): User => User::query()->create([
            'name' => $data['name'],
            'email' => strtolower(trim($data['email'])),
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
        ]));
    }

    /**
     * @throws ValidationException
     */
    public function verifyCredentials(string $email, string $password): User
    {
        $user = User::query()
            ->where('email', strtolower(trim($email)))
            ->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! (bool) ($user->is_active ?? true)) {
            throw ValidationException::withMessages([
                'email' => ['Akun Anda sedang dinonaktifkan oleh administrator.'],
            ]);
        }

        return $user;
    }

    /**
     * @return array{token: string, token_type: string, expires_at: string}
     */
    public function issueMobileToken(User $user, string $deviceName): array
    {
        $ttlMinutes = (int) config('sanctum.expiration', 43200);
        $expiresAt = now()->addMinutes($ttlMinutes);

        $newToken = $user->createToken($deviceName, ['*'], $expiresAt);

        return [
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->utc()->toIso8601ZuluString(),
        ];
    }

    public function revokeCurrentToken(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    /**
     * @param  array{name: string, phone?: ?string}  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user->fill([
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
            ])->save();

            return $user->refresh();
        });
    }

    public function updatePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Kata sandi saat ini tidak sesuai.'],
            ]);
        }

        DB::transaction(function () use ($user, $newPassword): void {
            $user->forceFill([
                'password' => $newPassword,
            ])->save();

            $currentToken = $user->currentAccessToken();
            $tokenQuery = $user->tokens();
            if ($currentToken instanceof PersonalAccessToken) {
                $tokenQuery->whereKeyNot($currentToken->getKey());
            }
            $tokenQuery->delete();
        });
    }
}
