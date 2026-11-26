<?php

namespace App\Http\Requests;

use App\Models\Equipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EquipmentFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'operational' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
            'item' => ['nullable', 'integer', Rule::exists('items', 'id')],
            'location' => ['nullable', 'integer', Rule::exists('locations', 'id')],
            'status' => ['nullable', Rule::in(array_keys(Equipment::Statuses))],
            'records' => ['nullable', Rule::in(['current', 'archived', 'all'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['q' => 'search text', 'item' => 'asset item'];
    }
}
