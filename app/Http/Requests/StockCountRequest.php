<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    public function rules(): array
    {
        return ['item_id' => ['required', 'integer', Rule::exists('items', 'id')], 'location_id' => ['required', 'integer', Rule::exists('locations', 'id')], 'counted_quantity' => ['required', 'string', 'max:19'], 'expected_quantity' => [Rule::requiredIf($this->routeIs('counts.store')), 'nullable', 'string', 'max:19'], 'minimum_quantity' => ['nullable', 'string', 'max:19'], 'reason' => ['required', 'string', 'max:1000'], 'submission_key' => ['required', 'uuid']];
    }
}
