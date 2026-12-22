<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Category
    {
        return DB::transaction(function () use ($data): Category {
            $name = trim((string) $data['name']);
            $requestedSlug = isset($data['slug']) && is_string($data['slug'])
                ? strtolower(trim($data['slug']))
                : '';

            if ($requestedSlug !== '' && Category::query()->where('slug', $requestedSlug)->exists()) {
                throw ValidationException::withMessages([
                    'slug' => 'The slug has already been taken.',
                ]);
            }

            $category = new Category();
            $category->name = $name;
            $category->slug = $requestedSlug !== '' ? $requestedSlug : $this->uniqueSlug($name);
            $category->icon = $this->normalizeIcon($data['icon'] ?? null);
            $category->save();

            return $category->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data): Category {
            $locked = Category::query()->lockForUpdate()->findOrFail($category->id);

            if (array_key_exists('name', $data)) {
                $locked->name = trim((string) $data['name']);
            }

            if (array_key_exists('slug', $data) && is_string($data['slug']) && trim($data['slug']) !== '') {
                $slug = strtolower(trim($data['slug']));
                if (Category::query()->where('slug', $slug)->where('id', '!=', $locked->id)->exists()) {
                    throw ValidationException::withMessages([
                        'slug' => 'The slug has already been taken.',
                    ]);
                }
                $locked->slug = $slug;
            }

            if (array_key_exists('icon', $data)) {
                $locked->icon = $this->normalizeIcon($data['icon']);
            }

            $locked->save();

            return $locked->fresh();
        });
    }

    /**
     * Delete a category only when no courses depend on it.
     */
    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $locked = Category::query()->lockForUpdate()->findOrFail($category->id);

            if (Course::query()->where('category_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'category' => 'This category cannot be deleted while courses are assigned to it.',
                ]);
            }

            $locked->delete();
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'category';
        }

        $slug = $base;
        $suffix = 2;
        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function normalizeIcon(mixed $icon): ?string
    {
        if (! is_string($icon)) {
            return null;
        }

        $trimmed = trim($icon);

        return $trimmed === '' ? null : $trimmed;
    }
}
