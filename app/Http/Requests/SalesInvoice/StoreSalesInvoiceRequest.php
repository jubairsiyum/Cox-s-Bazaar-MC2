<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesInvoice;

use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Services\MoneyMath;
use App\Services\SalesScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationRule;
use Illuminate\Validation\Validator;

class StoreSalesInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SalesInvoice::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'invoice_date' => ['required', 'date'],
            'submission_key' => ['nullable', 'uuid'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'dsr_profile_id' => ['nullable', 'integer', 'exists:dsr_profiles,id'],
            'sale_channel' => ['nullable', 'in:warehouse,sr,dsr'],
            'sales_order_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $order = SalesOrder::query()->find($value);

                    if ($order === null || ! SalesScope::canAccessRecord($this->user(), $order)) {
                        $fail('The selected sales order is invalid.');
                    }
                },
            ],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.unit_id' => ['required', 'integer', 'distinct', 'exists:units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('dsr_profile_id') && MoneyMath::comp((string) $this->input('paid_amount', '0'), '0') > 0) {
                $validator->errors()->add('paid_amount', 'Record representative initial payments from the Field Sales workflow so cash custody is tracked.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'invoice_date' => 'Invoice Date',
            'customer_id' => 'Customer',
            'dsr_profile_id' => 'DSR',
            'sales_order_id' => 'Sales Order',
            'location_id' => 'Business Location',
            'tax_rate' => 'Tax Rate',
            'paid_amount' => 'Amount Paid',
            'items' => 'Products',
            'items.*.unit_id' => 'Product',
            'items.*.quantity' => 'Quantity',
            'items.*.unit_price' => 'Rate',
            'items.*.discount' => 'Discount',
        ];
    }
}
