<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Models\User;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_register_normalizes_phone_prevents_privilege_escalation_and_issues_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'Budi@Example.com',
            'phone' => '0812-3456-7890',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'device_name' => 'Pixel 8 Android',
            'is_super_admin' => true,
        ]);

        $response
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.auth_mode', 'token')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'budi@example.com')
            ->assertJsonPath('data.user.phone', '6281234567890')
            ->assertJsonPath('data.user.is_super_admin', false)
            ->assertJsonMissingPath('data.user.password');

        $token = $response->json('data.token');
        $this->assertMatchesRegularExpression('/^\d+\|icl_/', $token);

        // Duplicate normalized phone (+62 vs 08) must be rejected.
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Duplikat',
            'email' => 'other@example.com',
            'phone' => '+62 812 3456 7890',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'device_name' => 'iPhone',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value)
            ->assertJsonStructure(['details' => ['phone']]);
    }

    public function test_mobile_login_me_update_and_logout_token_revocation(): void
    {
        $this->seed(StoreAndUserSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@icl-commerce.local',
            'password' => 'wrong-password',
            'device_name' => 'Android App',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@icl-commerce.local',
            'password' => 'password',
            'device_name' => 'Android App',
        ]);

        $login
            ->assertOk()
            ->assertJsonPath('data.auth_mode', 'token')
            ->assertJsonPath('data.user.store_memberships.0.store_slug', 'toko-utama')
            ->assertJsonPath('data.user.store_memberships.0.role', 'owner');

        $token = $login->json('data.token');

        $this->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('error_code', ApiErrorCode::UNAUTHENTICATED->value);

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'owner@icl-commerce.local');

        $this->withToken($token)
            ->putJson('/api/v1/me', [
                'name' => 'Pemilik Toko Baru',
                'phone' => '081998877665',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Pemilik Toko Baru')
            ->assertJsonPath('data.phone', '6281998877665');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertStatus(401);
    }

    public function test_stateful_web_vue_login_uses_session_mode_without_issuing_pat(): void
    {
        $user = User::factory()->create([
            'email' => 'vue@example.com',
        ]);

        $response = $this->withHeaders([
            'Referer' => 'http://localhost:8000',
            'Origin' => 'http://localhost:8000',
        ])->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.auth_mode', 'session')
            ->assertJsonMissingPath('data.token');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
