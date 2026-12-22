<?php

namespace Tests\Feature\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorResponseTest extends TestCase
{
    private function assertErrorEnvelope(\Illuminate\Testing\TestResponse $response, int $status): void
    {
        $response
            ->assertStatus($status)
            ->assertJsonStructure(['success', 'message', 'data'])
            ->assertJson([
                'success' => false,
                'data' => null,
            ]);

        $this->assertIsString($response->json('message'));
        $this->assertNotSame('', $response->json('message'));
    }

    public function test_unknown_api_route_returns_not_found_envelope(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $this->assertErrorEnvelope($response, 404);
        $response->assertJson(['message' => 'Resource not found.']);
    }

    public function test_unsupported_api_method_returns_method_not_allowed_envelope(): void
    {
        $response = $this->postJson('/api/v1/health');

        $this->assertErrorEnvelope($response, 405);
        $response->assertJson(['message' => 'Method not allowed.']);
    }

    public function test_validation_failure_returns_unprocessable_entity_envelope(): void
    {
        Route::middleware('api')->post('/api/v1/_test/validation', function (Request $request) {
            $request->validate([
                'email' => ['required', 'email'],
            ]);
        });

        $response = $this->postJson('/api/v1/_test/validation', []);

        $this->assertErrorEnvelope($response, 422);
        $response->assertJson([
            'message' => 'The email field is required.',
        ]);
    }

    public function test_unauthenticated_request_returns_unauthorized_envelope(): void
    {
        Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/_test/protected', function () {
            return response()->json(['ok' => true]);
        });

        $response = $this->getJson('/api/v1/_test/protected');

        $this->assertErrorEnvelope($response, 401);
        $response->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_allowed_frontend_origin_receives_cors_headers(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization, content-type',
        ])->options('/api/v1/health');

        $response->assertNoContent();
        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        $response->assertHeader('Access-Control-Allow-Methods', 'POST');
        $response->assertHeader('Access-Control-Allow-Headers', 'authorization, content-type');
    }

    public function test_unconfigured_origin_is_not_granted_cors_access(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://evil.example',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/health');

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
