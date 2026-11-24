<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private int $queryCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RegionSeeder::class, CategorySeeder::class]);
        Storage::fake('public');

        DB::listen(function (): void {
            $this->queryCount++;
        });
    }

    public function test_kt_01_catalog_endpoints_require_token(): void
    {
        $this->getJson('/api/catalog')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->getJson('/api/catalog/1')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_kt_02_index_lists_businesses_of_all_users_with_owner_region_and_product_count(): void
    {
        $budi = User::factory()->create(['name' => 'Budi Santoso']);
        $sari = User::factory()->create(['name' => 'Sari Dewi']);

        $bantul = $this->region('Bantul');
        $sleman = $this->region('Sleman');

        $dapur = Business::factory()->create([
            'user_id' => $budi->id,
            'region_id' => $bantul->id,
            'name' => 'Dapur Bu Sari',
            'description' => 'Aneka olahan tempe.',
            'updated_at' => now()->subMinute(),
        ]);
        $warung = Business::factory()->create([
            'user_id' => $sari->id,
            'region_id' => $sleman->id,
            'name' => 'Warung Sate',
            'updated_at' => now(),
        ]);

        Product::factory()->count(3)->create(['business_id' => $dapur->id]);

        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data');

        $items = collect($response->json('data'))->keyBy('id');
        $dapurItem = $items[$dapur->id];

        $this->assertSame('Dapur Bu Sari', $dapurItem['name']);
        $this->assertSame('Budi Santoso', $dapurItem['owner_name']);
        $this->assertSame('Aneka olahan tempe.', $dapurItem['description']);
        $this->assertSame(['id' => $bantul->id, 'name' => 'Bantul'], $dapurItem['region']);
        $this->assertSame(3, $dapurItem['products_count']);
        $this->assertArrayHasKey('banner_url', $dapurItem);
        $this->assertArrayNotHasKey('document_url', $dapurItem);

        $warungItem = $items[$warung->id];
        $this->assertSame('Sari Dewi', $warungItem['owner_name']);
        $this->assertSame(0, $warungItem['products_count']);
        $this->assertSame('Warung Sate', $response->json('data.0.name'));
    }

    public function test_kt_03_search_by_partial_business_name_is_case_insensitive(): void
    {
        $this->createBusiness(['name' => 'Dapur Bu Sari']);
        $this->createBusiness(['name' => 'Warung Sate']);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/catalog?search=dapur')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Dapur Bu Sari');

        $this->getJson('/api/catalog?search=DAPUR')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Dapur Bu Sari');
    }

    public function test_kt_04_search_by_region_name_returns_businesses_in_that_region(): void
    {
        $this->createBusiness([
            'name' => 'Toko Aneka',
            'region_id' => $this->region('Bantul')->id,
        ]);
        $this->createBusiness([
            'name' => 'Toko B',
            'region_id' => $this->region('Sleman')->id,
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/catalog?search=bantul')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Toko Aneka')
            ->assertJsonPath('data.0.region.name', 'Bantul');
    }

    public function test_kt_05_percent_and_underscore_in_search_are_treated_as_literal_text(): void
    {
        $this->createBusiness(['name' => 'Diskon 100% Spesial']);
        $this->createBusiness(['name' => 'Promo_Spesial']);
        $this->createBusiness(['name' => 'Toko Biasa']);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/catalog?'.http_build_query(['search' => '%']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Diskon 100% Spesial');

        $this->getJson('/api/catalog?'.http_build_query(['search' => '_']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Promo_Spesial');
    }

    public function test_kt_06_search_without_results_returns_empty_data_and_zero_total(): void
    {
        $this->createBusiness(['name' => 'Dapur Bu Sari']);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/catalog?search=tidakada')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_kt_07_pagination_is_applied_and_per_page_is_clamped_to_fifty(): void
    {
        $user = User::factory()->create();
        Business::factory()->count(60)->create([
            'user_id' => $user->id,
            'region_id' => $this->region('Bantul')->id,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/catalog?per_page=5')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 60)
            ->assertJsonPath('meta.last_page', 12);

        $this->getJson('/api/catalog?per_page=500')
            ->assertOk()
            ->assertJsonCount(50, 'data')
            ->assertJsonPath('meta.per_page', 50)
            ->assertJsonPath('meta.total', 60)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_kt_08_query_count_is_constant_regardless_of_number_of_businesses(): void
    {
        $user = User::factory()->create();
        $attributes = [
            'user_id' => $user->id,
            'region_id' => $this->region('Bantul')->id,
        ];

        Business::factory()->count(5)->create($attributes);

        Sanctum::actingAs($user);

        $queriesForFive = $this->countQueries(function (): void {
            $this->getJson('/api/catalog?per_page=50')
                ->assertOk()
                ->assertJsonCount(5, 'data');
        });

        Business::factory()->count(20)->create($attributes);

        $queriesForTwentyFive = $this->countQueries(function (): void {
            $this->getJson('/api/catalog?per_page=50')
                ->assertOk()
                ->assertJsonCount(25, 'data');
        });

        $this->assertSame($queriesForFive, $queriesForTwentyFive);
        $this->assertLessThanOrEqual(6, $queriesForTwentyFive);
    }

    public function test_kt_09_detail_returns_allowed_fields_and_products_without_owner_region_category_or_document(): void
    {
        $owner = User::factory()->create(['name' => 'Budi Santoso']);
        $business = Business::factory()->create([
            'user_id' => $owner->id,
            'region_id' => $this->region('Bantul')->id,
            'name' => 'Dapur Bu Sari',
            'phone' => '081234567890',
            'description' => 'Aneka olahan tempe.',
            'banner_path' => 'banners/1/banner.webp',
            'document_path' => 'documents/1/dokumen.pdf',
        ]);

        Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Produk Lama',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
        Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Produk Baru',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/catalog/'.$business->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $business->id)
            ->assertJsonPath('data.name', 'Dapur Bu Sari')
            ->assertJsonPath('data.phone', '081234567890')
            ->assertJsonPath('data.description', 'Aneka olahan tempe.')
            ->assertJsonPath('data.banner_url', Storage::disk('public')->url('banners/1/banner.webp'))
            ->assertJsonCount(2, 'data.products')
            ->assertJsonPath('data.products.0.name', 'Produk Baru')
            ->assertJsonPath('data.products.1.name', 'Produk Lama')
            ->assertJsonMissingPath('data.owner_name')
            ->assertJsonMissingPath('data.region')
            ->assertJsonMissingPath('data.category')
            ->assertJsonMissingPath('data.document_url')
            ->assertJsonMissingPath('data.document_path')
            ->assertJsonMissingPath('data.banner_path');

        $this->assertSame(
            ['id', 'name', 'phone', 'description', 'banner_url', 'products'],
            array_keys($response->json('data')),
        );
    }

    public function test_kt_10_detail_of_unknown_business_returns_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/catalog/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_search_longer_than_one_hundred_characters_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/catalog?search='.str_repeat('a', 101))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors('search');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createBusiness(array $attributes = []): Business
    {
        return Business::factory()->create(array_merge([
            'region_id' => $this->region('Bantul')->id,
        ], $attributes));
    }

    private function region(string $name): Region
    {
        return Region::query()->where('name', $name)->firstOrFail();
    }

    private function countQueries(callable $callback): int
    {
        $this->queryCount = 0;

        $callback();

        return $this->queryCount;
    }
}
