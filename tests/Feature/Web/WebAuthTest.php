<?php

namespace Tests\Feature\Web;

use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_registration_login_account_and_logout_flow(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
        $this->get('/account')->assertRedirect('/login');

        $register = $this->post('/register', [
            'name' => 'Siti Aminah',
            'email' => 'siti@example.com',
            'phone' => '081345678901',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);

        $register->assertRedirect('/account');
        $this->assertAuthenticated();

        $this->get('/account')
            ->assertOk()
            ->assertSee('Siti Aminah')
            ->assertSee('6281345678901');

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_seeded_store_owner_and_customer_can_login_via_web(): void
    {
        $this->seed(StoreAndUserSeeder::class);

        $this->post('/login', [
            'email' => 'owner@icl-commerce.local',
            'password' => 'wrong',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => 'owner@icl-commerce.local',
            'password' => 'password',
        ])->assertRedirect('/account');

        $this->get('/account')
            ->assertOk()
            ->assertSee('Toko Utama ICL')
            ->assertSee('Pemilik Toko');

        $this->post('/logout')->assertRedirect('/');

        $this->post('/login', [
            'email' => 'pembeli@icl-commerce.local',
            'password' => 'password',
        ])->assertRedirect('/account');

        $this->get('/account')
            ->assertOk()
            ->assertSee('Pembeli Demo');
    }
}
