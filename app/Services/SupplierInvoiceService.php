<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PurchaseStatus;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Generates supplier invoices from the product lines received on a day.
 *
 * An invoice takes a set of receipt lines from one supplier and one branch,
 * snapshots each line (brand, model, variant, quantity, price and tax) and
 * totals them. The full total starts as the amount due, which the supplier's
 * purchase due rises by. Any amount paid at generation is recorded afterwards
 * as a supplier payment allocated to this invoice, so the cash movement is
 * recorded the same way as every other payment.
 */
class SupplierInvoiceService
{
    /**
     * Create an invoice for the given receipt lines of the supplier.
     *
     * @param  Collection<int, PurchaseOrderItem>  $lines
     *
     * @throws RuntimeException when the lines cannot be invoiced together.
     */
    public static function generate(Supplier $supplier, Collection $lines, string $invoiceDate, ?string $notes, ?int $actorId): SupplierInvoice
    {
        if ($lines->isEmpty()) {
            throw new RuntimeException('Select at least one product to invoice.');
        }

        $lines->loadMissing(['purchaseOrder', 'brand', 'supplierInvoiceItem']);

        foreach ($lines as $line) {
            $order = $line->purchaseOrder;

            if ($order === null
                || (int) $order->supplier_id !== (int) $supplier->id
                || $order->purchase_status !== PurchaseStatus::Received
            ) {
                throw new RuntimeException('Only products received from this supplier can be invoiced.');
            }

            if ($line->supplierInvoiceItem !== null) {
                throw new RuntimeException("The product '{$line->displayName()}' is already on a supplier invoice.");
            }
        }

        $locationIds = $lines->pluck('purchaseOrder.location_id')->unique()->values();

        if ($locationIds->count() > 1) {
            throw new RuntimeException('An invoice can only cover products received at one branch.');
        }

        return DB::transaction(function () use ($supplier, $lines, $invoiceDate, $notes, $actorId, $locationIds): SupplierInvoice {
            $rows = $lines->map(fn (PurchaseOrderItem $line): array => self::lineFigures($line));
            $total = round((float) $rows->sum('line_total'), 2);

            $invoice = SupplierInvoice::query()->create([
                'supplier_id' => $supplier->id,
                'location_id' => $locationIds->first(),
                'invoice_date' => $invoiceDate,
                'total_amount' => $total,
                'paid_amount' => 0,
                'notes' => $notes,
                'created_by' => $actorId,
            ]);

            foreach ($lines as $index => $line) {
                $invoice->items()->create(array_merge($rows[$index], [
                    'purchase_order_id' => $line->purchase_order_id,
                    'purchase_order_item_id' => $line->id,
                    'product_id' => $line->product_id,
                    'brand_name' => $line->brand?->name ?? $line->brand_name,
                    'model' => $line->model,
                    'storage' => $line->storage,
                    'color' => $line->color,
                    'quantity' => (int) $line->quantity,
                    'unit_price' => round((float) $line->unit_price, 2),
                    'received_on' => $line->purchaseOrder->order_date->toDateString(),
                ]));
            }

            $supplierLocked = Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first();
            $supplierLocked?->update([
                'purchase_due' => round((float) $supplierLocked->purchase_due + (float) $invoice->due_amount, 2),
            ]);

            return $invoice->refresh();
        });
    }

    /**
     * Subtotal, tax and line total of one receipt line at its order's tax rate.
     *
     * @return array{subtotal: float, tax_amount: float, line_total: float}
     */
    public static function lineFigures(PurchaseOrderItem $line): array
    {
        $subtotal = round((float) $line->subtotal, 2);
        $taxRate = (float) ($line->purchaseOrder?->tax_rate ?? 0);
        $tax = round($subtotal * $taxRate / 100, 2);

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'line_total' => round($subtotal + $tax, 2),
        ];
    }
}
