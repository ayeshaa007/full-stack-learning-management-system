<?php

namespace App\Http\Requests\Instructor;

use App\Models\QuestionBank;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreQuestionBankRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->isMethod('post') && $this->route('course') !== null) {
            return Gate::allows('update', $this->route('course'));
        }

        $bank = $this->route('bank');

        return $bank instanceof QuestionBank && $bank->course !== null && Gate::allows('update', $bank->course);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => [$this->isMethod('post') ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
