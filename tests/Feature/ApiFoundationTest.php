<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_ping_returns_success_envelope(): void
    {
        $response = $this->getJson('/api/ping')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'pong',
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['time'],
            ]);

        $this->assertStringEndsWith('+07:00', $response->json('data.time'));
    }

    public function test_unknown_api_path_returns_json_not_found(): void
    {
        $this->getJson('/api/tidak-ada')
            ->assertNotFound()
            ->assertJson([
                'success' => false,
                'message' => 'Data tidak ditemukan.',
                'code' => 'NOT_FOUND',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_protected_api_route_requires_token(): void
    {
        Route::middleware('auth:sanctum')->get('/api/_protected-probe', function () {
            return response()->json(['ok' => true]);
        });

        $this->getJson('/api/_protected-probe')
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'message' => 'Anda belum login.',
                'code' => 'UNAUTHENTICATED',
                'errors' => null,
                'data' => null,
            ]);
    }
}
