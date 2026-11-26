<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'submission_key' => ['required', 'uuid'],
            'next' => ['nullable', Rule::in(['repair'])],
        ];
    }
}
