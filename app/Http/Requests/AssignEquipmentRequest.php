<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    public function rules(): array
    {
        return ['recipient_name' => ['required', 'string', 'max:255'], 'recipient_department' => ['nullable', 'string', 'max:255'], 'submission_key' => ['required', 'uuid']];
    }
}
