<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_api_returns_json_for_missing_route_without_accept_header(): void
    {
        $this->get('/api/v1/missing')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_api_validation_uses_the_standard_error_response(): void
    {
        Route::middleware('api')->post('/api/v1/test-validation', function (Request $request) {
            $request->validate(['email' => ['required', 'email']]);
        });

        $this->post('/api/v1/test-validation', [])->assertUnprocessable()
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonValidationErrors(['email']);
    }

    public function test_api_returns_unauthorized_for_a_protected_route(): void
    {
        Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/test-protected', fn () => response()->noContent());

        $this->get('/api/v1/test-protected')->assertUnauthorized()->assertJsonStructure(['message']);
    }

    public function test_api_rejects_requests_after_the_rate_limit(): void
    {
        Route::middleware('api')->get('/api/v1/test-limit', fn () => response()->noContent());

        for ($request = 0; $request < 60; $request++) {
            $this->get('/api/v1/test-limit')->assertNoContent();
        }

        $this->get('/api/v1/test-limit')->assertTooManyRequests();
    }

    public function test_cors_only_allows_configured_origins(): void
    {
        config(['cors.allowed_origins' => ['https://frontend.example.test']]);
        Route::middleware('api')->get('/api/v1/test-cors', fn () => response()->noContent());

        $allowed = $this->call('OPTIONS', '/api/v1/test-cors', server: [
            'HTTP_ORIGIN' => 'https://frontend.example.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $allowed->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://frontend.example.test');

        $denied = $this->call('OPTIONS', '/api/v1/test-cors', server: [
            'HTTP_ORIGIN' => 'https://other.example.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $denied->assertHeader('Access-Control-Allow-Origin', 'https://frontend.example.test');
    }
}
