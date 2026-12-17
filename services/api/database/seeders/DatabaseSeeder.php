<?php

namespace Database\\Seeders;

use Illuminate\\Database\\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Catalogue metadata is safe to seed in every environment. It does not
        // grant paid-feature entitlements to any workspace.
        $this->call(FeatureCatalogueSeeder::class);
    }
}
