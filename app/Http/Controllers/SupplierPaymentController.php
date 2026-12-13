<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\Money;
use App\Http\Requests\SupplierPayment\StoreSupplierPaymentRequest;
use App\Models\Account;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\CsvExportService;
use App\Services\MoneyMath;
use App\Services\SupplierPaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance-facing supplier payments. Every payment clears supplier invoices by
 * reference: the form selects the supplier, then ticks any number of its open
 * invoices and enters the exact amount to clear on each one.
 */
class SupplierPaymentController extends Controller
{
    /**
     * List supplier payments with supplier / account / date filters. Strict
     * branch isolation: only payments clearing the user's own branch's invoices
     * (the Super Admin sees every branch).
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $payments = $this->scopedPayments($user)
            ->with(['supplier', 'account', 'creator', 'allocations.supplierInvoice'])
            ->when($request->filled('supplier_id'), fn (Builder $q) => $q->where('supplier_id', (int) $request->input('supplier_id')))
            ->when($request->filled('account_id'), fn (Builder $q) => $q->where('account_id', (int) $request->input('account_id')))
            ->when($request->filled('date_from'), fn (Builder $q) => $q->where('payment_date', '>=', Carbon::parse($request->string('date_from')->toString())->toDateString()))
            ->when($request->filled('date_to'), fn (Builder $q) => $q->where('payment_date', '<', Carbon::parse($request->string('date_to')->toString())->addDay()->toDateString()))
            ->when($request->filled('search'), function (Builder $q) use ($request): void {
                $term = $request->string('search')->toString();
                $q->where(function (Builder $inner) use ($term): void {
                    $inner->where('note', 'like', "%{$term}%")
                        ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('allocations.supplierInvoice', fn (Builder $i) => $i->where('invoice_no', 'like', "%{$term}%"));
                });
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        $monthTotals = $this->scopedPayments($user)
            ->selectRaw('COUNT(*) as payment_count, COALESCE(SUM(amount), 0) as amount_total')
            ->where('payment_date', '>=', now()->startOfMonth()->toDateString())
            ->where('payment_date', '<', now()->startOfMonth()->addMonth()->toDateString())
            ->first();

        return view('supplier-payments.index', [
            'payments' => $payments,
            'perPage' => $perPage,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'supplier_id', 'name']),
            'accounts' => BranchScope::scopeQuery(Account::query(), $user)->orderBy('name')->get(['id', 'name', 'type']),
            'monthCount' => (int) ($monthTotals->payment_count ?? 0),
            'monthTotal' => (float) ($monthTotals->amount_total ?? 0),
            'totalOutstanding' => $this->totalOutstanding($user),
        ]);
    }

    /**
     * Export filtered (or all) supplier payments as a professional CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();

        $payments = $this->scopedPayments($user)
            ->with(['supplier', 'account', 'creator', 'allocations.supplierInvoice'])
            ->when($request->filled('supplier_id'), fn (Builder $q) => $q->where('supplier_id', (int) $request->input('supplier_id')))
            ->when($request->filled('account_id'), fn (Builder $q) => $q->where('account_id', (int) $request->input('account_id')))
            ->when($request->filled('date_from'), fn (Builder $q) => $q->where('payment_date', '>=', Carbon::parse($request->string('date_from')->toString())->toDateString()))
            ->when($request->filled('date_to'), fn (Builder $q) => $q->where('payment_date', '<', Carbon::parse($request->string('date_to')->toString())->addDay()->toDateString()))
            ->when($request->filled('search'), function (Builder $q) use ($request): void {
                $term = $request->string('search')->toString();
                $q->where(function (Builder $inner) use ($term): void {
                    $inner->where('note', 'like', "%{$term}%")
                        ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('allocations.supplierInvoice', fn (Builder $i) => $i->where('invoice_no', 'like', "%{$term}%"));
                });
            })
            ->latest('id')
            ->get();

        $activeFilters = [];
        if ($request->filled('search')) {
            $activeFilters[] = 'Search: '.$request->string('search')->toString();
        }
        if ($request->filled('supplier_id')) {
            $supName = Supplier::query()->whereKey((int) $request->input('supplier_id'))->value('name');
            if ($supName !== null) {
                $activeFilters[] = 'Supplier: '.$supName;
            }
        }
        if ($request->filled('account_id')) {
            $accName = Account::query()->whereKey((int) $request->input('account_id'))->value('name');
            if ($accName !== null) {
                $activeFilters[] = 'Account: '.$accName;
            }
        }
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $activeFilters[] = 'Period: '.($request->filled('date_from') ? $request->string('date_from')->toString() : 'Start').' to '.($request->filled('date_to') ? $request->string('date_to')->toString() : 'Today');
        }

        $scopeLabel = BranchScope::isRestricted($user)
            ? (Location::query()->whereKey(BranchScope::locationId($user))->value('name') ?? 'Assigned Branch')
            : 'All Branches';

        $filename = 'supplier_payments_'.($activeFilters !== [] ? 'filtered_' : 'all_').now()->format('Y-m-d_His').'.csv';

        return CsvExportService::stream(
            $filename,
            'SUPPLIER PAYMENTS REGISTER REPORT',
            [
                ['Generated At', now()->format('d M Y, h:i A'), 'Generated By', (string) ($user?->name ?? 'System')],
                ['Branch Scope', $scopeLabel, 'Active Filters', $activeFilters !== [] ? implode(' | ', $activeFilters) : 'None (All Payments)'],
                ['Total Payments', (string) $payments->count(), 'Total Outstanding Due (BDT)', number_format($this->totalOutstanding($user), 2, '.', '')],
            ],
            function ($out) use ($payments): void {
                fputcsv($out, [
                    '#',
                    'Payment Ref',
                    'Payment Date',
                    'Supplier',
                    'Paying Account',
                    'Method',
                    'Cleared Invoices',
                    'Amount Paid (BDT)',
                    'Status',
                    'Recorded By',
                    'Note',
                ]);

                $totalPaid = '0.00';

                foreach ($payments as $idx => $payment) {
                    $amt = MoneyMath::clean((string) $payment->amount);
                    $totalPaid = MoneyMath::add($totalPaid, $amt);

                    $invoiceNos = $payment->allocations
                        ->map(fn ($alloc): ?string => $alloc->supplierInvoice?->invoice_no)
                        ->filter()
                        ->unique()
                        ->values()
                        ->implode(', ');

                    fputcsv($out, [
                        (string) ($idx + 1),
                        'SPAY-'.$payment->id,
                        $payment->payment_date?->format('Y-m-d') ?? '',
                        CsvExportService::safe($payment->supplier?->name ?? ''),
                        CsvExportService::safe($payment->account?->name ?? ''),
                        CsvExportService::safe($payment->method ?? ''),
                        CsvExportService::safe($invoiceNos ?: '—'),
                        $amt,
                        ucfirst((string) ($payment->status?->value ?? $payment->status ?? 'approved')),
                        CsvExportService::safe($payment->creator?->name ?? ''),
                        CsvExportService::safe($payment->note ?? ''),
                    ]);
                }

                fputcsv($out, []);
                fputcsv($out, [
                    '',
                    'GRAND TOTAL',
                    $payments->count().' Payments',
                    '',
                    '',
                    '',
                    '',
                    $totalPaid,
                    '',
                    '',
                    '',
                ]);
            }
        );
    }

    /**
     * Show the payment form: pick a supplier, then tick its open invoices and
     * enter the amount to clear on each one. "Pay invoice" links from the
     * Supplier Due section pre-select that invoice.
     */
    public function create(Request $request): View
    {
        $user = $request->user();

        $selectedSupplierId = (int) ($request->input('supplier_id') ?: $request->input('supplier') ?: 0);

        $invoice = $request->filled('invoice') ? SupplierInvoice::query()->find((int) $request->input('invoice')) : null;

        if ($invoice !== null && $selectedSupplierId === 0) {
            $selectedSupplierId = (int) $invoice->supplier_id;
        }

        return view('supplier-payments.create', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'supplier_id', 'name', 'purchase_due']),
            'selectedSupplierId' => $selectedSupplierId,
            'invoices' => $selectedSupplierId > 0 ? $this->openInvoices($selectedSupplierId, $user) : collect(),
            'accounts' => BranchScope::scopeQueryWithShared(Account::query(), $user)->active()->orderBy('name')->get(['id', 'name', 'type', 'current_balance']),
            'methods' => PaymentMethod::options(),
            'prefillInvoiceId' => $invoice?->id,
        ]);
    }

    /**
     * Record one payment clearing the selected invoices, paid from a chosen
     * cash/bank account, and apply it immediately.
     */
    public function store(StoreSupplierPaymentRequest $request, SupplierPaymentService $payments): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $account = Account::query()->find((int) $validated['account_id']);

        if ($account === null || ($account->location_id !== null && ! BranchScope::canAccess($user, $account->location_id))) {
            return back()->withInput()->with('error', 'You can only pay from accounts of your own branch.');
        }

        $allocations = collect($validated['allocations'])
            ->map(fn ($amount) => round((float) $amount, 2))
            ->filter(fn (float $amount): bool => $amount > 0);

        $invoices = SupplierInvoice::query()
            ->whereIn('id', $allocations->keys()->map(fn ($id) => (int) $id))
            ->get()
            ->keyBy('id');

        foreach ($allocations as $invoiceId => $amount) {
            $invoice = $invoices->get((int) $invoiceId);

            if ($invoice === null || (int) $invoice->supplier_id !== (int) $validated['supplier_id']) {
                return back()->withInput()->with('error', 'Every selected invoice must belong to the chosen supplier.');
            }

            if (! BranchScope::canAccess($user, $invoice->location_id)) {
                return back()->withInput()->with('error', 'You can only pay invoices of your own branch.');
            }

            if ($amount > round((float) $invoice->due_amount, 2)) {
                return back()->withInput()->with('error', "The amount for invoice {$invoice->invoice_no} exceeds its remaining due of ".Money::format($invoice->due_amount).'.');
            }
        }

        if ($allocations->isEmpty()) {
            return back()->withInput()->with('error', 'Enter an amount for at least one invoice.');
        }

        try {
            $payment = $payments->record([
                'supplier_id' => (int) $validated['supplier_id'],
                'payment_date' => $validated['payment_date'],
                'account_id' => (int) $validated['account_id'],
                'method' => $validated['method'] ?? null,
                'note' => $validated['note'] ?? null,
            ], $allocations->all(), $user);
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        AuditService::log('paid', $payment, [], $payment->toArray(), sprintf(
            'Recorded a supplier payment of %s clearing %d invoice(s) from a cash/bank account.',
            Money::format((float) $payment->amount),
            $allocations->count()
        ));

        return redirect()->route('supplier-payments.show', $payment)
            ->with('success', 'Supplier payment of '.Money::format((float) $payment->amount).' recorded across '.$allocations->count().' invoice(s).');
    }

    /**
     * Show one supplier payment with the invoices it cleared.
     */
    public function show(Request $request, PurchasePayment $purchasePayment): View
    {
        abort_unless($this->canView($request->user(), $purchasePayment), 403);

        $purchasePayment->load(['supplier', 'allocations.supplierInvoice', 'account', 'creator', 'purchaseOrder']);

        return view('supplier-payments.show', [
            'payment' => $purchasePayment,
        ]);
    }

    /**
     * Delete a payment and reverse it: every invoice it cleared, the supplier
     * due and the paying account are restored.
     */
    public function destroy(Request $request, PurchasePayment $purchasePayment, SupplierPaymentService $payments): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null && ($user->can('supplier-payments.manage') || $user->can('finance.manage')), 403);
        abort_unless($this->canView($user, $purchasePayment), 403);

        $original = $purchasePayment->toArray();

        try {
            $payments->reverse($purchasePayment);
            $purchasePayment->delete();
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        AuditService::log('deleted', null, $original, [], sprintf(
            'Deleted supplier payment of %s and restored the invoice dues.',
            Money::format((float) $original['amount'])
        ));

        return redirect()->route('supplier-payments.index')
            ->with('success', 'Supplier payment deleted and invoice dues restored.');
    }

    /**
     * Whether the user may see a payment: its branch must be theirs.
     */
    private function canView(?User $user, PurchasePayment $payment): bool
    {
        return $user !== null && BranchScope::canAccess($user, $payment->locationId());
    }

    /**
     * Payments visible to the user (branch-scoped).
     */
    private function scopedPayments(User $user): Builder
    {
        return BranchScope::isUnrestricted($user)
            ? PurchasePayment::query()
            : PurchasePayment::query()->forLocation((int) BranchScope::locationId($user));
    }

    /**
     * Open invoices of a supplier within the user's branch scope.
     *
     * @return Collection<int, SupplierInvoice>
     */
    private function openInvoices(int $supplierId, User $user): Collection
    {
        return BranchScope::scopeQuery(SupplierInvoice::query(), $user)
            ->with('location')
            ->where('supplier_id', $supplierId)
            ->open()
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Supplier dues still outstanding within the user's scope: the Super Admin
     * sees the suppliers' global purchase due, branch users their branch's
     * unpaid invoices.
     */
    private function totalOutstanding(User $user): float
    {
        if (BranchScope::isUnrestricted($user)) {
            return (float) Supplier::query()->sum('purchase_due');
        }

        return (float) BranchScope::scopeQuery(SupplierInvoice::query(), $user)->sum('due_amount');
    }
}
