<?php

declare(strict_types=1);

namespace App\Http\Requests\PurchaseOrder;

use App\Models\PurchaseOrder;
use App\Services\LocationScope;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Header details of a received purchase. The products it took in are frozen
 * once stock has been posted, so only the reference, date, supplier, branch,
 * tax and document can change.
 */
class UpdatePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('purchaseOrder')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var PurchaseOrder $order */
        $order = $this->route('purchaseOrder');

        return [
            'order_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:50', Rule::unique('purchase_orders', 'reference_no')->ignore($order->id)->whereNull('deleted_at')],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id', $this->accessibleLocationRule()],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'document' => ['nullable', 'file', 'max:5120', 'mimes:pdf,csv,zip,doc,docx,jpeg,jpg,png'],
        ];
    }

    /**
     * Strict branch isolation: purchases may only be edited for the user's
     * own branch (the Super Admin may purchase for any branch).
     */
    protected function accessibleLocationRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->user() === null || ! LocationScope::canAccess($this->user(), $value)) {
                $fail('You may only manage purchases of your own branch.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'order_date' => 'Date',
            'reference_no' => 'Reference No',
            'supplier_id' => 'Supplier',
            'location_id' => 'Business Location',
            'tax_rate' => 'Purchase Tax',
            'document' => 'Attach Document',
        ];
    }
}
