<?php

namespace App\Http\Requests;

use App\Models\Equipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('asset_tag'))) {
            $this->merge(['asset_tag' => mb_strtoupper(trim($this->input('asset_tag')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer', Rule::exists('items', 'id')->where('tracking_type', 'asset')->where('is_active', true)->whereNull('deleted_at')],
            'asset_tag' => ['required', 'string', 'max:255', Rule::unique('equipment', 'asset_tag')],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'brand' => ['required', 'string', 'max:255'],
            'model' => ['required', 'string', 'max:255'],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'status' => ['required', Rule::in(array_keys(Equipment::RegistrationStatuses))],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['item_id' => 'asset item', 'location_id' => 'location', 'asset_tag' => 'asset tag', 'serial_number' => 'serial number'];
    }
}
