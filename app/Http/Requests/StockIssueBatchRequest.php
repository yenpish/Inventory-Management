<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockIssueBatchRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manage-inventory') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'submission_key' => ['required', 'uuid'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:item_id,quantity'],
            'rows.*.item_id' => ['required', 'integer', 'distinct', 'exists:items,id'],
            'rows.*.quantity' => ['required', 'string', 'regex:/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', 'not_regex:/\A0+(?:\.0+)?\z/'],
            'reference' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rows.*.item_id.distinct' => 'Choose each item once.',
            'rows.*.quantity.regex' => 'Use a positive quantity with up to 14 integer digits and 4 decimal places.',
            'rows.*.quantity.not_regex' => 'Quantity must be greater than zero.',
        ];
    }

    public function attributes(): array
    {
        return ['location_id' => 'location', 'submission_key' => 'submission', 'rows.*.item_id' => 'stock item', 'rows.*.quantity' => 'quantity'];
    }
}
