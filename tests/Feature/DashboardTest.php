<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RegionSeeder::class, CategorySeeder::class]);
    }

    public function test_db_01_dashboard_returns_counts_and_excludes_unverified_members(): void
    {
        $verifiedUsers = User::factory()->count(3)->create();
        User::factory()->count(2)->unverified()->create();

        $businesses = collect();

        foreach ($verifiedUsers as $index => $user) {
            $businesses->push(
                Business::factory()->create(['user_id' => $user->id]),
            );

            if ($index < 2) {
                $businesses->push(
                    Business::factory()->create(['user_id' => $user->id]),
                );
            }
        }

        $this->assertCount(5, $businesses);

        foreach ($businesses as $index => $business) {
            $productCount = $index === 0 ? 3 : 1;

            Product::factory()->count($productCount)->create([
                'business_id' => $business->id,
            ]);
        }

        Sanctum::actingAs($verifiedUsers->first());

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'OK')
            ->assertJsonPath('data.members_count', 3)
            ->assertJsonPath('data.businesses_count', 5)
            ->assertJsonPath('data.products_count', 7)
            ->assertJsonPath('data.new_businesses_this_month', 5);
    }

    public function test_db_02_new_businesses_this_month_ignores_previous_month(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->travelTo(now()->subMonthNoOverflow()->startOfMonth()->addDays(2));

        Business::factory()->create(['user_id' => $user->id]);

        $this->travelBack();

        Business::factory()->create(['user_id' => $user->id]);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.businesses_count', 2)
            ->assertJsonPath('data.new_businesses_this_month', 1);
    }

    public function test_dashboard_requires_token(): void
    {
        $this->getJson('/api/dashboard')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }
}
