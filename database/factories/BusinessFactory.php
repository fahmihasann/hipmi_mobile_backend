<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Category;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => fn () => Category::query()->inRandomOrder()->value('id')
                ?? Category::create(['name' => 'Kuliner'])->id,
            'region_id' => fn () => Region::query()->inRandomOrder()->value('id')
                ?? Region::create(['name' => 'Bantul'])->id,
            'name' => fake()->company(),
            'phone' => fake()->numerify('08##########'),
            'description' => fake()->sentence(12),
            'banner_path' => null,
            'document_path' => null,
        ];
    }
}
