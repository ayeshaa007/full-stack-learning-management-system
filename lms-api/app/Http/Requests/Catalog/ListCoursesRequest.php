<?php

namespace App\Http\Requests\Catalog;

use App\Support\CourseLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ListCoursesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100', Rule::exists('categories', 'slug')],
            'categories' => ['sometimes', 'array', 'max:50'],
            'categories.*' => ['string', 'max:100', 'distinct', Rule::exists('categories', 'slug')],
            'level' => ['sometimes', 'nullable', 'string', Rule::in(CourseLevel::values())],
            'levels' => ['sometimes', 'array', 'max:10'],
            'levels.*' => ['string', 'distinct', Rule::in(CourseLevel::values())],
            'min_price' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'max_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'price_type' => ['sometimes', 'nullable', 'string', Rule::in(['free', 'paid'])],
            'min_rating' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:5'],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in([
                'relevance',
                'newest',
                'latest',
                'oldest',
                'rating',
                'popularity',
                'price_asc',
                'price_desc',
                'title_asc',
                'title_desc',
            ])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $min = $this->input('min_price');
            $max = $this->input('max_price');

            if (is_numeric($min) && is_numeric($max) && (int) $max < (int) $min) {
                $validator->errors()->add('max_price', 'The maximum price must be greater than or equal to the minimum price.');
            }
        });
    }
}
