<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReferenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RegionSeeder::class, CategorySeeder::class]);
    }

    public function test_gn_03_regions_returns_five_items_in_seeder_order(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/regions')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'OK')
            ->assertJsonCount(5, 'data');

        $this->assertSame(
            ['Gunungkidul', 'Bantul', 'Sleman', 'Kulon Progo', 'Kota Yogyakarta'],
            array_column($response->json('data'), 'name'),
        );

        $this->assertSame(
            Region::query()->orderBy('id')->pluck('id')->all(),
            array_column($response->json('data'), 'id'),
        );
    }

    public function test_gn_03_categories_returns_four_items_in_seeder_order(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'OK')
            ->assertJsonCount(4, 'data');

        $this->assertSame(
            ['Kuliner', 'Fashion', 'Kerajinan', 'Jasa'],
            array_column($response->json('data'), 'name'),
        );

        $this->assertSame(
            Category::query()->orderBy('id')->pluck('id')->all(),
            array_column($response->json('data'), 'id'),
        );
    }

    public function test_reference_endpoints_require_token(): void
    {
        $this->getJson('/api/regions')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->getJson('/api/categories')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }
}
