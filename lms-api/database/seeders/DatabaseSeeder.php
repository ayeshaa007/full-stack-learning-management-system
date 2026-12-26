<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the platform's reference categories only.
     *
     * No users, admins, credentials, courses, modules or lessons are seeded.
     */
    public function run(): void
    {
        $this->call(CategorySeeder::class);
        $this->call(AcademicStructureSeeder::class);
    }
}
