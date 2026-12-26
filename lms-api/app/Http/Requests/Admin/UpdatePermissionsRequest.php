<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['required', 'array', 'min:1', 'max:200'],
            'permissions.*.role' => ['required', 'string', Rule::in(['student', 'instructor', 'admin'])],
            'permissions.*.permission' => ['required', 'string', 'max:80'],
            'permissions.*.allowed' => ['required', 'boolean'],
        ];
    }
}
