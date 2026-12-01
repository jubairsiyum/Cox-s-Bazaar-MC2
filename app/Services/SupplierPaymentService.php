<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPaymentAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Records, applies and reverses supplier payments.
 *
 * A payment clears one or more supplier invoices. Each allocation moves its
 * exact amount onto the invoice it names, and the invoice recalculates its own
 * remaining due. The supplier's purchase due and the paying cash/bank account
 * move by the payment total. Reversing a payment restores all of those.
 */
class SupplierPaymentService
{
    public function __construct(private AccountBalanceService $balances) {}

    /**
     * Record a payment against the given invoices and apply it immediately.
     *
     * @param  array{supplier_id: int, payment_date: string, account_id: int|null, method: string|null, note: string|null}  $attributes
     * @param  array<int, float|string>  $allocations  supplier invoice id => amount to clear on that invoice
     *
     * @throws RuntimeException when an allocation is not payable on its invoice.
     */
    public function record(array $attributes, array $allocations, User $actor): PurchasePayment
    {
        $allocations = collect($allocations)
            ->map(fn ($amount): float => round((float) $amount, 2))
            ->filter(fn (float $amount): bool => $amount > 0);

        if ($allocations->isEmpty()) {
            throw new RuntimeException('Enter an amount for at least one invoice.');
        }

        return DB::transaction(function () use ($attributes, $allocations, $actor): PurchasePayment {
            $payment = PurchasePayment::query()->create([
                'supplier_id' => $attributes['supplier_id'],
                'account_id' => $attributes['account_id'],
                'amount' => round((float) $allocations->sum(), 2),
                'payment_date' => $attributes['payment_date'],
                'method' => $attributes['method'],
                'note' => $attributes['note'],
                'status' => ApprovalStatus::Approved,
                'created_by' => $actor->id,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            foreach ($allocations as $invoiceId => $amount) {
                $payment->allocations()->create([
                    'supplier_invoice_id' => (int) $invoiceId,
                    'amount' => $amount,
                ]);
            }

            $this->apply($payment);

            return $payment;
        });
    }

    /**
     * Apply a payment: clear each allocated invoice, reduce the supplier's
     * purchase due and debit the paying account.
     *
     * @throws RuntimeException when an allocation exceeds its invoice's due.
     */
    public function apply(PurchasePayment $payment): void
    {
        $payment->loadMissing('allocations');

        foreach ($payment->allocations as $allocation) {
            $this->moveInvoicePaid($allocation, 1);
        }

        $amount = round((float) $payment->amount, 2);

        $this->moveSupplierDue($payment->supplier_id, -$amount);

        if ($payment->account_id) {
            $this->balances->debit($payment->account_id, $amount);
        }
    }

    /**
     * Reverse a previously applied payment: restore every invoice's due, the
     * supplier's purchase due and the paying account's balance.
     */
    public function reverse(PurchasePayment $payment): void
    {
        $payment->loadMissing('allocations');

        foreach ($payment->allocations as $allocation) {
            $this->moveInvoicePaid($allocation, -1);
        }

        $amount = round((float) $payment->amount, 2);

        $this->moveSupplierDue($payment->supplier_id, $amount);

        if ($payment->account_id) {
            $this->balances->credit($payment->account_id, $amount);
        }
    }

    /**
     * Move an allocation's amount onto (+1) or off (−1) its invoice.
     */
    private function moveInvoicePaid(SupplierPaymentAllocation $allocation, int $direction): void
    {
        /** @var SupplierInvoice $invoice */
        $invoice = SupplierInvoice::query()->whereKey($allocation->supplier_invoice_id)->lockForUpdate()->firstOrFail();

        $amount = round((float) $allocation->amount, 2);

        if ($direction > 0 && $amount > round((float) $invoice->due_amount, 2)) {
            throw new RuntimeException("The amount exceeds the remaining due of invoice {$invoice->invoice_no}.");
        }

        $invoice->paid_amount = round(max(0, (float) $invoice->paid_amount + ($direction * $amount)), 2);
        $invoice->save();
    }

    /**
     * Shift the supplier's purchase due by the given signed amount.
     */
    private function moveSupplierDue(?int $supplierId, float $delta): void
    {
        if ($supplierId === null) {
            return;
        }

        $supplier = Supplier::query()->whereKey($supplierId)->lockForUpdate()->first();

        $supplier?->update([
            'purchase_due' => round(max(0, (float) $supplier->purchase_due + $delta), 2),
        ]);
    }
}
