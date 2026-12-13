<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccountEntryStatus;
use App\Enums\AccountType;
use App\Enums\LocationType;
use App\Exceptions\InsufficientAccountBalanceException;
use App\Helpers\Money;
use App\Http\Requests\AccountTransfer\StoreAccountTransferRequest;
use App\Http\Requests\AccountTransfer\UpdateAccountTransferRequest;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Services\AccountBalanceService;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\CsvExportService;
use App\Services\DayClosingService;
use App\Services\MoneyMath;
use App\Services\RemittanceNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Money movements between the shop's own cash/bank accounts, with the same
 * pending → completed/cancelled approval workflow as account transactions.
 */
class AccountTransferController extends Controller
{
    /**
     * List account transfers with KPI summary cards.
     * Strict branch isolation: only the user's own branch's transfers (and KPIs).
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', AccountTransfer::class);

        $user = $request->user();

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $transfersQuery = AccountTransfer::query();
        if (BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            if ($branchId === null) {
                $transfersQuery->whereRaw('1 = 0');
            } else {
                $transfersQuery->where(function ($q) use ($branchId) {
                    $q->where('location_id', $branchId)
                        ->orWhereHas('toAccount', fn ($tq) => $tq->where('location_id', $branchId));
                });
            }
        }

        $transfers = $transfersQuery
            ->with(['fromAccount', 'toAccount', 'creator', 'approver'])
            ->search($request->string('search')->toString())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('account_id'), function ($q) use ($request) {
                $accountId = (int) $request->input('account_id');
                $q->where(fn ($qq) => $qq->where('from_account_id', $accountId)->orWhere('to_account_id', $accountId));
            })
            ->when($request->filled('date_from'), fn ($q) => $q->where('transfer_date', '>=', Carbon::parse($request->string('date_from')->toString())->toDateString()))
            ->when($request->filled('date_to'), fn ($q) => $q->where('transfer_date', '<', Carbon::parse($request->string('date_to')->toString())->addDay()->toDateString()))
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $monthTotalsQuery = AccountTransfer::query();
        if (BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            if ($branchId === null) {
                $monthTotalsQuery->whereRaw('1 = 0');
            } else {
                $monthTotalsQuery->where(function ($q) use ($branchId) {
                    $q->where('location_id', $branchId)
                        ->orWhereHas('toAccount', fn ($tq) => $tq->where('location_id', $branchId));
                });
            }
        }

        $monthTotals = $monthTotalsQuery
            ->selectRaw("
                COUNT(*) as transfer_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as completed_total,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) as pending_count
            ")
            ->whereBetween('transfer_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->first();

        return view('account-transfers.index', [
            'transfers' => $transfers,
            'perPage' => $perPage,
            'accounts' => BranchScope::scopeQueryWithShared(Account::query(), $user)->active()->orderBy('name')->get(['id', 'name', 'type']),
            'monthCount' => (int) ($monthTotals->transfer_count ?? 0),
            'monthCompleted' => (float) ($monthTotals->completed_total ?? 0),
            'pendingCount' => (int) ($monthTotals->pending_count ?? 0),
        ]);
    }

    /**
     * Export filtered (or all) account transfers as a professional CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', AccountTransfer::class);

        $user = $request->user();

        $transfersQuery = AccountTransfer::query();
        if (BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            if ($branchId === null) {
                $transfersQuery->whereRaw('1 = 0');
            } else {
                $transfersQuery->where(function ($q) use ($branchId): void {
                    $q->where('location_id', $branchId)
                        ->orWhereHas('toAccount', fn ($tq) => $tq->where('location_id', $branchId));
                });
            }
        }

        $transfers = $transfersQuery
            ->with(['fromAccount', 'toAccount', 'creator', 'approver'])
            ->search($request->string('search')->toString())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('account_id'), function ($q) use ($request): void {
                $accountId = (int) $request->input('account_id');
                $q->where(fn ($qq) => $qq->where('from_account_id', $accountId)->orWhere('to_account_id', $accountId));
            })
            ->when($request->filled('date_from'), fn ($q) => $q->where('transfer_date', '>=', Carbon::parse($request->string('date_from')->toString())->toDateString()))
            ->when($request->filled('date_to'), fn ($q) => $q->where('transfer_date', '<', Carbon::parse($request->string('date_to')->toString())->addDay()->toDateString()))
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->get();

        $activeFilters = [];
        if ($request->filled('search')) {
            $activeFilters[] = 'Search: '.$request->string('search')->toString();
        }
        if ($request->filled('status')) {
            $activeFilters[] = 'Status: '.ucfirst($request->string('status')->toString());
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
            : 'All Branches & Shared HQ';

        $filename = 'account_transfers_'.($activeFilters !== [] ? 'filtered_' : 'all_').now()->format('Y-m-d_His').'.csv';

        return CsvExportService::stream(
            $filename,
            'ACCOUNT TRANSFERS & REMITTANCES REPORT',
            [
                ['Generated At', now()->format('d M Y, h:i A'), 'Generated By', (string) ($user?->name ?? 'System')],
                ['Branch Scope', $scopeLabel, 'Active Filters', $activeFilters !== [] ? implode(' | ', $activeFilters) : 'None (All Transfers)'],
                ['Total Transfers', (string) $transfers->count()],
            ],
            function ($out) use ($transfers): void {
                fputcsv($out, [
                    '#',
                    'Transfer Date',
                    'Reference No',
                    'From Account',
                    'To Account',
                    'Method',
                    'Amount (BDT)',
                    'Status',
                    'Recorded By',
                    'Approved By',
                    'Approved At',
                    'Note',
                ]);

                $completedTotal = '0.00';
                $pendingTotal = '0.00';

                foreach ($transfers as $idx => $tr) {
                    $amt = MoneyMath::clean((string) $tr->amount);
                    if ($tr->status === AccountEntryStatus::Completed) {
                        $completedTotal = MoneyMath::add($completedTotal, $amt);
                    } elseif ($tr->status === AccountEntryStatus::Pending) {
                        $pendingTotal = MoneyMath::add($pendingTotal, $amt);
                    }

                    fputcsv($out, [
                        (string) ($idx + 1),
                        $tr->transfer_date?->format('Y-m-d') ?? '',
                        CsvExportService::safe($tr->reference_no ?? ''),
                        CsvExportService::safe($tr->fromAccount?->name ?? ''),
                        CsvExportService::safe($tr->toAccount?->name ?? ''),
                        CsvExportService::safe($tr->method ?? ''),
                        $amt,
                        $tr->status->label(),
                        CsvExportService::safe($tr->creator?->name ?? ''),
                        CsvExportService::safe($tr->approver?->name ?? ''),
                        $tr->approved_at?->format('Y-m-d H:i') ?? '',
                        CsvExportService::safe($tr->note ?? ''),
                    ]);
                }

                fputcsv($out, []);
                fputcsv($out, [
                    '',
                    'TOTALS',
                    $transfers->count().' Transfers',
                    'Completed: '.$completedTotal,
                    'Pending: '.$pendingTotal,
                    '',
                    MoneyMath::add($completedTotal, $pendingTotal),
                    '',
                    '',
                    '',
                    '',
                    '',
                ]);
            }
        );
    }

    /**
     * Show the form for creating a transfer request.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', AccountTransfer::class);

        $user = $request->user();

        // Ensure the branch has a dedicated cash till account if user is assigned to a branch
        if ($user && $user->branch_id !== null) {
            Account::firstOrCreate(
                [
                    'location_id' => $user->branch_id,
                    'type' => AccountType::Cash,
                ],
                [
                    'name' => 'Cash Till - '.($user->branch?->name ?? 'Branch '.$user->branch_id),
                    'opening_balance' => 0,
                    'current_balance' => 0,
                    'status' => 'active',
                    'note' => 'Primary cash till for '.($user->branch?->name ?? 'Branch'),
                ]
            );
        }

        $fromAccounts = BranchScope::scopeQuery(Account::query(), $user)->active()->orderBy('name')->get(['id', 'name', 'type', 'current_balance']);

        $toAccountsQuery = Account::query()->active();
        if (BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            $toAccountsQuery->where(function ($q) use ($branchId) {
                if ($branchId !== null) {
                    $q->where('location_id', $branchId);
                }
                $q->orWhereNull('location_id')
                    ->orWhereHas('location', fn ($l) => $l->where('type', LocationType::Warehouse));
            });
        }
        $toAccounts = $toAccountsQuery->orderBy('name')->get(['id', 'name', 'type', 'location_id', 'current_balance']);

        $branchId = BranchScope::locationId($user);
        $payableSummary = null;
        $remainingPayable = 0.0;

        if ($branchId !== null) {
            $payableSummary = DayClosingService::getPayableToHqSummary($branchId);
            $remainingPayable = (float) $payableSummary['left_amount'];
        } elseif (BranchScope::isUnrestricted($user) && $request->filled('location_id')) {
            $locId = (int) $request->input('location_id');
            $payableSummary = DayClosingService::getPayableToHqSummary($locId);
            $remainingPayable = (float) $payableSummary['left_amount'];
        }

        return view('account-transfers.create', [
            'accounts' => $toAccounts,
            'fromAccounts' => $fromAccounts,
            'toAccounts' => $toAccounts,
            'methods' => PaymentMethod::options(),
            'payableSummary' => $payableSummary,
            'remainingPayable' => $remainingPayable,
        ]);
    }

    /**
     * Store a new transfer as pending — money moves only once approved.
     */
    public function store(StoreAccountTransferRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['amount'] = round((float) $validated['amount'], 2);
        $validated['status'] = AccountEntryStatus::Pending->value;
        $validated['created_by'] = $request->user()?->id;

        $fromAccount = Account::query()->with('location')->find((int) $validated['from_account_id']);
        $toAccount = Account::query()->with('location')->find((int) $validated['to_account_id']);

        if (! $fromAccount || ! $toAccount) {
            return back()->withInput()->with('error', 'Selected accounts could not be found.');
        }

        // The sending account must belong to the user's accessible branch.
        if (! BranchScope::canAccess($request->user(), $fromAccount->location_id)) {
            return back()->withInput()->with('error', 'You can only transfer from accounts of your own branch.');
        }

        // The receiving account may belong to the same branch or be a Central HQ/shared account (Remittance).
        $isDestinationBranch = BranchScope::canAccess($request->user(), $toAccount->location_id);
        $isDestinationHq = $toAccount->location_id === null || $toAccount->location?->type === LocationType::Warehouse;

        if (! $isDestinationBranch && ! $isDestinationHq) {
            return back()->withInput()->with('error', 'You can only transfer to your own branch accounts or Central HQ accounts.');
        }

        $validated['location_id'] = $fromAccount->location_id;

        $transfer = AccountTransfer::create($validated);

        RemittanceNotifier::submitted($transfer);

        AuditService::created($transfer, sprintf(
            'Transfer of %s from %s to %s recorded, awaiting approval.',
            Money::format($transfer->amount),
            $transfer->fromAccount?->name ?? '',
            $transfer->toAccount?->name ?? ''
        ));

        return redirect()->route('account-transfers.index')
            ->with('success', 'Transfer recorded and queued for approval.');
    }

    /**
     * Show the form for editing a transfer.
     */
    public function edit(Request $request, AccountTransfer $accountTransfer): View
    {
        $this->authorize('update', $accountTransfer);

        $user = $request->user();

        // Ensure the branch has a dedicated cash till account if user is assigned to a branch
        if ($user && $user->branch_id !== null) {
            Account::firstOrCreate(
                [
                    'location_id' => $user->branch_id,
                    'type' => AccountType::Cash,
                ],
                [
                    'name' => 'Cash Till - '.($user->branch?->name ?? 'Branch '.$user->branch_id),
                    'opening_balance' => 0,
                    'current_balance' => 0,
                    'status' => 'active',
                    'note' => 'Primary cash till for '.($user->branch?->name ?? 'Branch'),
                ]
            );
        }

        $fromAccounts = BranchScope::scopeQuery(Account::query(), $user)->active()->orderBy('name')->get(['id', 'name', 'type', 'current_balance']);

        $toAccountsQuery = Account::query()->active();
        if (BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            $toAccountsQuery->where(function ($q) use ($branchId) {
                if ($branchId !== null) {
                    $q->where('location_id', $branchId);
                }
                $q->orWhereNull('location_id')
                    ->orWhereHas('location', fn ($l) => $l->where('type', LocationType::Warehouse));
            });
        }
        $toAccounts = $toAccountsQuery->orderBy('name')->get(['id', 'name', 'type', 'location_id', 'current_balance']);

        return view('account-transfers.edit', [
            'transfer' => $accountTransfer,
            'accounts' => $toAccounts,
            'fromAccounts' => $fromAccounts,
            'toAccounts' => $toAccounts,
            'methods' => PaymentMethod::options(),
        ]);
    }

    /**
     * Update a transfer. A completed transfer is reversed first and re-applied
     * after the change so balances are never double-counted.
     */
    public function update(UpdateAccountTransferRequest $request, AccountTransfer $accountTransfer, AccountBalanceService $balances): RedirectResponse
    {
        $original = $accountTransfer->getOriginal();
        $validated = $request->validated();
        $validated['amount'] = round((float) $validated['amount'], 2);

        // Keep the auto-generated document number when left blank.
        if (blank($validated['reference_no'] ?? null)) {
            $validated['reference_no'] = $accountTransfer->reference_no;
        }

        $fromAccountId = (int) ($validated['from_account_id'] ?? $accountTransfer->from_account_id);
        $toAccountId = (int) ($validated['to_account_id'] ?? $accountTransfer->to_account_id);

        $fromAccount = Account::query()->with('location')->find($fromAccountId);
        $toAccount = Account::query()->with('location')->find($toAccountId);

        if (! $fromAccount || ! $toAccount) {
            return back()->withInput()->with('error', 'Selected accounts could not be found.');
        }

        if (! BranchScope::canAccess($request->user(), $fromAccount->location_id)) {
            return back()->withInput()->with('error', 'You can only transfer from accounts of your own branch.');
        }

        $isDestinationBranch = BranchScope::canAccess($request->user(), $toAccount->location_id);
        $isDestinationHq = $toAccount->location_id === null || $toAccount->location?->type === LocationType::Warehouse;

        if (! $isDestinationBranch && ! $isDestinationHq) {
            return back()->withInput()->with('error', 'You can only transfer to your own branch accounts or Central HQ accounts.');
        }

        try {
            DB::transaction(function () use ($accountTransfer, $validated, $balances): void {
                $locked = AccountTransfer::query()->whereKey($accountTransfer->id)->lockForUpdate()->firstOrFail();
                $wasCompleted = $locked->status === AccountEntryStatus::Completed;

                if ($wasCompleted) {
                    $balances->reverseTransfer($locked);
                }

                $locked->update($validated);

                if ($wasCompleted) {
                    $balances->applyTransfer($locked);
                }
            });
        } catch (InsufficientAccountBalanceException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $accountTransfer->refresh();

        AuditService::updated($accountTransfer, $original, sprintf('Transfer %s updated.', $accountTransfer->reference_no));

        return redirect()->route('account-transfers.index')
            ->with('success', 'Transfer updated successfully.');
    }

    /**
     * Delete a transfer. Completed transfers move their money back first.
     */
    public function destroy(AccountTransfer $accountTransfer, AccountBalanceService $balances): RedirectResponse
    {
        $this->authorize('delete', $accountTransfer);

        $original = $accountTransfer->toArray();

        DB::transaction(function () use ($accountTransfer, $balances): void {
            $locked = AccountTransfer::query()->whereKey($accountTransfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === AccountEntryStatus::Completed) {
                $balances->reverseTransfer($locked);
            }

            $locked->delete();
        });

        AuditService::log('deleted', null, $original, [], sprintf('Deleted transfer %s and restored both balances.', $accountTransfer->reference_no));

        return redirect()->route('account-transfers.index')
            ->with('success', 'Transfer deleted and both account balances restored.');
    }

    /**
     * Approve a pending transfer: the amount moves from → to atomically.
     */
    public function approve(Request $request, AccountTransfer $accountTransfer, AccountBalanceService $balances): RedirectResponse
    {
        $this->authorize('approve', $accountTransfer);

        try {
            $outcome = DB::transaction(function () use ($accountTransfer, $balances, $request): string {
                $locked = AccountTransfer::query()->whereKey($accountTransfer->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== AccountEntryStatus::Pending) {
                    return 'not_pending';
                }

                if ((int) $locked->from_account_id === (int) $locked->to_account_id) {
                    return 'same_account';
                }

                $locked->update([
                    'status' => AccountEntryStatus::Completed,
                    'approved_by' => $request->user()?->id,
                    'approved_at' => now(),
                ]);

                $balances->applyTransfer($locked);

                return 'ok';
            });
        } catch (InsufficientAccountBalanceException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if ($outcome === 'not_pending') {
            return back()->with('error', 'Only pending transfers can be approved.');
        }

        if ($outcome === 'same_account') {
            return back()->with('error', 'A transfer must move money between two different accounts.');
        }

        $accountTransfer->refresh();

        AuditService::log('approved', $accountTransfer, [], $accountTransfer->toArray(), sprintf(
            'Approved transfer %s of %s from %s to %s.',
            $accountTransfer->reference_no,
            Money::format($accountTransfer->amount),
            $accountTransfer->fromAccount?->name ?? '',
            $accountTransfer->toAccount?->name ?? ''
        ));

        RemittanceNotifier::approved($accountTransfer, $request->user());

        return back()->with('success', 'Transfer completed and both balances updated.');
    }

    /**
     * Reject a pending transfer: nothing ever moves.
     */
    public function reject(Request $request, AccountTransfer $accountTransfer): RedirectResponse
    {
        $this->authorize('reject', $accountTransfer);

        $processed = DB::transaction(function () use ($accountTransfer, $request): bool {
            $locked = AccountTransfer::query()->whereKey($accountTransfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AccountEntryStatus::Pending) {
                return false;
            }

            $locked->update([
                'status' => AccountEntryStatus::Cancelled,
                'approved_by' => $request->user()?->id,
                'approved_at' => now(),
            ]);

            return true;
        });

        if (! $processed) {
            return back()->with('error', 'Only pending transfers can be rejected.');
        }

        $accountTransfer->refresh();

        AuditService::log('rejected', $accountTransfer, [], $accountTransfer->toArray(), sprintf('Rejected transfer %s.', $accountTransfer->reference_no));

        RemittanceNotifier::rejected($accountTransfer, $request->user());

        return back()->with('success', 'Transfer cancelled.');
    }
}
