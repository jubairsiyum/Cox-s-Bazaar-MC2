<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Moves every live supplier payable from the purchase orders onto Supplier
 * Invoices, so payments can be cleared strictly against invoice references.
 *
 * Only purchases that already carried a supplier due are converted (approved
 * or legacy, not cancelled, not deleted). Each becomes one invoice with a
 * snapshot of its lines, and each approved purchase payment becomes an
 * allocation on that invoice. The purchase orders themselves are left
 * untouched as history, and suppliers.purchase_due keeps its value because
 * the invoices carry the same remaining amounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        $orders = DB::table('purchase_orders')
            ->whereNull('deleted_at')
            ->where('purchase_status', '!=', 'cancelled')
            ->where(fn ($query) => $query->whereNull('approval_status')->orWhere('approval_status', 'approved'))
            ->where('grand_total', '>', 0)
            ->orderBy('id')
            ->get();

        foreach ($orders as $order) {
            $grandTotal = round((float) $order->grand_total, 2);
            $paid = min(round((float) $order->paid_amount, 2), $grandTotal);
            $due = round($grandTotal - $paid, 2);

            $invoiceId = DB::table('supplier_invoices')->insertGetId([
                'invoice_no' => 'SI-'.$order->reference_no,
                'supplier_id' => $order->supplier_id,
                'location_id' => $order->location_id,
                'invoice_date' => substr((string) $order->order_date, 0, 10),
                'total_amount' => $grandTotal,
                'paid_amount' => $paid,
                'due_amount' => $due,
                'payment_status' => $paid <= 0 ? 'due' : ($paid >= $grandTotal ? 'paid' : 'partial'),
                'notes' => 'Migrated from purchase '.$order->reference_no.'.',
                'legacy_purchase_order_id' => $order->id,
                'created_by' => $order->created_by,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $items = DB::table('purchase_order_items')
                ->where('purchase_order_id', $order->id)
                ->orderBy('id')
                ->get();

            foreach ($items as $item) {
                $subtotal = round((float) $item->subtotal, 2);
                $tax = round($subtotal * (float) $order->tax_rate / 100, 2);
                $brandName = $item->brand_id !== null
                    ? DB::table('brands')->where('id', $item->brand_id)->value('name')
                    : null;

                DB::table('supplier_invoice_items')->insert([
                    'supplier_invoice_id' => $invoiceId,
                    'purchase_order_id' => $order->id,
                    'purchase_order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'brand_name' => $brandName ?? $item->brand_name,
                    'model' => $item->model,
                    'storage' => $item->storage,
                    'color' => $item->color,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => round((float) $item->unit_price, 2),
                    'subtotal' => $subtotal,
                    'tax_amount' => $tax,
                    'line_total' => round($subtotal + $tax, 2),
                    'received_on' => substr((string) $order->order_date, 0, 10),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $payments = DB::table('purchase_payments')
                ->where('purchase_order_id', $order->id)
                ->where('status', 'approved')
                ->orderBy('id')
                ->get();

            foreach ($payments as $payment) {
                DB::table('supplier_payment_allocations')->insert([
                    'purchase_payment_id' => $payment->id,
                    'supplier_invoice_id' => $invoiceId,
                    'amount' => round((float) $payment->amount, 2),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        DB::table('purchase_payments')
            ->whereNull('supplier_id')
            ->update([
                'supplier_id' => DB::raw('(SELECT purchase_orders.supplier_id FROM purchase_orders WHERE purchase_orders.id = purchase_payments.purchase_order_id)'),
            ]);
    }

    public function down(): void
    {
        $invoiceIds = DB::table('supplier_invoices')->whereNotNull('legacy_purchase_order_id')->pluck('id');

        DB::table('supplier_payment_allocations')->whereIn('supplier_invoice_id', $invoiceIds)->delete();
        DB::table('supplier_invoice_items')->whereIn('supplier_invoice_id', $invoiceIds)->delete();
        DB::table('supplier_invoices')->whereIn('id', $invoiceIds)->delete();
    }
};
