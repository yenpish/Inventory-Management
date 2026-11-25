<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    public function rules(): array
    {
        return ['item_id' => ['required', 'integer', Rule::exists('items', 'id')], 'from_location_id' => ['required', 'integer', Rule::exists('locations', 'id')], 'to_location_id' => ['required', 'integer', 'different:from_location_id', Rule::exists('locations', 'id')], 'quantity' => ['required', 'string', 'max:19'], 'reason' => ['required', 'string', 'max:1000'], 'reference' => ['nullable', 'string', 'max:255'], 'submission_key' => ['required', 'uuid']];
    }
}
