<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountEntryStatus;
use App\Enums\AccountTransactionType;
use App\Enums\AccountType;
use App\Enums\LocationType;
use App\Enums\SalesInvoiceStatus;
use App\Exceptions\DayClosedException;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\DayClosing;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DayClosingService
{
    /**
     * Check whether a specific date is closed for a given branch location.
     */
    public static function isDayClosed(int $locationId, CarbonInterface|string $date): bool
    {
        return DayClosing::isDateClosed($locationId, $date);
    }

    /**
     * Guard: throw an exception if the date has already been closed.
     * Prevents backdated sales, invoices, and expense tampering.
     *
     * @throws DayClosedException
     */
    public static function assertDayNotClosed(int $locationId, CarbonInterface|string $date): void
    {
        $dateString = is_string($date) ? $date : $date->toDateString();

        if (self::isDayClosed($locationId, $dateString)) {
            $locationName = Location::query()->whereKey($locationId)->value('name');
            throw DayClosedException::forDate($dateString, $locationName);
        }
    }

    /**
     * Compute the system cash figures for a branch on a given date.
     *
     * @return array{
     *     opening_balance: string,
     *     cash_sales: string,
     *     cash_collections: string,
     *     cash_expenses: string,
     *     cash_remittances: string,
     *     system_cash: string
     * }
     */
    public static function calculateSummary(int $locationId, CarbonInterface|string $date): array
    {
        $dateString = is_string($date) ? $date : $date->toDateString();

        // 1. Opening Balance: Previous day's counted cash or 0.00
        $previousClosing = DayClosing::query()
            ->where('location_id', $locationId)
            ->where('closing_date', '<', $dateString)
            ->where('status', 'closed')
            ->orderByDesc('closing_date')
            ->first();

        $openingBalance = $previousClosing ? (string) $previousClosing->counted_cash : '0.00';

        // 2. Cash Sales on this date (sargable date range)
        $cashSales = (string) SalesInvoice::query()
            ->where('location_id', $locationId)
            ->whereBetween('invoice_date', [$dateString, $dateString.' 23:59:59'])
            ->where('status', SalesInvoiceStatus::Posted)
            ->sum('paid_amount');

        $cashSales = MoneyMath::clean($cashSales);

        // 3. Completed Cash Expenses on this date
        $cashExpenses = self::cashExpensesForDate($locationId, $dateString);

        // 4. Completed Cash Remittances from this branch to HQ on this date
        $cashRemittances = (string) AccountTransfer::query()
            ->where('location_id', $locationId)
            ->whereBetween('transfer_date', [$dateString, $dateString.' 23:59:59'])
            ->where('status', AccountEntryStatus::Completed)
            ->sum('amount');

        $cashRemittances = MoneyMath::clean($cashRemittances);

        // System expected cash = opening + sales - expenses - remittances
        $inflows = MoneyMath::add($openingBalance, $cashSales);
        $outflows = MoneyMath::add($cashExpenses, $cashRemittances);
        $systemCash = MoneyMath::max('0.00', MoneyMath::sub($inflows, $outflows));

        return [
            'opening_balance' => $openingBalance,
            'cash_sales' => $cashSales,
            'cash_collections' => '0.00',
            'cash_expenses' => $cashExpenses,
            'cash_remittances' => $cashRemittances,
            'system_cash' => $systemCash,
        ];
    }

    /**
     * Close the business day for a branch atomically inside a locked transaction.
     */
    public static function closeDay(
        int $locationId,
        CarbonInterface|string $date,
        string|float $countedCash,
        User $user,
        ?string $note = null
    ): DayClosing {
        $dateString = is_string($date) ? Carbon::parse($date)->toDateString() : $date->toDateString();
        $nextDateString = Carbon::parse($dateString)->addDay()->toDateString();
        $counted = MoneyMath::clean((string) $countedCash);

        $closing = DB::transaction(function () use (
            $locationId,
            $dateString,
            $nextDateString,
            $counted,
            $user,
            $note
        ) {
            // Serialize concurrent day-close attempts for the same branch and date.
            Location::query()->whereKey($locationId)->lockForUpdate()->firstOrFail();

            $existing = DayClosing::query()
                ->where('location_id', $locationId)
                ->where('closing_date', '>=', $dateString)
                ->where('closing_date', '<', $nextDateString)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->status === 'closed') {
                throw new DayClosedException("Transactions on {$dateString} are already closed and locked. Contact Super Admin to reopen.");
            }

            $summary = self::calculateSummary($locationId, $dateString);
            $systemCash = $summary['system_cash'];

            $variance = MoneyMath::sub($counted, $systemCash);
            $absVariance = (float) abs((float) $variance);

            $varianceStatus = match (true) {
                $absVariance == 0.0 => 'exact',
                $absVariance <= 100.0 => 'minor',
                default => 'significant',
            };

            $payload = [
                'opening_balance' => $summary['opening_balance'],
                'cash_sales' => $summary['cash_sales'],
                'cash_collections' => $summary['cash_collections'],
                'cash_expenses' => $summary['cash_expenses'],
                'cash_remittances' => $summary['cash_remittances'],
                'system_cash' => $summary['system_cash'],
                'counted_cash' => $counted,
                'variance' => $variance,
                'variance_status' => $varianceStatus,
                'status' => 'closed',
                'note' => $note,
                'closed_by' => $user->id,
                'reopened_by' => null,
                'reopened_at' => null,
                'reopen_reason' => null,
            ];

            if ($existing !== null) {
                $existing->update($payload);

                return $existing->fresh();
            }

            return DayClosing::create([
                'location_id' => $locationId,
                'closing_date' => $dateString,
                ...$payload,
            ]);
        });

        DayClosingNotifier::closed($closing);

        return $closing;
    }

    /**
     * Reopen a closed day (Super Admin only).
     */
    public static function reopenDay(DayClosing $closing, User $user, string $reason): void
    {
        $closing->update([
            'status' => 'reopened',
            'reopened_by' => $user->id,
            'reopened_at' => now(),
            'reopen_reason' => $reason,
        ]);

        DayClosingNotifier::reopened($closing, $user, $reason);
    }

    /**
     * Compute the Payable to HQ summary for an outlet/branch based on daily cash close
     * and remittances transferred to HQ.
     *
     * When today is closed, this computes the remaining payable from the counted closing cash.
     * When today is not yet closed, this calculates live sales cash received today
     * (plus any unremitted cash from past days) minus remittances transferred to HQ today,
     * so that HQ receivable reflects live branch collections before closing.
     *
     * @return array{
     *     cash_close_amount: float,
     *     transferred_to_hq: float,
     *     pending_transferred: float,
     *     left_amount: float,
     *     progress_pct: int,
     *     is_all_clear: bool,
     *     closing_date: ?string,
     *     caption: string
     * }
     */
    public static function getPayableToHqSummary(?int $locationId): array
    {
        if ($locationId === null) {
            return [
                'cash_close_amount' => 0.0,
                'transferred_to_hq' => 0.0,
                'pending_transferred' => 0.0,
                'left_amount' => 0.0,
                'progress_pct' => 100,
                'is_all_clear' => true,
                'closing_date' => null,
                'caption' => 'All clear · No branch assigned',
            ];
        }

        $today = now()->toDateString();

        // 1. Check if today's business day has been closed
        $todayClosing = DayClosing::query()
            ->where('location_id', $locationId)
            ->whereBetween('closing_date', [$today, $today.' 23:59:59'])
            ->where('status', 'closed')
            ->first();

        if ($todayClosing !== null) {
            $closingDate = $todayClosing->closing_date->toDateString();
            $countedCash = (float) $todayClosing->counted_cash;
            $systemCash = (float) $todayClosing->system_cash;
            $baseCash = $countedCash > 0 ? $countedCash : $systemCash;
            $remittedBeforeClose = (float) $todayClosing->cash_remittances;
            $totalCashClose = round($baseCash + $remittedBeforeClose, 2);

            // Query transfers to Central HQ / warehouse / shared accounts on or after the closing date
            $transfersBaseQuery = AccountTransfer::query()
                ->where(function ($q) use ($locationId) {
                    $q->where('location_id', $locationId)
                        ->orWhereHas('fromAccount', fn ($fq) => $fq->where('location_id', $locationId));
                })
                ->where('transfer_date', '>=', $closingDate)
                ->whereHas('toAccount', function ($tq) use ($locationId) {
                    $tq->whereNull('location_id')
                        ->orWhere('location_id', '!=', $locationId)
                        ->orWhereHas('location', fn ($l) => $l->where('type', LocationType::Warehouse));
                });

            $completedTransfers = (float) (clone $transfersBaseQuery)
                ->where('status', AccountEntryStatus::Completed)
                ->sum('amount');

            $pendingTransfers = (float) (clone $transfersBaseQuery)
                ->where('status', AccountEntryStatus::Pending)
                ->sum('amount');

            $transferredToHq = round(max($completedTransfers, $remittedBeforeClose), 2);
            $leftAmount = max(0.0, round($totalCashClose - $transferredToHq, 2));

            $isAllClear = $totalCashClose <= 0 || $leftAmount <= 0.001;
            $progressPct = $isAllClear
                ? 100
                : (int) max(0, min(99, round(($transferredToHq / max(1.0, $totalCashClose)) * 100)));

            $formattedCloseDate = $todayClosing->closing_date->format('d M');
            $dateLabel = ($closingDate === $today) ? 'Today' : $formattedCloseDate;

            if ($isAllClear) {
                $caption = $totalCashClose > 0
                    ? 'All clear · ৳'.number_format($transferredToHq).' remitted to HQ'
                    : 'All clear · ৳0 payable to HQ';
            } else {
                $caption = '৳'.number_format($transferredToHq).' remitted of ৳'.number_format($totalCashClose).' ('.$dateLabel.')';
                if ($pendingTransfers > 0) {
                    $caption .= ' · ৳'.number_format($pendingTransfers).' pending approval';
                }
            }

            return [
                'cash_close_amount' => $totalCashClose,
                'transferred_to_hq' => $transferredToHq,
                'pending_transferred' => $pendingTransfers,
                'left_amount' => $leftAmount,
                'progress_pct' => $progressPct,
                'is_all_clear' => $isAllClear,
                'closing_date' => $closingDate,
                'caption' => $caption,
            ];
        }

        // 2. Case: Today is NOT yet closed (Live Branch Operations)
        // Live cash sales, collections, and expenses for today
        $todayCashSales = (float) SalesInvoice::query()
            ->where('location_id', $locationId)
            ->whereBetween('invoice_date', [$today, $today.' 23:59:59'])
            ->where('status', SalesInvoiceStatus::Posted)
            ->sum('paid_amount');

        $todayCollections = 0.0;
        if (class_exists(CustomerCollection::class)) {
            $todayCollections = (float) CustomerCollection::query()
                ->where('location_id', $locationId)
                ->whereBetween('collection_date', [$today, $today.' 23:59:59'])
                ->sum('amount');
        }

        $todayExpenses = (float) self::cashExpensesForDate($locationId, $today);

        $todayNetInflows = max(0.0, round($todayCashSales + $todayCollections - $todayExpenses, 2));

        // Check if there was unremitted cash from the most recent past closing
        $pastClosing = DayClosing::query()
            ->where('location_id', $locationId)
            ->where('closing_date', '<', $today)
            ->where('status', 'closed')
            ->orderByDesc('closing_date')
            ->first();

        $pastUnremitted = 0.0;
        if ($pastClosing !== null) {
            $pastCounted = (float) $pastClosing->counted_cash;
            $pastSystem = (float) $pastClosing->system_cash;
            $pastBase = $pastCounted > 0 ? $pastCounted : $pastSystem;
            $pastRemittedAtClose = (float) $pastClosing->cash_remittances;
            $pastTotal = round($pastBase + $pastRemittedAtClose, 2);

            $pastTransfers = (float) AccountTransfer::query()
                ->where(function ($q) use ($locationId) {
                    $q->where('location_id', $locationId)
                        ->orWhereHas('fromAccount', fn ($fq) => $fq->where('location_id', $locationId));
                })
                ->whereBetween('transfer_date', [$pastClosing->closing_date->toDateString(), now()->subDay()->toDateString()])
                ->where('status', AccountEntryStatus::Completed)
                ->whereHas('toAccount', function ($tq) use ($locationId) {
                    $tq->whereNull('location_id')
                        ->orWhere('location_id', '!=', $locationId)
                        ->orWhereHas('location', fn ($l) => $l->where('type', LocationType::Warehouse));
                })
                ->sum('amount');

            $pastRemitted = max($pastRemittedAtClose, $pastTransfers);
            $pastUnremitted = max(0.0, round($pastTotal - $pastRemitted, 2));
        }

        // Today's remittances to HQ
        $transfersTodayQuery = AccountTransfer::query()
            ->where(function ($q) use ($locationId) {
                $q->where('location_id', $locationId)
                    ->orWhereHas('fromAccount', fn ($fq) => $fq->where('location_id', $locationId));
            })
            ->whereBetween('transfer_date', [$today, $today.' 23:59:59'])
            ->whereHas('toAccount', function ($tq) use ($locationId) {
                $tq->whereNull('location_id')
                    ->orWhere('location_id', '!=', $locationId)
                    ->orWhereHas('location', fn ($l) => $l->where('type', LocationType::Warehouse));
            });

        $completedTransfersToday = (float) (clone $transfersTodayQuery)
            ->where('status', AccountEntryStatus::Completed)
            ->sum('amount');

        $pendingTransfersToday = (float) (clone $transfersTodayQuery)
            ->where('status', AccountEntryStatus::Pending)
            ->sum('amount');

        $transferredToHq = round($completedTransfersToday, 2);
        $totalCashDue = max(round($todayNetInflows + $pastUnremitted, 2), $transferredToHq);
        $leftAmount = max(0.0, round($totalCashDue - $transferredToHq, 2));

        $isAllClear = $totalCashDue <= 0 || $leftAmount <= 0.001;
        $progressPct = $isAllClear
            ? 100
            : (int) max(0, min(99, round(($transferredToHq / max(1.0, $totalCashDue)) * 100)));

        if ($isAllClear) {
            $caption = $totalCashDue > 0
                ? 'All clear · ৳'.number_format($transferredToHq).' remitted to HQ'
                : ($pastClosing ? 'All clear · No cash due to HQ' : 'All clear · No cash close recorded');
        } else {
            $caption = '৳'.number_format($transferredToHq).' remitted of ৳'.number_format($totalCashDue).' (Today)';
            if ($pendingTransfersToday > 0) {
                $caption .= ' · ৳'.number_format($pendingTransfersToday).' pending approval';
            }
        }

        return [
            'cash_close_amount' => $totalCashDue,
            'transferred_to_hq' => $transferredToHq,
            'pending_transferred' => $pendingTransfersToday,
            'left_amount' => $leftAmount,
            'progress_pct' => $progressPct,
            'is_all_clear' => $isAllClear,
            'closing_date' => null,
            'caption' => $caption,
        ];
    }

    /**
     * Compute the network-wide Payable/Receivable summary across all branch outlets for Super Admin.
     *
     * @return array{
     *     total_closings: float,
     *     total_sent_to_hq: float,
     *     total_receivable: float,
     *     progress_pct: int,
     *     is_all_clear: bool,
     *     branches_count: int,
     *     today_sent_to_hq: float,
     *     caption: string
     * }
     */
    public static function getNetworkPayableSummary(): array
    {
        $branchLocations = Location::query()
            ->where('status', 'active')
            ->where('type', '!=', LocationType::Warehouse)
            ->get(['id', 'name']);

        $branchIds = $branchLocations->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $today = now()->toDateString();
        $todayEnd = $today.' 23:59:59';

        $totalClosings = 0.0;
        $totalSent = 0.0;
        $totalReceivable = 0.0;
        $closedCount = 0;

        if ($branchIds !== []) {
            $todayClosings = DayClosing::query()
                ->whereIn('location_id', $branchIds)
                ->whereBetween('closing_date', [$today, $todayEnd])
                ->where('status', 'closed')
                ->get()
                ->keyBy('location_id');

            $closedCount = $todayClosings->count();
            $openBranchIds = array_values(array_diff(
                $branchIds,
                $todayClosings->keys()->map(static fn ($id): int => (int) $id)->all()
            ));

            // Single bulk query for today's completed transfers (also supplies todaySentToHq)
            $completedTransfersToday = AccountTransfer::query()
                ->with(['fromAccount:id,location_id', 'toAccount.location:id,type'])
                ->whereBetween('transfer_date', [$today, $todayEnd])
                ->where('status', AccountEntryStatus::Completed)
                ->get(['id', 'location_id', 'from_account_id', 'to_account_id', 'amount']);

            $todaySentToHq = 0.0;
            $completedByBranchToday = [];

            foreach ($completedTransfersToday as $transfer) {
                $amt = (float) $transfer->amount;
                $toLocId = $transfer->toAccount?->location_id;
                $toType = $transfer->toAccount?->location?->type;
                $isToHqOrWarehouse = $toLocId === null
                    || $toType === LocationType::Warehouse
                    || ($toType?->value ?? $toType) === LocationType::Warehouse->value;

                if ($isToHqOrWarehouse) {
                    $todaySentToHq += $amt;
                }

                $srcLocId = $transfer->location_id ?? $transfer->fromAccount?->location_id;
                if ($srcLocId !== null && in_array((int) $srcLocId, $branchIds, true)) {
                    if ($isToHqOrWarehouse || (int) $toLocId !== (int) $srcLocId) {
                        $completedByBranchToday[(int) $srcLocId] = ($completedByBranchToday[(int) $srcLocId] ?? 0.0) + $amt;
                    }
                }
            }

            foreach ($todayClosings as $locId => $closing) {
                $countedCash = (float) $closing->counted_cash;
                $systemCash = (float) $closing->system_cash;
                $baseCash = $countedCash > 0 ? $countedCash : $systemCash;
                $remittedBeforeClose = (float) $closing->cash_remittances;
                $totalCashClose = round($baseCash + $remittedBeforeClose, 2);

                $completed = (float) ($completedByBranchToday[(int) $locId] ?? 0.0);
                $transferredToHq = round(max($completed, $remittedBeforeClose), 2);
                $leftAmount = max(0.0, round($totalCashClose - $transferredToHq, 2));

                $totalClosings += $totalCashClose;
                $totalSent += $transferredToHq;
                $totalReceivable += $leftAmount;
            }

            if ($openBranchIds !== []) {
                $salesByLoc = SalesInvoice::query()
                    ->whereIn('location_id', $openBranchIds)
                    ->whereBetween('invoice_date', [$today, $todayEnd])
                    ->where('status', SalesInvoiceStatus::Posted)
                    ->groupBy('location_id')
                    ->selectRaw('location_id, COALESCE(SUM(paid_amount), 0) as total')
                    ->pluck('total', 'location_id');

                $collectionsByLoc = class_exists(CustomerCollection::class)
                    ? CustomerCollection::query()
                        ->whereIn('location_id', $openBranchIds)
                        ->whereBetween('collection_date', [$today, $todayEnd])
                        ->groupBy('location_id')
                        ->selectRaw('location_id, COALESCE(SUM(amount), 0) as total')
                        ->pluck('total', 'location_id')
                    : collect();

                $expensesByLoc = AccountTransaction::query()
                    ->whereIn('location_id', $openBranchIds)
                    ->where('type', AccountTransactionType::Expense)
                    ->where('status', AccountEntryStatus::Completed)
                    ->whereBetween('transaction_date', [$today, $todayEnd])
                    ->whereHas('account', fn ($q) => $q->where('type', AccountType::Cash))
                    ->groupBy('location_id')
                    ->selectRaw('location_id, COALESCE(SUM(amount), 0) as total')
                    ->pluck('total', 'location_id');

                $pastClosings = DayClosing::query()
                    ->whereIn('location_id', $openBranchIds)
                    ->where('closing_date', '<', $today)
                    ->where('status', 'closed')
                    ->orderByDesc('closing_date')
                    ->get()
                    ->unique('location_id')
                    ->keyBy('location_id');

                $yesterday = now()->subDay()->toDateString();
                $yesterdayEnd = now()->toDateString();

                $pastTransfersByLoc = [];
                if ($pastClosings->isNotEmpty()) {
                    $earliestClosingDate = $pastClosings
                        ->map(fn (DayClosing $c) => $c->closing_date->toDateString())
                        ->min();

                    $pastBranchIds = $pastClosings->keys()->all();
                    $pastTransferRows = AccountTransfer::query()
                        ->with(['fromAccount:id,location_id', 'toAccount:id,location_id', 'toAccount.location:id,type'])
                        ->where(function ($q) use ($pastBranchIds) {
                            $q->whereIn('location_id', $pastBranchIds)
                                ->orWhereHas('fromAccount', fn ($fq) => $fq->whereIn('location_id', $pastBranchIds));
                        })
                        ->where('transfer_date', '>=', $earliestClosingDate)
                        ->where('transfer_date', '<', $yesterdayEnd)
                        ->where('status', AccountEntryStatus::Completed)
                        ->get(['id', 'location_id', 'from_account_id', 'to_account_id', 'transfer_date', 'amount']);

                    foreach ($pastTransferRows as $transfer) {
                        $transferDate = $transfer->transfer_date?->toDateString() ?? '';
                        $sourceLocIds = array_unique(array_filter([
                            $transfer->location_id !== null ? (int) $transfer->location_id : null,
                            $transfer->fromAccount?->location_id !== null ? (int) $transfer->fromAccount->location_id : null,
                        ]));

                        foreach ($sourceLocIds as $srcLocId) {
                            $pastClosing = $pastClosings->get($srcLocId);
                            if ($pastClosing === null || $transferDate < $pastClosing->closing_date->toDateString()) {
                                continue;
                            }

                            $toAcc = $transfer->toAccount;
                            $isHqBound = $toAcc !== null && (
                                $toAcc->location_id === null
                                || (int) $toAcc->location_id !== $srcLocId
                                || $toAcc->location?->type === LocationType::Warehouse
                            );

                            if ($isHqBound) {
                                $pastTransfersByLoc[$srcLocId] = ($pastTransfersByLoc[$srcLocId] ?? 0.0) + (float) $transfer->amount;
                            }
                        }
                    }
                }

                foreach ($openBranchIds as $locId) {
                    $todayNetInflows = max(
                        0.0,
                        round(
                            (float) ($salesByLoc[$locId] ?? 0)
                            + (float) ($collectionsByLoc[$locId] ?? 0)
                            - (float) ($expensesByLoc[$locId] ?? 0),
                            2
                        )
                    );

                    $pastUnremitted = 0.0;
                    $pastClosing = $pastClosings->get($locId);
                    if ($pastClosing !== null) {
                        $pastCounted = (float) $pastClosing->counted_cash;
                        $pastSystem = (float) $pastClosing->system_cash;
                        $pastBase = $pastCounted > 0 ? $pastCounted : $pastSystem;
                        $pastRemittedAtClose = (float) $pastClosing->cash_remittances;
                        $pastTotal = round($pastBase + $pastRemittedAtClose, 2);

                        $pastTransfers = (float) ($pastTransfersByLoc[$locId] ?? 0.0);
                        $pastRemitted = max($pastRemittedAtClose, $pastTransfers);
                        $pastUnremitted = max(0.0, round($pastTotal - $pastRemitted, 2));
                    }

                    $transferredToHq = round((float) ($completedByBranchToday[$locId] ?? 0.0), 2);
                    $totalCashDue = max(round($todayNetInflows + $pastUnremitted, 2), $transferredToHq);
                    $leftAmount = max(0.0, round($totalCashDue - $transferredToHq, 2));

                    $totalClosings += $totalCashDue;
                    $totalSent += $transferredToHq;
                    $totalReceivable += $leftAmount;
                }
            }
        } else {
            $todaySentToHq = 0.0;
        }

        $effectiveSentToHq = round(max($todaySentToHq, $totalSent), 2);
        $isAllClear = $totalClosings <= 0 || $totalReceivable <= 0.001;
        $progressPct = $isAllClear
            ? 100
            : (int) max(0, min(99, round(($effectiveSentToHq / max(1.0, $totalClosings)) * 100)));

        $unclosedCount = $branchLocations->count() - $closedCount;

        if ($isAllClear) {
            $caption = $totalClosings > 0
                ? 'All clear · ৳'.number_format($effectiveSentToHq).' remitted across all branches'
                : 'All clear · ৳0 receivable from branches';
        } else {
            $caption = '৳'.number_format($effectiveSentToHq).' remitted of ৳'.number_format($totalClosings);
            if ($unclosedCount > 0) {
                $caption .= ' · '.$unclosedCount.' '.Str::plural('branch', $unclosedCount).' pending close';
            }
        }

        return [
            'total_closings' => round($totalClosings, 2),
            'total_closing_amount' => round($totalClosings, 2),
            'total_sent_to_hq' => $effectiveSentToHq,
            'total_receivable' => round($totalReceivable, 2),
            'progress_pct' => $progressPct,
            'is_all_clear' => $isAllClear,
            'branches_count' => $branchLocations->count(),
            'closed_branches_count' => $closedCount,
            'unclosed_branches_count' => $unclosedCount,
            'today_sent_to_hq' => $effectiveSentToHq,
            'caption' => $caption,
        ];
    }

    /**
     * Get branch daily closing compliance report for a specific date (defaults to today).
     * Lists active retail branches with their status (Closed vs Pending Closing),
     * today's cash sales, counted cash, and remitted amount.
     *
     * When a restricted user is passed, only that user's assigned branch is returned,
     * maintaining strict branch isolation across outlets.
     *
     * @return array{
     *     date: string,
     *     total_branches: int,
     *     closed_count: int,
     *     unclosed_count: int,
     *     compliance_pct: int,
     *     total_sales: float,
     *     total_counted_cash: float,
     *     total_remitted: float,
     *     branches: array<int, array{
     *         location_id: int,
     *         name: string,
     *         code: ?string,
     *         type: string,
     *         type_label: string,
     *         is_closed: bool,
     *         closing: ?DayClosing,
     *         today_sales: float,
     *         today_cash_sales: float,
     *         counted_cash: float,
     *         variance: float,
     *         remitted_amount: float,
     *         status_label: string
     *     }>
     * }
     */
    public static function getTodayBranchCompliance(?string $date = null, ?User $user = null): array
    {
        $date = $date ?? now()->toDateString();

        // Exclude only the central Main Warehouse so all active branches
        // (including newly added outlets/warehouses) appear in daily closing.
        $mainWarehouseId = Location::query()
            ->where('type', LocationType::Warehouse)
            ->where(function ($query): void {
                $query->whereIn('name', [Location::MAIN_WAREHOUSE_NAME, 'Main Warehouse'])
                    ->orWhere('code', 'WH01');
            })
            ->orderBy('id')
            ->value('id');

        $query = Location::query()
            ->where('status', 'active')
            ->when($mainWarehouseId !== null, fn ($q) => $q->where('id', '!=', $mainWarehouseId))
            ->orderBy('name');

        if ($user !== null && BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            if ($branchId !== null) {
                $query->where('id', $branchId);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $branches = $query->get();
        $branchIds = $branches->pluck('id')->all();

        $dayStart = Carbon::parse($date)->toDateString();
        $nextDay = Carbon::parse($dayStart)->addDay()->toDateString();

        $closingsByLocation = collect();
        $salesByLocation = collect();
        $remittancesByLocation = collect();

        if ($branchIds !== []) {
            $closingsByLocation = DayClosing::query()
                ->with(['closedBy'])
                ->whereIn('location_id', $branchIds)
                ->where('closing_date', '>=', $dayStart)
                ->where('closing_date', '<', $nextDay)
                ->where('status', 'closed')
                ->get()
                ->keyBy('location_id');

            $salesByLocation = SalesInvoice::query()
                ->selectRaw('location_id, COALESCE(SUM(grand_total), 0) as total_sales, COALESCE(SUM(paid_amount), 0) as total_paid')
                ->whereIn('location_id', $branchIds)
                ->where('status', SalesInvoiceStatus::Posted)
                ->where('invoice_date', '>=', $dayStart)
                ->where('invoice_date', '<', $nextDay)
                ->groupBy('location_id')
                ->get()
                ->keyBy('location_id');

            $remittancesByLocation = AccountTransfer::query()
                ->selectRaw('location_id, COALESCE(SUM(amount), 0) as total_remitted')
                ->whereIn('location_id', $branchIds)
                ->where('status', AccountEntryStatus::Completed)
                ->where('transfer_date', '>=', $dayStart)
                ->where('transfer_date', '<', $nextDay)
                ->whereHas('toAccount', function ($tq): void {
                    $tq->whereNull('location_id')
                        ->orWhereHas('location', fn ($l) => $l->where('type', LocationType::Warehouse));
                })
                ->groupBy('location_id')
                ->pluck('total_remitted', 'location_id');
        }

        $records = [];
        $closedCount = 0;
        $totalSales = 0.0;
        $totalCountedCash = 0.0;
        $totalRemitted = 0.0;

        foreach ($branches as $branch) {
            $closing = $closingsByLocation->get($branch->id);

            $isClosed = $closing !== null;
            if ($isClosed) {
                $closedCount++;
            }

            $salesRow = $salesByLocation->get($branch->id);
            $todaySales = (float) ($salesRow->total_sales ?? 0);
            $todayPaid = (float) ($salesRow->total_paid ?? 0);
            $remitted = (float) ($remittancesByLocation->get($branch->id) ?? 0);

            $countedCash = $isClosed ? (float) $closing->counted_cash : 0.0;
            $variance = $isClosed ? (float) $closing->variance : 0.0;

            $totalSales += $todaySales;
            $totalCountedCash += $countedCash;
            $totalRemitted += $remitted;

            $records[] = [
                'location_id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'type' => $branch->type?->value ?? (string) $branch->type,
                'type_label' => $branch->type?->label() ?? 'Branch',
                'is_closed' => $isClosed,
                'closing' => $closing,
                'today_sales' => round($todaySales, 2),
                'today_cash_sales' => round($todayPaid, 2),
                'counted_cash' => $countedCash,
                'variance' => $variance,
                'remitted_amount' => round($remitted, 2),
                'status_label' => $isClosed ? 'Closed & Locked' : 'Pending Closing',
            ];
        }

        $total = $branches->count();
        $unclosedCount = $total - $closedCount;
        $compliancePct = $total > 0 ? (int) round(($closedCount / $total) * 100) : 100;

        return [
            'date' => $date,
            'total_branches' => $total,
            'closed_count' => $closedCount,
            'unclosed_count' => $unclosedCount,
            'compliance_pct' => $compliancePct,
            'total_sales' => round($totalSales, 2),
            'total_counted_cash' => round($totalCountedCash, 2),
            'total_remitted' => round($totalRemitted, 2),
            'branches' => $records,
        ];
    }

    /**
     * Completed cash-account expenses for a branch on the given date.
     */
    private static function cashExpensesForDate(int $locationId, string $dateString): string
    {
        $expenseSum = AccountTransaction::query()
            ->where('location_id', $locationId)
            ->where('type', AccountTransactionType::Expense)
            ->where('status', AccountEntryStatus::Completed)
            ->whereBetween('transaction_date', [$dateString, $dateString.' 23:59:59'])
            ->whereHas('account', fn ($query) => $query->where('type', AccountType::Cash))
            ->sum('amount');

        return MoneyMath::clean((string) $expenseSum);
    }
}
