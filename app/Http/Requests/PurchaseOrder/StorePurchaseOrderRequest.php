<?php

declare(strict_types=1);

namespace App\Http\Requests\PurchaseOrder;

use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Services\LocationScope;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A received purchase: the products the branch took in from a supplier. Stock
 * is added on save. Payment is not part of the receipt; it is recorded on the
 * supplier invoice generated from these products in the Supplier Due section.
 */
class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PurchaseOrder::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:50', Rule::unique('purchase_orders', 'reference_no')->whereNull('deleted_at')],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id', $this->accessibleLocationRule()],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'document' => ['nullable', 'file', 'max:5120', 'mimes:pdf,csv,zip,doc,docx,jpeg,jpg,png'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'items.*.brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'items.*.brand_name' => ['required', 'string', 'max:100'],
            'items.*.model' => ['required', 'string', 'max:100'],
            'items.*.storage' => ['nullable', 'string', 'max:100'],
            'items.*.color' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.imeis' => ['nullable', 'array'],
            'items.*.imeis.*' => ['required', 'string', 'max:30'],
        ];
    }

    /**
     * Validate scanned IMEI 1 codes: normalize, enforce count <= quantity,
     * reject duplicates within the order, and reject IMEIs already in inventory.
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

                $items = (array) $this->input('items', []);
                $seenInOrder = [];
                $allNormalized = [];

                foreach ($items as $index => $item) {
                    $rawImeis = array_values(array_filter(
                        (array) ($item['imeis'] ?? []),
                        static fn (mixed $v): bool => is_string($v) && trim($v) !== ''
                    ));

                    if ($rawImeis === []) {
                        continue;
                    }

                    $quantity = (int) ($item['quantity'] ?? 0);
                    if (count($rawImeis) > $quantity) {
                        $validator->errors()->add(
                            "items.{$index}.imeis",
                            'Scanned IMEI 1 count cannot exceed the line quantity.'
                        );

                        continue;
                    }

                    foreach ($rawImeis as $imeiIdx => $raw) {
                        $normalized = ProductUnit::normalizeImei($raw);
                        if ($normalized === null || strlen($normalized) > 30) {
                            $validator->errors()->add(
                                "items.{$index}.imeis.{$imeiIdx}",
                                "IMEI 1 '{$raw}' is not valid."
                            );

                            continue;
                        }

                        if (isset($seenInOrder[$normalized])) {
                            $validator->errors()->add(
                                "items.{$index}.imeis.{$imeiIdx}",
                                "IMEI 1 '{$normalized}' is duplicated in this purchase order."
                            );

                            continue;
                        }

                        $seenInOrder[$normalized] = "items.{$index}.imeis.{$imeiIdx}";
                        $allNormalized[] = $normalized;
                    }
                }

                if ($allNormalized === [] || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $existing = ProductUnit::query()
                    ->whereIn('imei_1', $allNormalized)
                    ->orWhereIn('imei_2', $allNormalized)
                    ->get(['imei_1', 'imei_2']);

                foreach ($existing as $unit) {
                    foreach (array_filter([$unit->imei_1, $unit->imei_2]) as $taken) {
                        if (isset($seenInOrder[$taken])) {
                            $validator->errors()->add(
                                $seenInOrder[$taken],
                                "IMEI 1 '{$taken}' is already registered in inventory."
                            );
                        }
                    }
                }
            },
        ];
    }

    /**
     * Strict branch isolation: purchases may only be recorded for the user's
     * own branch (the Super Admin may purchase for any branch).
     */
    protected function accessibleLocationRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->user() === null || ! LocationScope::canAccess($this->user(), $value)) {
                $fail('You may only record purchases for your own branch.');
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
            'items' => 'Products',
            'items.*.product_id' => 'Product',
            'items.*.unit_id' => 'Stock line',
            'items.*.brand_id' => 'Brand',
            'items.*.brand_name' => 'Brand',
            'items.*.model' => 'Model',
            'items.*.storage' => 'Storage',
            'items.*.color' => 'Color',
            'items.*.quantity' => 'Quantity',
            'items.*.unit_price' => 'Unit Price',
            'items.*.imeis' => 'IMEI 1 list',
            'items.*.imeis.*' => 'IMEI 1',
        ];
    }
}
