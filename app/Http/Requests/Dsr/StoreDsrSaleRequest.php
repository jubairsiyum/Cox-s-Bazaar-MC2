<?php

namespace App\Http\Requests\Dsr;

use App\Enums\PaymentMethod;
use App\Services\MoneyMath;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDsrSaleRequest extends FormRequest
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
            'invoice_date' => ['required', 'date'],
            'submission_key' => ['required', 'uuid'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'initial_payment_method' => ['nullable', Rule::in(array_keys(PaymentMethod::options()))],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.unit_id' => ['required', 'integer', 'distinct', 'exists:units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ($this->input('items', []) as $index => $item) {
                if (! isset($item['quantity'], $item['unit_price']) || ! is_numeric($item['quantity']) || ! is_numeric($item['unit_price'])) {
                    continue;
                }

                $gross = MoneyMath::mul((int) $item['quantity'], (string) $item['unit_price']);
                if (MoneyMath::comp((string) ($item['discount'] ?? '0'), $gross) > 0) {
                    $validator->errors()->add("items.{$index}.discount", 'Discount cannot exceed the line total.');
                }
            }
        });
    }
}
