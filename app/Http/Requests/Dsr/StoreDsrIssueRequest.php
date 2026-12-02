<?php

namespace App\Http\Requests\Dsr;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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
            'submission_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.unit_id' => ['required', 'integer', 'distinct', 'exists:units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'movement' => ['nullable', 'in:issue,return,damage,adjustment_in,adjustment_out'],
            'approval_reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('items') && $this->filled('unit_id') && $this->filled('quantity')) {
            $this->merge(['items' => [['unit_id' => $this->input('unit_id'), 'quantity' => $this->input('quantity')]]]);
        }
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('movement') === 'damage' && blank($this->input('note'))) {
                $validator->errors()->add('note', 'Provide a reason when recording damaged stock.');
            }
            if (str_starts_with((string) $this->input('movement'), 'adjustment_') && blank($this->input('approval_reference'))) {
                $validator->errors()->add('approval_reference', 'An authorized adjustment reference is required.');
            }
        }];
    }
}
