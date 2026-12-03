<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EquipmentActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    public function rules(): array
    {
        return ['token' => [Rule::requiredIf($this->route('action') === 'return-repair'), 'nullable', 'string'], 'location_id' => [Rule::excludeIf(in_array($this->route('action'), ['retire', 'dispose'], true)), Rule::requiredIf($this->route('action') === 'transfer'), 'nullable', 'integer', Rule::exists('locations', 'id')], 'reason' => ['required', 'string', 'max:1000'], 'submission_key' => ['required', 'uuid']];
    }
}
