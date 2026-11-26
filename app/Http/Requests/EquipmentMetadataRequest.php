<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EquipmentMetadataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    public function rules(): array
    {
        return ['brand' => ['required', 'string', 'max:255'], 'model' => ['required', 'string', 'max:255'], 'serial_number' => ['nullable', 'string', 'max:255']];
    }
}
