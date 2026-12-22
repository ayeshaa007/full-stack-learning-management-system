<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isStudent() ?? false;
    }

    /**
     * Client-supplied prices, discounts and totals are intentionally ignored.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'course_id' => [
                'required',
                'string',
                'size:26',
                'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/',
                Rule::exists('courses', 'public_id'),
            ],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'idempotency_key' => [
                'sometimes',
                'nullable',
                'string',
                'max:64',
                'regex:/^[A-Za-z0-9_.:-]+$/',
            ],
        ];
    }
}
