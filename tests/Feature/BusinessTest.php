<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RegionSeeder::class, CategorySeeder::class]);
        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_bu_01_create_business_without_files(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->post('/api/businesses', $this->payload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Usaha berhasil ditambahkan.')
            ->assertJsonPath('data.name', 'Dapur Bu Sari')
            ->assertJsonPath('data.banner_url', null)
            ->assertJsonPath('data.has_document', false)
            ->assertJsonPath('data.document_url', null)
            ->assertJsonPath('data.products', []);

        $this->assertDatabaseHas('businesses', [
            'user_id' => $user->id,
            'name' => 'Dapur Bu Sari',
            'banner_path' => null,
            'document_path' => null,
        ]);
    }

    public function test_bu_02_create_business_with_banner_and_document(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->post('/api/businesses', $this->payload([
            'banner' => UploadedFile::fake()->image('banner.jpg'),
            'document' => UploadedFile::fake()->create('izin.pdf', 100, 'application/pdf'),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.has_document', true);

        $business = Business::query()->firstOrFail();

        $this->assertNotNull($business->banner_path);
        $this->assertNotNull($business->document_path);
        $this->assertStringStartsWith("banners/{$business->id}/", $business->banner_path);
        $this->assertStringStartsWith("documents/{$business->id}/", $business->document_path);

        Storage::disk('public')->assertExists($business->banner_path);
        Storage::disk('local')->assertExists($business->document_path);

        $this->assertStringContainsString('banners/'.$business->id.'/', $response->json('data.banner_url'));
        $this->assertSame(
            url('/api/businesses/'.$business->id.'/document'),
            $response->json('data.document_url'),
        );
    }

    public function test_bu_03_description_of_601_characters_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses', $this->payload(['description' => str_repeat('a', 601)]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors('description');
    }

    public function test_bu_04_description_of_600_characters_is_accepted(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses', $this->payload(['description' => str_repeat('a', 600)]))
            ->assertCreated();
    }

    public function test_bu_05_invalid_phone_number_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses', $this->payload(['phone' => 'abc']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Nomor telepon tidak valid. Gunakan awalan 0, 62, atau +62.');
    }

    public function test_bu_06_unknown_category_or_region_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses', $this->payload(['category_id' => 99999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        $this->post('/api/businesses', $this->payload(['region_id' => 99999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('region_id');
    }

    public function test_bu_07_gif_banner_or_oversized_banner_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses', $this->payload([
            'banner' => UploadedFile::fake()->image('banner.gif'),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('banner');

        $this->post('/api/businesses', $this->payload([
            'banner' => UploadedFile::fake()->create('banner.jpg', 5121, 'image/jpeg'),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('banner');
    }

    public function test_bu_08_png_or_docx_document_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses', $this->payload([
            'document' => UploadedFile::fake()->image('dokumen.png'),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');

        $this->post('/api/businesses', $this->payload([
            'document' => UploadedFile::fake()->create(
                'dokumen.docx',
                100,
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');
    }

    public function test_bu_09_index_only_returns_own_businesses(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        Business::factory()->count(2)->create(['user_id' => $user->id]);
        Business::factory()->create(['user_id' => $other->id, 'name' => 'Usaha Orang Lain']);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/businesses')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $names = array_column($response->json('data'), 'name');

        $this->assertNotContains('Usaha Orang Lain', $names);
        $this->assertArrayHasKey('region', $response->json('data.0'));
        $this->assertArrayNotHasKey('banner_path', $response->json('data.0'));
    }

    public function test_bu_10_show_other_users_business_is_forbidden(): void
    {
        $business = Business::factory()->create();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/businesses/'.$business->id)
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_bu_11_update_own_business_changes_updated_at(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create([
            'user_id' => $user->id,
            'name' => 'Nama Lama',
        ]);

        $business->forceFill(['updated_at' => now()->subDay()])->saveQuietly();

        Sanctum::actingAs($user);

        $this->travel(5)->minutes();

        $response = $this->post('/api/businesses/'.$business->id, $this->payload(['name' => 'Nama Baru']))
            ->assertOk()
            ->assertJsonPath('message', 'Usaha berhasil diperbarui.')
            ->assertJsonPath('data.name', 'Nama Baru');

        $business->refresh();

        $this->assertSame('Nama Baru', $business->name);
        $this->assertTrue($business->updated_at->greaterThan(now()->subDay()));
        $this->assertSame($business->updated_at->toIso8601String(), $response->json('data.updated_at'));
    }

    public function test_bu_12_update_only_banner_replaces_file_and_changes_updated_at(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create([
            'user_id' => $user->id,
            'banner_path' => 'banners/'.$user->id.'/old.jpg',
        ]);

        $business->forceFill(['updated_at' => now()->subDay()])->saveQuietly();

        Storage::disk('public')->put($business->banner_path, 'old');

        Sanctum::actingAs($user);

        $this->travel(5)->minutes();

        $response = $this->post('/api/businesses/'.$business->id, $this->payload([
            'name' => $business->name,
            'description' => $business->description,
            'banner' => UploadedFile::fake()->image('banner-baru.jpg'),
        ]))
            ->assertOk();

        $business->refresh();

        Storage::disk('public')->assertMissing('banners/'.$user->id.'/old.jpg');
        Storage::disk('public')->assertExists($business->banner_path);
        $this->assertNotSame('banners/'.$user->id.'/old.jpg', $business->banner_path);
        $this->assertTrue($business->updated_at->greaterThan(now()->subDay()));
        $this->assertNotSame(
            now()->subDay()->toIso8601String(),
            $response->json('data.updated_at'),
        );
    }

    public function test_bu_13_update_with_remove_banner_deletes_file(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create([
            'user_id' => $user->id,
            'banner_path' => 'banners/'.$user->id.'/old.jpg',
        ]);

        Storage::disk('public')->put($business->banner_path, 'old');

        Sanctum::actingAs($user);

        $this->post('/api/businesses/'.$business->id, $this->payload([
            'name' => $business->name,
            'description' => $business->description,
            'remove_banner' => '1',
        ]))
            ->assertOk()
            ->assertJsonPath('data.banner_url', null);

        $business->refresh();

        $this->assertNull($business->banner_path);
        Storage::disk('public')->assertMissing('banners/'.$user->id.'/old.jpg');
    }

    public function test_bu_14_update_without_files_or_remove_flags_keeps_existing_files(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create([
            'user_id' => $user->id,
            'banner_path' => 'banners/'.$user->id.'/old.jpg',
            'document_path' => 'documents/'.$user->id.'/old.pdf',
        ]);

        Storage::disk('public')->put($business->banner_path, 'old');
        Storage::disk('local')->put($business->document_path, 'old');

        Sanctum::actingAs($user);

        $this->post('/api/businesses/'.$business->id, $this->payload([
            'name' => 'Nama Diperbarui',
            'description' => $business->description,
        ]))
            ->assertOk()
            ->assertJsonPath('data.has_document', true);

        $business->refresh();

        $this->assertSame('banners/'.$user->id.'/old.jpg', $business->banner_path);
        $this->assertSame('documents/'.$user->id.'/old.pdf', $business->document_path);
        Storage::disk('public')->assertExists($business->banner_path);
        Storage::disk('local')->assertExists($business->document_path);
    }

    public function test_bu_15_update_other_users_business_is_forbidden_and_keeps_data(): void
    {
        $business = Business::factory()->create(['name' => 'Nama Asli']);

        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/businesses/'.$business->id, $this->payload(['name' => 'Nama Diubah']))
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertSame('Nama Asli', $business->fresh()->name);
    }

    public function test_bu_16_delete_own_business_removes_products_and_all_files(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create([
            'user_id' => $user->id,
            'banner_path' => 'banners/10/banner.jpg',
            'document_path' => 'documents/10/document.pdf',
        ]);

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'image_path' => 'products/10/image.jpg',
        ]);

        Storage::disk('public')->put($business->banner_path, 'banner');
        Storage::disk('local')->put($business->document_path, 'document');
        Storage::disk('public')->put($product->image_path, 'image');

        Sanctum::actingAs($user);

        $this->deleteJson('/api/businesses/'.$business->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Usaha berhasil dihapus.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('businesses', ['id' => $business->id]);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);

        Storage::disk('public')->assertMissing('banners/10/banner.jpg');
        Storage::disk('local')->assertMissing('documents/10/document.pdf');
        Storage::disk('public')->assertMissing('products/10/image.jpg');
    }

    public function test_bu_17_delete_other_users_business_is_forbidden(): void
    {
        $business = Business::factory()->create();

        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson('/api/businesses/'.$business->id)
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertDatabaseHas('businesses', ['id' => $business->id]);
    }

    public function test_bu_18_user_can_own_and_list_multiple_businesses(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->post('/api/businesses', $this->payload(['name' => 'Usaha Satu']))->assertCreated();
        $this->post('/api/businesses', $this->payload(['name' => 'Usaha Dua']))->assertCreated();

        $response = $this->getJson('/api/businesses')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $names = array_column($response->json('data'), 'name');

        $this->assertContains('Usaha Satu', $names);
        $this->assertContains('Usaha Dua', $names);
    }

    public function test_business_endpoints_require_token(): void
    {
        $business = Business::factory()->create();

        $this->getJson('/api/businesses')->assertUnauthorized();
        $this->post('/api/businesses', $this->payload(), ['Accept' => 'application/json'])->assertUnauthorized();
        $this->getJson('/api/businesses/'.$business->id)->assertUnauthorized();
        $this->post('/api/businesses/'.$business->id, $this->payload(), ['Accept' => 'application/json'])->assertUnauthorized();
        $this->deleteJson('/api/businesses/'.$business->id)->assertUnauthorized();
        $this->getJson('/api/businesses/'.$business->id.'/document')->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Dapur Bu Sari',
            'category_id' => Category::query()->orderBy('id')->value('id'),
            'phone' => '081234567890',
            'region_id' => Region::query()->orderBy('id')->value('id'),
            'description' => 'Aneka olahan tempe.',
        ], $overrides);
    }
}
