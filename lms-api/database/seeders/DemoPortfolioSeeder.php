<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DemoPortfolioSeeder extends Seeder
{
    /**
     * Explicit entrypoint for the public portfolio demonstration data.
     *
     * This seeder is intentionally not part of DatabaseSeeder. Run it via
     * `php artisan demo:seed` after reviewing the target environment.
     */
    public function run(): void
    {
        $this->call(CategorySeeder::class);
        $this->call(AcademicStructureSeeder::class);
        $this->call(DemoAccountSeeder::class);

        $demoAdmin = \App\Models\User::query()
            ->where('email', \App\Models\User::DEMO_ADMIN_EMAIL)
            ->first();

        if (! $demoAdmin instanceof \App\Models\User || ! $demoAdmin->isDemoAdmin()) {
            throw new \RuntimeException('The demo administrator account is missing or does not have the admin role.');
        }

        $this->call(DemoCourseSeeder::class);
    }
}
