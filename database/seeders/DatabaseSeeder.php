<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
            BrandSeeder::class,
            TagSeeder::class,
            ProductSeeder::class,
            NewsSeeder::class,
            CheckoutSettingsSeeder::class,
            GeoDictionarySeeder::class,
        ]);
    }
}
