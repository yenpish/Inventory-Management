<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadBulkReceiptRequest extends FormRequest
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
        return ['csv' => ['required', 'file', 'extensions:csv', 'max:256'], 'submission_key' => ['required', 'uuid']];
    }

    public function messages(): array
    {
        return ['csv.required' => 'Choose a CSV file.', 'csv.file' => 'Choose a valid CSV file.', 'csv.extensions' => 'Use a .csv file.', 'csv.max' => 'The CSV must be 256 KB or smaller.'];
    }
}
