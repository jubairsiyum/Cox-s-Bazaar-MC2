<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccountEntryStatus;
use App\Enums\AccountTransactionType;
use App\Enums\AccountType;
use App\Http\Requests\Account\StoreAccountRequest;
use App\Http\Requests\Account\UpdateAccountRequest;
use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\Location;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\MoneyMath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cash & bank account management. The same screen serves both the
 * "Cash Accounts" and "Bank Accounts" sections — the route's `type` default
 * scopes every action to one account type.
 */
class AccountController extends Controller
{
    /**
     * List the accounts of one type with balance KPIs.
     *
     * Strict branch isolation: branch users see their own branch's accounts
     * only. NULL-location accounts are shared/head-office accounts and stay
     * visible to the Super Admin alone.
     */
    public function index(Request $request, string $type): View
    {
        $accountType = $this->accountType($type);

        $this->authorize('viewAny', Account::class);

        $user = $request->user();

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $accounts = BranchScope::scopeQuery(Account::query(), $user)
            ->type($accountType)
            ->search($request->string('search')->toString())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->with('location')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        $balanceTotals = BranchScope::scopeQuery(Account::query(), $user)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'cash' THEN current_balance ELSE 0 END), 0) as cash_total,
                COALESCE(SUM(CASE WHEN type = 'bank' THEN current_balance ELSE 0 END), 0) as bank_total,
                COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) as active_count,
                COUNT(*) as total_count
            ")
            ->first();

        $monthMovement = BranchScope::scopeQuery(AccountTransaction::query(), $user)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as income_total,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as expense_total
            ")
            ->where('status', 'completed')
            ->whereHas('account', fn ($q) => $q->type($accountType))
            ->whereBetween('transaction_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->first();

        return view('accounts.index', [
            'type' => $accountType,
            'accounts' => $accounts,
            'perPage' => $perPage,
            'cashTotal' => (float) ($balanceTotals->cash_total ?? 0),
            'bankTotal' => (float) ($balanceTotals->bank_total ?? 0),
            'activeCount' => (int) ($balanceTotals->active_count ?? 0),
            'totalCount' => (int) ($balanceTotals->total_count ?? 0),
            'monthIncome' => (float) ($monthMovement->income_total ?? 0),
            'monthExpense' => (float) ($monthMovement->expense_total ?? 0),
        ]);
    }

    /**
     * Export ALL Cash & Bank Accounts together — balances, income/expense
     * transactions, and transfers — as a professionally formatted CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Account::class);

        $user = $request->user();

        $accounts = BranchScope::scopeQuery(Account::query(), $user)
            ->search($request->string('search')->toString())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->with('location')
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        $accountIds = $accounts->pluck('id')->all();

        $transactions = $accountIds === []
            ? collect()
            : AccountTransaction::query()
                ->whereIn('account_id', $accountIds)
                ->with(['account', 'location', 'creator', 'approver'])
                ->orderByDesc('transaction_date')
                ->orderByDesc('id')
                ->get();

        $transfers = $accountIds === []
            ? collect()
            : AccountTransfer::query()
                ->where(fn ($q) => $q->whereIn('from_account_id', $accountIds)->orWhereIn('to_account_id', $accountIds))
                ->with(['fromAccount', 'toAccount', 'creator', 'approver'])
                ->orderByDesc('transfer_date')
                ->orderByDesc('id')
                ->get();

        // Precompute per-account completed movement totals (zero N+1)
        $completedTxByAccount = $transactions
            ->where('status', AccountEntryStatus::Completed)
            ->groupBy('account_id');

        $completedTrOutByAccount = $transfers
            ->where('status', AccountEntryStatus::Completed)
            ->groupBy('from_account_id');

        $completedTrInByAccount = $transfers
            ->where('status', AccountEntryStatus::Completed)
            ->groupBy('to_account_id');

        $cashTotal = '0.00';
        $bankTotal = '0.00';
        foreach ($accounts as $acc) {
            if ($acc->isCash()) {
                $cashTotal = MoneyMath::add($cashTotal, (string) $acc->current_balance);
            } else {
                $bankTotal = MoneyMath::add($bankTotal, (string) $acc->current_balance);
            }
        }
        $combinedTotal = MoneyMath::add($cashTotal, $bankTotal);

        $activeFilters = [];
        if ($request->filled('search')) {
            $activeFilters[] = 'Search: '.$request->string('search')->toString();
        }
        if ($request->filled('status')) {
            $activeFilters[] = 'Status: '.ucfirst($request->string('status')->toString());
        }
        $filterSummary = $activeFilters !== [] ? implode(' | ', $activeFilters) : 'None (All Cash & Bank Accounts)';
        $scopeLabel = BranchScope::isRestricted($user)
            ? (Location::query()->whereKey(BranchScope::locationId($user))->value('name') ?? 'Assigned Branch')
            : 'All Branches & Shared HQ';

        $companyName = (string) config('app.name', "Cox's Bazaar Mobile Center");
        $generatedBy = (string) ($user?->name ?? 'System');
        $generatedAt = now()->format('d M Y, h:i A');
        $filename = 'cash_and_bank_accounts_all_'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use (
            $accounts,
            $transactions,
            $transfers,
            $completedTxByAccount,
            $completedTrOutByAccount,
            $completedTrInByAccount,
            $cashTotal,
            $bankTotal,
            $combinedTotal,
            $scopeLabel,
            $filterSummary,
            $companyName,
            $generatedBy,
            $generatedAt
        ): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            $safe = static function (mixed $value): string {
                $str = (string) ($value ?? '');
                if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1 && ! is_numeric($str)) {
                    return "'".$str;
                }

                return $str;
            };

            // Executive Report Header
            fputcsv($out, [$safe(strtoupper($companyName))]);
            fputcsv($out, ['CASH & BANK ACCOUNTS CONSOLIDATED REPORT']);
            fputcsv($out, ['Generated At', $generatedAt, 'Generated By', $safe($generatedBy)]);
            fputcsv($out, ['Branch Scope', $safe($scopeLabel), 'Active Filters', $safe($filterSummary)]);
            fputcsv($out, [
                'Total Cash Balance (BDT)', $cashTotal,
                'Total Bank Balance (BDT)', $bankTotal,
                'Combined Balance (BDT)', $combinedTotal,
            ]);
            fputcsv($out, [
                'Total Accounts', (string) $accounts->count(),
                'Total Transactions', (string) $transactions->count(),
                'Total Transfers', (string) $transfers->count(),
            ]);
            fputcsv($out, []);

            // Section 1: Cash & Bank Accounts Summary
            fputcsv($out, ['SECTION 1: CASH & BANK ACCOUNTS SUMMARY']);
            fputcsv($out, [
                '#',
                'Account Name',
                'Account Type',
                'Branch / Scope',
                'Bank Name',
                'Bank Branch',
                'Account Number',
                'Status',
                'Opening Balance (BDT)',
                'Completed Income (BDT)',
                'Completed Expense (BDT)',
                'Transfers In (BDT)',
                'Transfers Out (BDT)',
                'Current Balance (BDT)',
                'Note',
            ]);

            $grandOpening = '0.00';
            $grandIncome = '0.00';
            $grandExpense = '0.00';
            $grandTrIn = '0.00';
            $grandTrOut = '0.00';
            $grandCurrent = '0.00';

            foreach ($accounts as $idx => $account) {
                $accTx = $completedTxByAccount->get($account->id, collect());
                $accIncome = '0.00';
                $accExpense = '0.00';
                foreach ($accTx as $tx) {
                    if ($tx->type === AccountTransactionType::Income) {
                        $accIncome = MoneyMath::add($accIncome, (string) $tx->amount);
                    } else {
                        $accExpense = MoneyMath::add($accExpense, (string) $tx->amount);
                    }
                }

                $accTrIn = '0.00';
                foreach ($completedTrInByAccount->get($account->id, collect()) as $tr) {
                    $accTrIn = MoneyMath::add($accTrIn, (string) $tr->amount);
                }

                $accTrOut = '0.00';
                foreach ($completedTrOutByAccount->get($account->id, collect()) as $tr) {
                    $accTrOut = MoneyMath::add($accTrOut, (string) $tr->amount);
                }

                $opening = MoneyMath::clean((string) $account->opening_balance);
                $current = MoneyMath::clean((string) $account->current_balance);

                $grandOpening = MoneyMath::add($grandOpening, $opening);
                $grandIncome = MoneyMath::add($grandIncome, $accIncome);
                $grandExpense = MoneyMath::add($grandExpense, $accExpense);
                $grandTrIn = MoneyMath::add($grandTrIn, $accTrIn);
                $grandTrOut = MoneyMath::add($grandTrOut, $accTrOut);
                $grandCurrent = MoneyMath::add($grandCurrent, $current);

                fputcsv($out, [
                    (string) ($idx + 1),
                    $safe($account->name),
                    $account->isCash() ? 'Cash' : 'Bank',
                    $safe($account->location?->name ?? 'Shared / Head Office'),
                    $safe($account->bank_name ?? ''),
                    $safe($account->bank_branch ?? ''),
                    $safe($account->account_number ?? ''),
                    ucfirst((string) $account->status),
                    $opening,
                    $accIncome,
                    $accExpense,
                    $accTrIn,
                    $accTrOut,
                    $current,
                    $safe($account->note ?? ''),
                ]);
            }

            fputcsv($out, [
                '',
                'GRAND TOTAL (ALL ACCOUNTS)',
                'Cash: '.$cashTotal.' | Bank: '.$bankTotal,
                '',
                '',
                '',
                '',
                $accounts->count().' Accounts',
                $grandOpening,
                $grandIncome,
                $grandExpense,
                $grandTrIn,
                $grandTrOut,
                $grandCurrent,
                '',
            ]);

            // Section 2: Account Transactions (Income & Expense)
            fputcsv($out, []);
            fputcsv($out, ['SECTION 2: ACCOUNT TRANSACTIONS (INCOME & EXPENSE)']);
            fputcsv($out, [
                'Date',
                'Reference No',
                'Account Name',
                'Account Type',
                'Branch',
                'Entry Type',
                'Category',
                'Method',
                'Amount (BDT)',
                'Status',
                'Recorded By',
                'Approved By',
                'Note',
            ]);

            $completedIncomeTotal = '0.00';
            $completedExpenseTotal = '0.00';

            if ($transactions->isEmpty()) {
                fputcsv($out, ['—', 'No transactions recorded', '', '', '', '', '', '', '0.00', '', '', '', '']);
            } else {
                foreach ($transactions as $tx) {
                    $amt = MoneyMath::clean((string) $tx->amount);
                    if ($tx->status === AccountEntryStatus::Completed) {
                        if ($tx->type === AccountTransactionType::Income) {
                            $completedIncomeTotal = MoneyMath::add($completedIncomeTotal, $amt);
                        } else {
                            $completedExpenseTotal = MoneyMath::add($completedExpenseTotal, $amt);
                        }
                    }

                    fputcsv($out, [
                        $tx->transaction_date?->format('Y-m-d') ?? '',
                        $safe($tx->reference_no ?? ''),
                        $safe($tx->account?->name ?? ''),
                        $tx->account?->isCash() ? 'Cash' : 'Bank',
                        $safe($tx->location?->name ?? $tx->account?->location?->name ?? 'Shared / Head Office'),
                        $tx->type->label(),
                        $safe($tx->category ?? ''),
                        $safe($tx->method ?? ''),
                        $amt,
                        $tx->status->label(),
                        $safe($tx->creator?->name ?? ''),
                        $safe($tx->approver?->name ?? ''),
                        $safe($tx->note ?? ''),
                    ]);
                }

                fputcsv($out, [
                    '',
                    'TRANSACTIONS SUMMARY (COMPLETED)',
                    '',
                    '',
                    '',
                    'Income: '.$completedIncomeTotal,
                    'Expense: '.$completedExpenseTotal,
                    'Net',
                    MoneyMath::sub($completedIncomeTotal, $completedExpenseTotal),
                    $transactions->count().' Entries',
                    '',
                    '',
                    '',
                ]);
            }

            // Section 3: Account Transfers
            fputcsv($out, []);
            fputcsv($out, ['SECTION 3: ACCOUNT TRANSFERS']);
            fputcsv($out, [
                'Date',
                'Reference No',
                'From Account',
                'To Account',
                'Amount (BDT)',
                'Status',
                'Recorded By',
                'Approved By',
                'Note',
            ]);

            $completedTransfersTotal = '0.00';

            if ($transfers->isEmpty()) {
                fputcsv($out, ['—', 'No transfers recorded', '', '', '0.00', '', '', '', '']);
            } else {
                foreach ($transfers as $tr) {
                    $amt = MoneyMath::clean((string) $tr->amount);
                    if ($tr->status === AccountEntryStatus::Completed) {
                        $completedTransfersTotal = MoneyMath::add($completedTransfersTotal, $amt);
                    }

                    fputcsv($out, [
                        $tr->transfer_date?->format('Y-m-d') ?? '',
                        $safe($tr->reference_no ?? ''),
                        $safe($tr->fromAccount?->name ?? ''),
                        $safe($tr->toAccount?->name ?? ''),
                        $amt,
                        $tr->status->label(),
                        $safe($tr->creator?->name ?? ''),
                        $safe($tr->approver?->name ?? ''),
                        $safe($tr->note ?? ''),
                    ]);
                }

                fputcsv($out, [
                    '',
                    'TRANSFERS SUMMARY (COMPLETED)',
                    '',
                    '',
                    $completedTransfersTotal,
                    $transfers->count().' Transfers',
                    '',
                    '',
                    '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Show the form for creating a cash or bank account.
     */
    public function create(string $type): View
    {
        $accountType = $this->accountType($type);

        $this->authorize('create', [Account::class, $accountType]);

        return view('accounts.create', [
            'type' => $accountType,
            'locations' => $this->scopedLocations(),
        ]);
    }

    /**
     * Store a newly created cash or bank account.
     */
    public function store(StoreAccountRequest $request, string $type): RedirectResponse
    {
        $accountType = $this->accountType($type);

        $validated = $request->validated();
        $validated['type'] = $accountType->value;
        $validated['opening_balance'] = round((float) ($validated['opening_balance'] ?? 0), 2);
        $validated['current_balance'] = $validated['opening_balance'];
        $validated['created_by'] = $request->user()?->id;

        // Strict branch isolation: branch users can only open accounts for
        // their own branch (Super Admin may choose any branch, or none —
        // a shared/head-office account).
        if (BranchScope::isRestricted($request->user())) {
            $validated['location_id'] = BranchScope::locationId($request->user());
        }

        $account = Account::create($validated);

        AuditService::created($account, sprintf("%s account '%s' created.", $accountType->label(), $account->name));

        return redirect()->route($this->indexRoute($type))
            ->with('success', sprintf("%s account '%s' created successfully.", $accountType->label(), $account->name));
    }

    /**
     * Show the form for editing the specified account.
     */
    public function edit(Account $account, string $type): View
    {
        $this->scopedAccount($account, $type);
        $this->authorize('update', $account);

        return view('accounts.edit', [
            'type' => $account->type,
            'account' => $account,
            'locations' => $this->scopedLocations(),
        ]);
    }

    /**
     * Update the specified account. Opening balance changes shift the current
     * balance by the same delta so the two never drift apart.
     */
    public function update(UpdateAccountRequest $request, Account $account, string $type): RedirectResponse
    {
        $this->scopedAccount($account, $type);

        $original = $account->getOriginal();
        $validated = $request->validated();
        $validated['type'] = $account->type->value;

        // Strict branch isolation: branch users stay locked to their own branch.
        if (BranchScope::isRestricted($request->user())) {
            $validated['location_id'] = BranchScope::locationId($request->user());
        }

        $openingDelta = round((float) ($validated['opening_balance'] ?? 0) - (float) $account->opening_balance, 2);

        DB::transaction(function () use ($account, $validated, $openingDelta): void {
            $account->fill($validated);

            if ($openingDelta !== 0.0) {
                $account->current_balance = round((float) $account->current_balance + $openingDelta, 2);
            }

            $account->save();
        });

        AuditService::updated($account, $original, sprintf("Account '%s' updated.", $account->name));

        return redirect()->route($this->indexRoute($type))
            ->with('success', sprintf("Account '%s' updated successfully.", $account->name));
    }

    /**
     * Delete an account. Accounts with recorded financial entries are kept and
     * can only be marked inactive — money history must not be lost.
     */
    public function destroy(Account $account, string $type): RedirectResponse
    {
        $this->scopedAccount($account, $type);
        $this->authorize('delete', $account);

        $hasEntries = $account->transactions()->exists()
            || $account->outgoingTransfers()->exists()
            || $account->incomingTransfers()->exists()
            || $account->supplierPayments()->exists();

        if ($hasEntries) {
            return back()->with('error', "Account '{$account->name}' has recorded financial entries and cannot be deleted. Set it to inactive instead.");
        }

        $account->delete();

        AuditService::deleted($account, sprintf("Account '%s' deleted.", $account->name));

        return redirect()->route($this->indexRoute($type))
            ->with('success', sprintf("Account '%s' deleted successfully.", $account->name));
    }

    /**
     * Validate the route type segment and return its enum value.
     */
    private function accountType(string $type): AccountType
    {
        return AccountType::from($type);
    }

    /**
     * Guard against reaching a bank account through the cash screens and vice
     * versa — and against reaching another branch's account at all.
     */
    private function scopedAccount(Account $account, string $type): void
    {
        abort_unless($account->type->value === $type, 404);

        $user = auth()->user();

        abort_unless($user === null || BranchScope::canAccess($user, $account->location_id), 403);
    }

    /**
     * Locations the acting user may open accounts for: their own branch only
     * for branch users, every location for the Super Admin.
     *
     * @return Collection<int, Location>
     */
    private function scopedLocations(): Collection
    {
        $user = auth()->user();

        $query = Location::query()->orderBy('name');

        return ($user !== null ? BranchScope::scopeQuery($query, $user, 'id') : $query)->get(['id', 'name']);
    }

    /**
     * Index route name of the section the request came from.
     */
    private function indexRoute(string $type): string
    {
        return "{$type}-accounts.index";
    }
}
