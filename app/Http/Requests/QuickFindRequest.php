<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuickFindRequest extends FormRequest
{
    protected $redirectRoute = 'find.index';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['q.string' => 'Enter a search term.', 'q.max' => 'Use 100 characters or fewer.'];
    }
}
