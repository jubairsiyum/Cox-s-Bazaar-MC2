<?php

declare(strict_types=1);

namespace App\Http\Requests\StockTransfer;

use App\Enums\StockTransferStatus;
use App\Models\Location;
use App\Models\StockTransfer;
use App\Services\LocationScope;
use App\Services\StockService;
use App\Services\StockTransferService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('stockTransfer')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var StockTransfer $transfer */
        $transfer = $this->route('stockTransfer');
        $status = $transfer->status;

        // "Received" is only reachable through the receiving manager's approval.
        $allowedStatuses = collect(StockTransferStatus::transitionsFrom($status))
            ->reject(fn (StockTransferStatus $s) => $s === StockTransferStatus::Received && $status !== StockTransferStatus::Received)
            ->map(fn (StockTransferStatus $s) => $s->value)
            ->all();

        $rules = [
            'transfer_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:50', Rule::unique('stock_transfers', 'reference_no')->whereNull('deleted_at')->ignore($transfer->id)],
            'status' => ['required', Rule::in($allowedStatuses)],
            'from_location_id' => ['required', 'integer', 'exists:locations,id', $this->accessibleFromLocationRule()],
            'to_recipient' => ['required', 'string', 'max:30'],
            'to_location_id' => ['nullable', 'integer', 'exists:locations,id', 'different:from_location_id', 'required_if:to_recipient_type,location'],
            'to_dsr_profile_id' => ['nullable', 'integer', 'exists:dsr_profiles,id', 'required_if:to_recipient_type,dsr'],
            'shipping_charges' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'additional_notes' => ['nullable', 'string', 'max:1000'],
        ];

        // Line items are only editable while the transfer is still a draft;
        // once stock has moved, quantities are frozen.
        if ($status === StockTransferStatus::Draft) {
            $rules = array_merge($rules, [
                'items' => ['required', 'array', 'min:1'],
                'items.*.unit_id' => ['required_without:items.*.product_unit_ids', 'integer', 'exists:units,id', 'distinct'],
                'items.*.quantity' => ['required_without:items.*.product_unit_ids', 'integer', 'min:1', $this->quantityWithinSourceStockRule()],
                'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
                'items.*.product_unit_ids' => ['nullable', 'array', 'min:1'],
                'items.*.product_unit_ids.*' => ['integer', 'distinct', 'exists:product_units,id'],
            ]);
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        if (blank($this->input('to_recipient')) && filled($this->input('to_location_id'))) {
            $this->merge(['to_recipient' => 'location:'.$this->input('to_location_id')]);
        }

        [$type, $id] = array_pad(explode(':', (string) $this->input('to_recipient'), 2), 2, null);

        $this->merge([
            'to_recipient_type' => $type,
            'to_location_id' => $type === 'location' ? (int) $id : null,
            'to_dsr_profile_id' => $type === 'dsr' ? (int) $id : null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.product_unit_ids.*.exists' => 'One of the selected IMEI units no longer exists. Search and select it again.',
            'items.*.product_unit_ids.*.distinct' => 'The same IMEI unit cannot be added twice.',
            'items.*.unit_id.required_without' => 'Add a product or select its IMEI units.',
            'items.*.quantity.required_without' => 'Enter a quantity or select its IMEI units.',
        ];
    }

    /**
     * Outlet Managers may only dispatch stock from their own location.
     */
    protected function accessibleFromLocationRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->user() === null || ! LocationScope::canAccess($this->user(), $value)) {
                $fail('You may only dispatch stock from your own location.');
            }
        };
    }

    /**
     * A line may not ask for more than the source location has available.
     */
    protected function quantityWithinSourceStockRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $location = Location::query()->find((int) $this->input('from_location_id'));
            $unitId = (int) data_get($this->all(), str_replace('.quantity', '.unit_id', $attribute));

            if ($location === null || $unitId === 0) {
                return;
            }

            $available = StockService::availableForLocation($unitId, $location->id);

            if ((int) $value > $available) {
                $fail(StockTransferService::availabilityMessage($available, $location->name));
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'transfer_date' => 'Date',
            'reference_no' => 'Reference No',
            'status' => 'Status',
            'from_location_id' => 'Location (From)',
            'to_location_id' => 'Location (To)',
            'shipping_charges' => 'Shipping Charges',
            'additional_notes' => 'Additional Notes',
            'items' => 'Products',
            'items.*.unit_id' => 'Product',
            'items.*.quantity' => 'Quantity',
            'items.*.unit_price' => 'Unit Price',
            'items.*.product_unit_ids' => 'IMEI units',
            'items.*.product_unit_ids.*' => 'IMEI unit',
        ];
    }
}
