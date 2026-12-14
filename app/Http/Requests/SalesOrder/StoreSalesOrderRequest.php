<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrder;

use App\Enums\PaymentMethod;
use App\Helpers\Money;
use App\Models\SalesOrder;
use App\Services\CustomerResolver;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SalesOrder::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order_date' => ['required', 'date'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'mobile_no' => ['required', 'string', 'max:50'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cart_discount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.unit_id' => ['required', 'integer', 'distinct', 'exists:units,id'],
            'items.*.product_unit_ids' => ['nullable', 'array'],
            'items.*.product_unit_ids.*' => ['integer', 'distinct', 'exists:product_units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'confirm_and_invoice' => ['nullable', 'boolean'],
            'payment_method' => ['required_if:confirm_and_invoice,1', 'nullable', 'string', Rule::enum(PaymentMethod::class)],
            'amount_received' => ['required_if:confirm_and_invoice,1', 'nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'previous_due_paid' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }

    /**
     * Reject customer details that already belong to another customer —
     * name, phone and email are unique identities. Conflicts with the
     * customer the submission resolves to are fine (that profile is
     * reused/updated).
     *
     * @return array<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach (CustomerResolver::identityConflicts(
                    (int) $this->input('customer_id') ?: null,
                    $this->input('customer_name'),
                    $this->input('mobile_no'),
                    $this->input('customer_email')
                ) as $field => $conflict) {
                    $validator->errors()->add(
                        $field,
                        __('validation.unique', ['attribute' => $validator->getDisplayableAttribute($field)])
                    );
                }

                if ($this->boolean('confirm_and_invoice') && ! $validator->errors()->has('amount_received')) {
                    $subtotal = collect($this->input('items', []))->sum(function ($item): float {
                        $qty = (float) ($item['quantity'] ?? 0);
                        $rate = (float) ($item['unit_price'] ?? 0);
                        $discount = (float) ($item['discount'] ?? 0);

                        return max(0.0, round(($qty * $rate) - $discount, 2));
                    });
                    $taxRate = (float) ($this->input('tax_rate') ?? 0);
                    $cartDiscount = min($subtotal, max(0.0, round((float) ($this->input('cart_discount') ?? 0), 2)));
                    $taxableBase = max(0.0, round($subtotal - $cartDiscount, 2));
                    $grandTotal = round($taxableBase + ($taxableBase * $taxRate / 100), 2);
                    $received = round((float) $this->input('amount_received'), 2);
                    $previousDuePaid = max(0.0, round((float) ($this->input('previous_due_paid') ?? 0), 2));
                    $totalPayable = round($grandTotal + $previousDuePaid, 2);
                    $isDue = $this->input('payment_method') === PaymentMethod::Due->value;

                    if ($isDue) {
                        if ($received < 0 || $received > $totalPayable + 0.01) {
                            $validator->errors()->add(
                                'amount_received',
                                'For a Due sale, the received amount must be between '.Money::format(0).' and '.Money::format($totalPayable).'.'
                            );
                        }
                    } elseif (abs($received - $totalPayable) > 0.01) {
                        $validator->errors()->add(
                            'amount_received',
                            'The received amount must equal '.Money::format($totalPayable).($previousDuePaid > 0 ? ' (order total + previous due settled).' : '. Full payment is required — partial payments are not accepted.')
                        );
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'order_date' => 'Order Date',
            'customer_id' => 'Customer',
            'customer_name' => 'Customer Name',
            'mobile_no' => 'Mobile No',
            'customer_email' => 'Email',
            'tax_rate' => 'Tax Rate',
            'cart_discount' => 'Discount',
            'items' => 'Products',
            'items.*.unit_id' => 'Product',
            'items.*.quantity' => 'Quantity',
            'items.*.unit_price' => 'Rate',
            'items.*.discount' => 'Discount',
            'payment_method' => 'Payment Method',
            'amount_received' => 'Amount Received',
        ];
    }
}
