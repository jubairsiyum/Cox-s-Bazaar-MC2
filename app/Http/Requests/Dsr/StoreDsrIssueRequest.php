<?php

namespace App\Http\Requests\Dsr;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDsrIssueRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('dsr-stock.manage') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_value' => ['required', 'numeric', 'min:0'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ];
    }
}
