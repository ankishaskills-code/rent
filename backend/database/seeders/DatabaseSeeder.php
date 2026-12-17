<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Reference data only — no fake listings or users are seeded. Safe to re-run. */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            LocationSeeder::class,
            CategorySeeder::class,
            AmenitySeeder::class,
            PlanSeeder::class,
            SettingSeeder::class,
            PageSeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
