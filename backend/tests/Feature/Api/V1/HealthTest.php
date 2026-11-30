<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_api_v1_health_returns_expected_contract(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'TrovJet API is running')
            ->assertJsonPath('data.service', 'TrovJet API')
            ->assertJsonPath('data.version', 'v1')
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['service', 'version', 'status', 'timestamp'],
            ]);
    }

    public function test_root_and_up_health_endpoints_return_ok(): void
    {
        $this->getJson('/')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok');

        $this->get('/up')->assertOk();
    }
}
