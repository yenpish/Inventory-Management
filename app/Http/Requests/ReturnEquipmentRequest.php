<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
            'return_confirmed' => ['accepted'],
            'next' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['return_confirmed.accepted' => 'Confirm the equipment return.'];
    }
}
