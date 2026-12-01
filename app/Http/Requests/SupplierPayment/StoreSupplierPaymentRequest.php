<?php

declare(strict_types=1);

namespace App\Http\Requests\SupplierPayment;

use App\Models\PurchasePayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationRule;

/**
 * A supplier payment clearing one or more supplier invoices. Each selected
 * invoice carries the exact amount applied to it; the payment total is the sum.
 */
class StoreSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can('supplier-payments.manage') || $user->can('finance.manage'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'payment_date' => ['required', 'date'],
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'method' => ['nullable', 'string', 'max:20', ...PurchasePayment::methodRules()],
            'note' => ['nullable', 'string', 'max:500'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'supplier',
            'payment_date' => 'payment date',
            'account_id' => 'paying account',
            'allocations' => 'invoices',
            'allocations.*' => 'amount for an invoice',
        ];
    }
}
