<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmStockIssueBatchRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:2097152'],
            'rows' => ['prohibited'],
            'location_id' => ['prohibited'],
            'item_id' => ['prohibited'],
            'quantity' => ['prohibited'],
            'reference' => ['prohibited'],
            'reason' => ['prohibited'],
            'submission_key' => ['prohibited'],
        ];
    }
}
