<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_returns_success_envelope(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'status',
                    'service',
                    'api_version',
                    'timestamp',
                ],
            ])
            ->assertJson([
                'success' => true,
                'message' => 'Service is healthy.',
                'data' => [
                    'status' => 'ok',
                    'service' => config('app.name'),
                    'api_version' => 'v1',
                ],
            ]);

        $this->assertIsString($response->json('data.timestamp'));
    }
}
