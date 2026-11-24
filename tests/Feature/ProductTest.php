<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RegionSeeder::class, CategorySeeder::class]);
        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_pd_01_create_product_without_image(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user);

        $this->post('/api/businesses/'.$business->id.'/products', $this->payload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Produk berhasil ditambahkan.')
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.name', 'Keripik Tempe')
            ->assertJsonPath('data.description', 'Renyah, tanpa pengawet.')
            ->assertJsonPath('data.price', 15000)
            ->assertJsonPath('data.image_url', null)
            ->assertJsonMissingPath('data.image_path');

        $this->assertDatabaseHas('products', [
            'business_id' => $business->id,
            'name' => 'Keripik Tempe',
            'price' => 15000,
            'image_path' => null,
        ]);
    }

    public function test_pd_02_create_product_with_image(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user);

        $response = $this->post('/api/businesses/'.$business->id.'/products', $this->payload([
            'image' => UploadedFile::fake()->image('keripik.jpg'),
        ]))
            ->assertCreated();

        $product = Product::query()->firstOrFail();

        $this->assertNotNull($product->image_path);
        $this->assertStringStartsWith("products/{$business->id}/", $product->image_path);
        Storage::disk('public')->assertExists($product->image_path);

        $this->assertStringContainsString('products/'.$business->id.'/', $response->json('data.image_url'));
    }

    public function test_pd_03_negative_or_non_numeric_price_is_rejected(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user);

        $this->post('/api/businesses/'.$business->id.'/products', $this->payload(['price' => -1]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors('price');

        $this->post('/api/businesses/'.$business->id.'/products', $this->payload(['price' => 'seribu']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_pd_04_empty_name_is_rejected(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user);

        $this->post('/api/businesses/'.$business->id.'/products', $this->payload(['name' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_pd_05_create_product_on_other_users_business_is_forbidden(): void
    {
        $business = Business::factory()->create();

        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses/'.$business->id.'/products', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_pd_06_update_own_product_replaces_image(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'image_path' => "products/{$business->id}/old.jpg",
        ]);

        Storage::disk('public')->put($product->image_path, 'old');

        Sanctum::actingAs($user);

        $response = $this->post('/api/products/'.$product->id, $this->payload([
            'name' => 'Keripik Baru',
            'image' => UploadedFile::fake()->image('baru.jpg'),
        ]))
            ->assertOk()
            ->assertJsonPath('message', 'Produk berhasil diperbarui.')
            ->assertJsonPath('data.name', 'Keripik Baru');

        $product->refresh();

        Storage::disk('public')->assertMissing("products/{$business->id}/old.jpg");
        Storage::disk('public')->assertExists($product->image_path);
        $this->assertNotSame("products/{$business->id}/old.jpg", $product->image_path);
        $this->assertStringContainsString('products/'.$business->id.'/', $response->json('data.image_url'));
    }

    public function test_pd_07_update_with_remove_image_deletes_file(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'image_path' => "products/{$business->id}/old.jpg",
        ]);

        Storage::disk('public')->put($product->image_path, 'old');

        Sanctum::actingAs($user);

        $this->post('/api/products/'.$product->id, $this->payload(['remove_image' => '1']))
            ->assertOk()
            ->assertJsonPath('data.image_url', null);

        $product->refresh();

        $this->assertNull($product->image_path);
        Storage::disk('public')->assertMissing("products/{$business->id}/old.jpg");
    }

    public function test_pd_08_update_or_delete_other_users_product_is_forbidden(): void
    {
        $business = Business::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Nama Asli',
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/products/'.$product->id, $this->payload(['name' => 'Nama Diubah']))
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->deleteJson('/api/products/'.$product->id)
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertSame('Nama Asli', $product->fresh()->name);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_pd_09_delete_product_removes_image(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'image_path' => "products/{$business->id}/image.jpg",
        ]);

        Storage::disk('public')->put($product->image_path, 'image');

        Sanctum::actingAs($user);

        $this->deleteJson('/api/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Produk berhasil dihapus.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        Storage::disk('public')->assertMissing("products/{$business->id}/image.jpg");
    }

    public function test_product_endpoints_require_token(): void
    {
        $business = Business::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);

        $this->post('/api/businesses/'.$business->id.'/products', $this->payload(), ['Accept' => 'application/json'])
            ->assertUnauthorized();
        $this->post('/api/products/'.$product->id, $this->payload(), ['Accept' => 'application/json'])
            ->assertUnauthorized();
        $this->deleteJson('/api/products/'.$product->id)->assertUnauthorized();
    }

    public function test_create_product_rejects_unsupported_image_type(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user);

        $this->post('/api/businesses/'.$business->id.'/products', $this->payload([
            'image' => UploadedFile::fake()->image('gambar.gif'),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
    }

    public function test_business_detail_lists_products_newest_first(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create(['user_id' => $user->id]);

        $older = Product::factory()->create([
            'business_id' => $business->id,
            'created_at' => now()->subDay(),
        ]);
        $newer = Product::factory()->create([
            'business_id' => $business->id,
            'created_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/businesses/'.$business->id)
            ->assertOk()
            ->assertJsonCount(2, 'data.products');

        $this->assertSame($newer->id, $response->json('data.products.0.id'));
        $this->assertSame($older->id, $response->json('data.products.1.id'));
    }

    public function test_deleting_business_removes_all_product_images(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create([
            'user_id' => $user->id,
            'banner_path' => "banners/{$user->id}/banner.jpg",
        ]);

        Storage::disk('public')->put($business->banner_path, 'banner');

        $products = Product::factory()->count(3)->create([
            'business_id' => $business->id,
        ]);

        foreach ($products as $index => $product) {
            $product->forceFill(['image_path' => "products/{$business->id}/{$index}.jpg"])->save();
            Storage::disk('public')->put($product->image_path, 'image');
        }

        Sanctum::actingAs($user);

        $this->deleteJson('/api/businesses/'.$business->id)->assertOk();

        Storage::disk('public')->assertMissing($business->banner_path);

        foreach ($products as $product) {
            Storage::disk('public')->assertMissing($product->image_path);
        }

        $this->assertDatabaseCount('products', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Keripik Tempe',
            'description' => 'Renyah, tanpa pengawet.',
            'price' => 15000,
        ], $overrides);
    }
}
