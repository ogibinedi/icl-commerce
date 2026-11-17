<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_api_v1_health_endpoint_returns_expected_contract(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'service',
                    'version',
                    'currency',
                    'timestamp',
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.version', 'v1')
            ->assertJsonPath('data.currency', 'IDR');
    }
}
