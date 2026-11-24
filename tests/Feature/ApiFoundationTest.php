<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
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
            ->assertHeader('Content-Type', 'application/json')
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

    public function test_unexpected_error_returns_generic_json_server_error_when_debug_is_disabled(): void
    {
        config(['app.debug' => false]);

        Route::get('/api/_server-error-probe', function () {
            throw new RuntimeException('Detail internal yang tidak boleh bocor.');
        });

        $response = $this->getJson('/api/_server-error-probe')
            ->assertStatus(500)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'code' => 'SERVER_ERROR',
                'errors' => null,
                'data' => null,
            ]);

        $this->assertStringNotContainsString('Detail internal', $response->getContent());
        $this->assertStringNotContainsString('RuntimeException', $response->getContent());
    }
}
