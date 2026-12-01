<?php

declare(strict_types=1);

namespace App\Http\Requests\SupplierDue;

use App\Models\PurchasePayment;
use App\Models\SupplierInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationRule;

/**
 * Generate a supplier invoice from the products received on one day, with an
 * optional amount paid at generation (partial or full).
 */
class StoreSupplierInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SupplierInvoice::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'invoice_date' => ['required', 'date'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['required', 'integer', 'exists:purchase_order_items,id'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'method' => ['nullable', 'string', 'max:20', ...PurchasePayment::methodRules()],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'supplier',
            'invoice_date' => 'invoice date',
            'item_ids' => 'products',
            'paid_amount' => 'amount paid',
            'account_id' => 'paying account',
        ];
    }
}
