<?php

namespace App\Http\Requests\Dsr;

use App\Enums\PaymentMethod;
use App\Models\DsrCashDeposit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDsrCollectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('dsr-sales.manage') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'collection_date' => ['required', 'date'],
            'submission_key' => ['required', 'uuid'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::in(array_keys(PaymentMethod::options()))],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'reference_no' => ['nullable', 'string', 'max:100', 'unique:customer_collections,reference_no'],
            'note' => ['nullable', 'string', 'max:1000'],
            'allocations' => ['required', 'array', 'min:1', 'max:30'],
            'allocations.*.sales_invoice_id' => ['required', 'integer', 'exists:sales_invoices,id', 'distinct'],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $reference = trim((string) $this->input('reference_no'));
            if ($reference !== '' && DsrCashDeposit::query()->where('reference_no', $reference)->exists()) {
                $validator->errors()->add('reference_no', 'This reference is already used by a deposit.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'allocations.max' => 'A collection can be allocated across up to 30 invoices at once.',
            'allocations.*.amount.min' => 'Each invoice allocation must be greater than zero.',
        ];
    }
}
