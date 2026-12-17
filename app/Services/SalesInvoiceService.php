<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountEntryStatus;
use App\Enums\AccountTransactionType;
use App\Enums\AccountType;
use App\Enums\PaymentMethod;
use App\Enums\ProductUnitStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\StockTransferStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\DsrProfile;
use App\Models\Location;
use App\Models\ProductUnit;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\Unit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a sales invoice's totals, stock effects and linked order in sync
 * with its draft → posted → voided lifecycle.
 *
 * Posting issues the stock-out for every line through StockService; voiding
 * brings the stock back and settles the invoice. Draft invoices are pure
 * documents and never touch stock.
 *
 * Sales orders settle the moment they are paid: {@see generateFromOrder()}
 * copies the order's line items into an invoice that is generated PAID IN
 * FULL (due = 0, payment status "Paid") and posted on the spot. The business
 * never sells on credit, so an order only produces its invoice once the
 * payment has been confirmed — and that single post is the only stock
 * effect the sale ever has.
 */
class SalesInvoiceService
{
    /**
     * Payment methods that should route into a Bank account when one is available.
     *
     * @var list<string>
     */
    private const BANK_PAYMENT_METHODS = ['bank', 'card', 'cheque', 'bkash', 'nagad', 'rocket'];

    /**
     * Recompute the header totals from the stored line items.
     *
     * @param  float|null  $taxRate  Tax rate to apply (keeps the current one when null).
     */
    public static function recalculate(SalesInvoice $invoice, ?float $taxRate = null): void
    {
        $invoice->load('items');

        $discount = '0.00';
        $subtotal = '0.00';

        foreach ($invoice->items as $item) {
            $discount = MoneyMath::add($discount, (string) ($item->discount ?? '0.00'));
            $subtotal = MoneyMath::add($subtotal, (string) ($item->subtotal ?? '0.00'));
        }

        $cartDiscount = MoneyMath::clean((string) ($invoice->cart_discount ?? '0.00'));
        $rate = $taxRate !== null ? (string) $taxRate : MoneyMath::clean((string) ($invoice->tax_rate ?? '0.00'));
        $taxableBase = MoneyMath::max('0.00', MoneyMath::sub($subtotal, $cartDiscount));
        $taxAmount = MoneyMath::percent($taxableBase, $rate);
        $grandTotal = MoneyMath::add($taxableBase, $taxAmount);
        $totalDiscount = MoneyMath::add($discount, $cartDiscount);

        $invoice->update([
            'subtotal' => $subtotal,
            'discount_amount' => $totalDiscount,
            'cart_discount' => $cartDiscount,
            'tax_rate' => $rate,
            'tax_amount' => $taxAmount,
            'grand_total' => $grandTotal,
        ]);
    }

    /**
     * Generate the invoice for a paid-in-full sales order and post it on the
     * spot: the invoice is copied from the order's line items, settled in
     * full (due = 0, payment status "Paid" — never "Payment Due") and the
     * stock-out takes effect immediately, like a POS quick sale. Call inside
     * the order's transaction so an {@see InsufficientStockException} rolls
     * the whole sale back.
     *
     * @throws InsufficientStockException
     */
    public static function generateFromOrder(
        SalesOrder $order,
        ?int $createdBy = null,
        ?string $paymentMethod = null,
        ?float $paidAmount = null
    ): SalesInvoice {
        $order->load('items.unit');

        $allocatedUnitIds = [];
        $soldImeiLabels = [];

        if ($order->location_id !== null) {
            foreach ($order->items as $item) {
                $productId = $item->unit?->product_id;
                if ($productId === null) {
                    continue;
                }

                $qtyNeeded = max(1, (int) $item->quantity);
                $requestedUnitIds = array_values(array_unique(array_filter(array_map('intval', (array) ($item->product_unit_ids ?? [])))));

                $baseUnitQuery = fn () => ProductUnit::query()
                    ->where('product_id', $productId)
                    ->where('location_id', (int) $order->location_id)
                    ->where('status', ProductUnitStatus::InStock->value)
                    ->when($allocatedUnitIds !== [], fn ($q) => $q->whereNotIn('id', $allocatedUnitIds))
                    ->whereDoesntHave('transferItems.transfer', fn ($q) => $q->whereIn('status', [
                        StockTransferStatus::Draft->value,
                        StockTransferStatus::InTransit->value,
                    ]));

                $availableUnits = collect();
                if ($requestedUnitIds !== []) {
                    $availableUnits = $baseUnitQuery()
                        ->whereIn('id', $requestedUnitIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->take($qtyNeeded)
                        ->get();
                }

                $remaining = $qtyNeeded - $availableUnits->count();
                if ($remaining > 0) {
                    $extraUnits = $baseUnitQuery()
                        ->when($availableUnits->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $availableUnits->pluck('id')->all()))
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->take($remaining)
                        ->get();
                    $availableUnits = $availableUnits->concat($extraUnits);
                }

                foreach ($availableUnits as $pu) {
                    $allocatedUnitIds[] = $pu->id;
                    $imeiLabel = $pu->imei_1 ?: $pu->imei_2;
                    if (filled($imeiLabel)) {
                        $soldImeiLabels[] = $imeiLabel;
                    }
                }
            }
        }

        $note = 'Generated from Sales Order '.$order->order_no;
        if ($soldImeiLabels !== []) {
            $note .= "\nIMEI: ".implode(', ', $soldImeiLabels);
        }

        $invoice = SalesInvoice::create([
            'invoice_date' => now(),
            'customer_id' => $order->customer_id,
            'sales_order_id' => $order->id,
            'location_id' => $order->location_id,
            'branch_id' => $order->branch_id,
            'status' => SalesInvoiceStatus::Draft,
            'cart_discount' => (float) ($order->cart_discount ?? 0),
            'tax_rate' => (float) $order->tax_rate,
            'note' => $note,
            'created_by' => $createdBy,
        ]);

        foreach ($order->items as $item) {
            $invoice->items()->create([
                'unit_id' => (int) $item->unit_id,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) $item->discount,
                'subtotal' => (float) $item->subtotal,
            ]);
        }

        self::recalculate($invoice, (float) $order->tax_rate);

        $initialPaid = $paidAmount !== null
            ? min((float) $invoice->grand_total, max(0.0, round($paidAmount, 2)))
            : (float) $invoice->grand_total;

        $invoice->update(['paid_amount' => $initialPaid]);

        $effectivePostMethod = $paymentMethod ?? $order->payment_method;
        if ($effectivePostMethod === PaymentMethod::Due->value && $initialPaid > 0) {
            $effectivePostMethod = PaymentMethod::Cash->value;
        }

        self::post($invoice, $effectivePostMethod);

        if ($allocatedUnitIds !== []) {
            ProductUnit::query()
                ->whereIn('id', $allocatedUnitIds)
                ->update([
                    'status' => ProductUnitStatus::Sold->value,
                    'location_id' => $order->location_id,
                ]);
        }

        return $invoice;
    }

    /**
     * Post a draft invoice: stock goes out and the invoice becomes final.
     *
     * @throws InsufficientStockException
     */
    public static function post(SalesInvoice $invoice, ?string $paymentMethod = null): void
    {
        DB::transaction(function () use ($invoice, $paymentMethod): void {
            // Concurrency & idempotency: lock invoice and prevent double posting
            $locked = SalesInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== SalesInvoiceStatus::Draft) {
                return;
            }

            if ($locked->location_id !== null && $locked->invoice_date !== null) {
                DayClosingService::assertDayNotClosed((int) $locked->location_id, $locked->invoice_date);
            }

            if ($locked->dsr_profile_id !== null) {
                $profile = DsrProfile::query()->with('user')->whereKey($locked->dsr_profile_id)->lockForUpdate()->firstOrFail();
                abort_unless($profile->status === 'active' && $profile->user?->isActive(), 422, 'Sales cannot be posted for an inactive representative.');
                if ($profile->isDsr()) {
                    abort_unless(app(DsrOperationsService::class)->retailerIsAssigned($profile, (int) $locked->customer_id), 403, 'The DSR is not assigned to this retailer.');
                }
                if ($profile->isSr()) {
                    abort_unless((int) $locked->location_id === (int) Location::mainWarehouse()?->id, 422, 'SR sales must be posted through the Main Warehouse.');
                }
                abort_unless(MoneyMath::comp((string) $locked->paid_amount, '0.00') === 0, 422, 'Use the Field Sales workflow to record the initial payment and cash custody correctly.');
            }

            $locked->load(['items.unit', 'location', 'customer', 'salesOrder']);

            // Sort units by ID to ensure deadlock-free consistent locking
            $sortedItems = $locked->items->sortBy('unit_id');

            foreach ($sortedItems as $item) {
                /** @var Unit $unit */
                $unit = $item->unit;

                if ($locked->dsr_profile_id === null) {
                    StockService::sell(
                        $unit,
                        (int) $item->quantity,
                        $locked,
                        "Sales invoice {$locked->invoice_no} posted.",
                        $locked->location_id !== null ? (int) $locked->location_id : null
                    );
                }
            }

            if ($locked->dsr_profile_id !== null) {
                app(DsrOperationsService::class)->consumeForSale($locked);
            }

            $locked->update([
                'status' => SalesInvoiceStatus::Posted,
                'posted_at' => now(),
            ]);

            // Credit the receiving account and record a completed Income entry in Finance
            $paidAmount = round((float) $locked->paid_amount, 2);
            if ($locked->dsr_profile_id === null && $locked->location_id !== null && $paidAmount > 0) {
                $effectiveMethod = strtolower(trim((string) ($paymentMethod ?? $locked->salesOrder?->payment_method ?? 'cash')));
                if ($effectiveMethod === '') {
                    $effectiveMethod = 'cash';
                }

                $receivingAccount = self::resolveReceivingAccount(
                    (int) $locked->location_id,
                    $effectiveMethod,
                    $locked->location?->name
                );

                app(AccountBalanceService::class)->credit($receivingAccount, $paidAmount);
                self::recordIncomeTransaction($locked, $receivingAccount, $paidAmount, $effectiveMethod);
            }

            self::syncLinkedOrder($locked);
            $invoice->refresh();
        });
    }

    /**
     * Void an invoice: a posted stock-out is reversed and nothing is owed.
     * Draft invoices never touched stock, so voiding one restores nothing.
     */
    public static function void(SalesInvoice $invoice, ?string $reason = null): void
    {
        DB::transaction(function () use ($invoice, $reason): void {
            $locked = SalesInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === SalesInvoiceStatus::Voided) {
                return;
            }

            $wasPosted = $locked->status === SalesInvoiceStatus::Posted;
            $paidAmount = round((float) $locked->paid_amount, 2);

            $locked->load('items.unit');

            if ($wasPosted) {
                if ($locked->dsr_profile_id === null) {
                    foreach ($locked->items->sortBy('unit_id') as $item) {
                        /** @var Unit $unit */
                        $unit = $item->unit;

                        StockService::restock(
                            $unit,
                            (int) $item->quantity,
                            $locked,
                            "Sales invoice {$locked->invoice_no} voided — stock restored.",
                            $locked->location_id !== null ? (int) $locked->location_id : null
                        );
                    }
                } else {
                    app(DsrOperationsService::class)->reverseSale($locked);
                }
            }

            $locked->update([
                'status' => SalesInvoiceStatus::Voided,
                'voided_at' => now(),
                'void_reason' => $reason,
                'due_amount' => 0,
            ]);

            // Reverse balance from the receiving account and cancel the linked Finance entry.
            if ($wasPosted && $locked->dsr_profile_id === null && $locked->location_id !== null && $paidAmount > 0) {
                $linkedTx = AccountTransaction::query()
                    ->where('reference_no', $locked->invoice_no)
                    ->where('type', AccountTransactionType::Income)
                    ->where('status', AccountEntryStatus::Completed)
                    ->lockForUpdate()
                    ->first();

                if ($linkedTx !== null) {
                    $account = Account::query()->whereKey($linkedTx->account_id)->lockForUpdate()->first();
                    if ($account !== null) {
                        $reversal = min((float) $account->current_balance, $paidAmount);
                        if ($reversal > 0) {
                            app(AccountBalanceService::class)->adjust($account, -$reversal);
                        }
                    }

                    $suffix = filled($reason) ? " [Voided: {$reason}]" : ' [Voided]';
                    $linkedTx->update([
                        'status' => AccountEntryStatus::Cancelled,
                        'note' => trim((string) $linkedTx->note).$suffix,
                    ]);
                } else {
                    $branchTill = Account::query()
                        ->where('location_id', $locked->location_id)
                        ->where('type', AccountType::Cash)
                        ->lockForUpdate()
                        ->first();

                    if ($branchTill !== null) {
                        $reversal = min((float) $branchTill->current_balance, $paidAmount);
                        if ($reversal > 0) {
                            app(AccountBalanceService::class)->adjust($branchTill, -$reversal);
                        }
                    }
                }
            }

            self::syncLinkedOrder($locked);
            $invoice->refresh();
        });
    }

    /**
     * Resolve the account that receives payment for a posted sale: electronic
     * methods route into an active Bank account (branch-scoped first, then
     * shared head-office) when available, falling back to the branch cash till.
     */
    private static function resolveReceivingAccount(int $locationId, string $paymentMethod, ?string $locationName = null): Account
    {
        if (in_array($paymentMethod, self::BANK_PAYMENT_METHODS, true)) {
            $branchBank = Account::query()
                ->where('location_id', $locationId)
                ->where('type', AccountType::Bank)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($branchBank !== null) {
                return $branchBank;
            }

            $sharedBank = Account::query()
                ->whereNull('location_id')
                ->where('type', AccountType::Bank)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($sharedBank !== null) {
                return $sharedBank;
            }
        }

        return self::resolveBranchCashTill($locationId, $locationName);
    }

    /**
     * Record a completed Finance Income transaction for a posted paid sale.
     */
    private static function recordIncomeTransaction(
        SalesInvoice $invoice,
        Account $account,
        float $amount,
        string $method,
    ): void {
        $alreadyRecorded = AccountTransaction::query()
            ->where('reference_no', $invoice->invoice_no)
            ->where('type', AccountTransactionType::Income)
            ->where('status', AccountEntryStatus::Completed)
            ->exists();

        if ($alreadyRecorded) {
            return;
        }

        $actorId = $invoice->created_by ?? Auth::id();
        $customerName = $invoice->customer?->name;

        $noteParts = [];
        if ($invoice->salesOrder !== null) {
            $noteParts[] = "Sales Order {$invoice->salesOrder->order_no}";
        }
        $noteParts[] = "Invoice {$invoice->invoice_no}";
        if (filled($customerName)) {
            $noteParts[] = "Customer: {$customerName}";
        }

        AccountTransaction::create([
            'account_id' => $account->id,
            'location_id' => $invoice->location_id,
            'type' => AccountTransactionType::Income,
            'category' => $invoice->sales_order_id !== null ? 'Sales Order' : 'Sales',
            'amount' => $amount,
            'transaction_date' => $invoice->invoice_date?->toDateString() ?? now()->toDateString(),
            'method' => $method,
            'reference_no' => $invoice->invoice_no,
            'note' => implode(' — ', $noteParts),
            'status' => AccountEntryStatus::Completed,
            'created_by' => $actorId,
            'approved_by' => $actorId,
            'approved_at' => now(),
        ]);
    }

    /**
     * Find or create the branch's cash till account under a row lock.
     */
    private static function resolveBranchCashTill(int $locationId, ?string $locationName = null): Account
    {
        $branchTill = Account::query()
            ->where('location_id', $locationId)
            ->where('type', AccountType::Cash)
            ->lockForUpdate()
            ->first();

        if ($branchTill !== null) {
            return $branchTill;
        }

        return Account::create([
            'location_id' => $locationId,
            'type' => AccountType::Cash,
            'name' => 'Cash Till - '.($locationName ?? 'Branch '.$locationId),
            'opening_balance' => 0,
            'current_balance' => 0,
            'status' => 'active',
        ]);
    }

    /**
     * Move the parent sales order along with the invoice lifecycle: it reads
     * "Invoiced" while an open invoice exists for it and falls back to
     * "Confirmed" after a void or delete. Call after the invoice row changes.
     */
    public static function syncLinkedOrder(SalesInvoice $invoice): void
    {
        if ($invoice->sales_order_id === null) {
            return;
        }

        $order = SalesOrder::query()->find($invoice->sales_order_id);

        if ($order === null || $order->status === SalesOrderStatus::Cancelled) {
            return;
        }

        $hasOpenInvoice = SalesInvoice::query()
            ->where('sales_order_id', $order->id)
            ->whereIn('status', [SalesInvoiceStatus::Draft, SalesInvoiceStatus::Posted])
            ->exists();

        $target = $hasOpenInvoice ? SalesOrderStatus::Invoiced : SalesOrderStatus::Confirmed;

        if ($order->status !== $target && ($hasOpenInvoice || $order->status === SalesOrderStatus::Invoiced)) {
            $order->update(['status' => $target]);
        }
    }

    /**
     * Sum of unpaid due_amount on all prior Posted invoices for the same
     * customer/retailer (strictly before this invoice chronologically, using id
     * as tie-breaker when multiple invoices are created on the same day).
     *
     * Keeps each invoice's own database grand_total/due_amount independent so
     * ledgers, reports, and collection allocations never double-count.
     */
    public static function previousDueBeforeInvoice(SalesInvoice $invoice): float
    {
        if ($invoice->customer_id === null || $invoice->status === SalesInvoiceStatus::Voided) {
            return 0.0;
        }

        $query = SalesInvoice::query()
            ->where('customer_id', $invoice->customer_id)
            ->where('status', SalesInvoiceStatus::Posted)
            ->where('due_amount', '>', 0);

        if ($invoice->exists) {
            $query->where('id', '!=', $invoice->id);

            if ($invoice->invoice_date !== null) {
                $invoiceDate = $invoice->invoice_date->format('Y-m-d H:i:s');
                $query->where(function ($q) use ($invoiceDate, $invoice): void {
                    $q->where('invoice_date', '<', $invoiceDate)
                        ->orWhere(function ($sameDay) use ($invoiceDate, $invoice): void {
                            $sameDay->where('invoice_date', '=', $invoiceDate)
                                ->where('id', '<', $invoice->id);
                        });
                });
            } else {
                $query->where('id', '<', $invoice->id);
            }
        }

        return round((float) $query->sum('due_amount'), 2);
    }

    /**
     * Current outstanding due across all Posted invoices, keyed by customer_id.
     *
     * @return array<int, float>
     */
    public static function currentOutstandingDueByCustomer(?int $excludeInvoiceId = null): array
    {
        return SalesInvoice::query()
            ->whereNotNull('customer_id')
            ->where('status', SalesInvoiceStatus::Posted)
            ->where('due_amount', '>', 0)
            ->when($excludeInvoiceId !== null, fn ($q) => $q->where('id', '!=', $excludeInvoiceId))
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COALESCE(SUM(due_amount), 0) AS total_due')
            ->pluck('total_due', 'customer_id')
            ->map(fn ($amount): float => round((float) $amount, 2))
            ->all();
    }
}
