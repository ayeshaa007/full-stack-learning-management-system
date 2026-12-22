<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Seed the platform's default course categories only. No courses,
     * instructors, students, or credentials are seeded.
     */
    public function run(): void
    {
        $categories = [
            ['name' => 'Web Development', 'slug' => 'web-development', 'icon' => "\u{1F4BB}"],
            ['name' => 'App Development', 'slug' => 'app-development', 'icon' => "\u{1F4F1}"],
            ['name' => 'Graphic Designing', 'slug' => 'graphic-designing', 'icon' => "\u{1F3A8}"],
            ['name' => 'Database', 'slug' => 'database', 'icon' => "\u{1F5C4}\u{FE0F}"],
            ['name' => 'Speaking Languages', 'slug' => 'speaking-languages', 'icon' => "\u{1F5E3}\u{FE0F}"],
            ['name' => 'Digital Marketing', 'slug' => 'digital-marketing', 'icon' => "\u{1F4C8}"],
        ];

        foreach ($categories as $category) {
            Category::query()->updateOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'icon' => $category['icon'],
                ]
            );
        }
    }
}
