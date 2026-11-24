<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PDF_CONTENT = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RegionSeeder::class, CategorySeeder::class]);
        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_do_01_owner_can_stream_document(): void
    {
        $business = $this->businessWithDocument();
        Sanctum::actingAs($business->user);

        $response = $this->get('/api/businesses/'.$business->id.'/document')
            ->assertOk();

        $this->assertSame(self::PDF_CONTENT, $response->streamedContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame(
            'inline; filename="dokumen-usaha-'.$business->id.'.pdf"',
            $response->headers->get('Content-Disposition'),
        );
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_do_02_other_user_cannot_download_document(): void
    {
        $business = $this->businessWithDocument();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/businesses/'.$business->id.'/document')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_do_03_document_requires_token(): void
    {
        $business = $this->businessWithDocument();

        $this->getJson('/api/businesses/'.$business->id.'/document')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_do_04_business_without_document_returns_file_not_found(): void
    {
        $business = Business::factory()->create(['document_path' => null]);

        Sanctum::actingAs($business->user);

        $this->getJson('/api/businesses/'.$business->id.'/document')
            ->assertNotFound()
            ->assertJsonPath('code', 'FILE_NOT_FOUND')
            ->assertJsonPath('success', false);
    }

    public function test_do_05_document_is_not_stored_on_public_disk(): void
    {
        $business = $this->businessWithDocument();

        $this->assertFalse(Storage::disk('public')->exists($business->document_path));
        $this->assertTrue(Storage::disk('local')->exists($business->document_path));
    }

    public function test_do_06_responses_never_expose_internal_paths(): void
    {
        $business = $this->businessWithDocument();
        $business->update(['banner_path' => 'banners/'.$business->id.'/banner.jpg']);
        Storage::disk('public')->put($business->banner_path, 'banner');

        Sanctum::actingAs($business->user);

        $responses = [
            $this->getJson('/api/businesses')->assertOk(),
            $this->getJson('/api/businesses/'.$business->id)->assertOk(),
            $this->post('/api/businesses/'.$business->id, [
                'name' => $business->name,
                'category_id' => $business->category_id,
                'phone' => $business->phone,
                'region_id' => $business->region_id,
                'description' => $business->description,
            ])->assertOk(),
        ];

        foreach ($responses as $response) {
            $json = $response->getContent();

            $this->assertStringNotContainsString('banner_path', $json);
            $this->assertStringNotContainsString('document_path', $json);
            $this->assertStringNotContainsString('image_path', $json);
            $this->assertStringNotContainsString('storage/app', $json);
        }
    }

    private function businessWithDocument(): Business
    {
        $business = Business::factory()->create([
            'document_path' => 'documents/1/dokumen.pdf',
        ]);

        Storage::disk('local')->put($business->document_path, self::PDF_CONTENT);

        return $business->load('user');
    }
}
