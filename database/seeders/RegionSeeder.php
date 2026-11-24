<?php

namespace Database\Seeders;

use App\Models\Region;
use Illuminate\Database\Seeder;

class RegionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $regions = [
            'Gunungkidul',
            'Bantul',
            'Sleman',
            'Kulon Progo',
            'Kota Yogyakarta',
        ];

        foreach ($regions as $name) {
            Region::updateOrCreate(['name' => $name]);
        }
    }
}
