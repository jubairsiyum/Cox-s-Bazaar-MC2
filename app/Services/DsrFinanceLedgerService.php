<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\SalesInvoiceStatus;
use App\Models\Account;
use App\Models\CustomerCollection;
use App\Models\DsrCashDeposit;
use App\Models\DsrCashMovement;
use App\Models\DsrDueMovement;
use App\Models\DsrProfile;
use App\Models\DsrStockMovement;
use App\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * Read-only finance and activity ledger for field representatives.
 *
 * All monetary values are returned as two-decimal strings so the views can
 * render them with the BDT formatter without float drift. Cash custody is
 * derived from the DsrCashMovement ledger, representative due from the
 * DsrDueMovement ledger, and retailer due from posted field sales invoices.
 */
class DsrFinanceLedgerService
{
    /**
     * Per-representative finance summary.
     *
     * Date filters apply to activity totals (collections, deposits, sales,
     * stock movements and retailer due). Balances that represent the current
     * state of the account (cash in hand, representative due, stock held and
     * the custody account) are always reported as of now.
     *
     * @return array{
     *     collected_total: string,
     *     collected_count: int,
     *     cash_collected: string,
     *     deposited_total: string,
     *     deposited_pending: string,
     *     deposit_count: int,
     *     cash_in_hand: string,
     *     due_balance: string,
     *     available_cash: string,
     *     retailer_due: string,
     *     sales_count: int,
     *     sales_total: string,
     *     products_sold_units: int,
     *     products_held_units: int,
     *     products_held_value: string,
     *     stock_received_units: int,
     *     custody_account_balance: string
     * }
     */
    public function summary(DsrProfile $profile, ?string $from = null, ?string $to = null): array
    {
        $rows = $this->summariesFor($profile->newCollection([$profile]), $from, $to);

        return $rows[$profile->id];
    }

    /**
     * Finance summary for every representative, ordered by DSR number.
     *
     * Aggregates are grouped by dsr_profile_id so the overview page stays at a
     * fixed number of queries regardless of how many representatives exist.
     *
     * @return Collection<int, array{
     *     profile: DsrProfile,
     *     dsr_no: string,
     *     name: string,
     *     territory: ?string,
     *     representative_type: string,
     *     status: string,
     *     collected_total: string,
     *     collected_count: int,
     *     cash_collected: string,
     *     deposited_total: string,
     *     deposited_pending: string,
     *     deposit_count: int,
     *     cash_in_hand: string,
     *     due_balance: string,
     *     available_cash: string,
     *     retailer_due: string,
     *     sales_count: int,
     *     sales_total: string,
     *     products_sold_units: int,
     *     products_held_units: int,
     *     products_held_value: string,
     *     stock_received_units: int,
     *     custody_account_balance: string
     * }>
     */
    public function overview(?string $from = null, ?string $to = null): Collection
    {
        $profiles = DsrProfile::query()
            ->with('user')
            ->orderBy('dsr_no')
            ->get();

        if ($profiles->isEmpty()) {
            return collect();
        }

        $summaries = $this->summariesFor($profiles, $from, $to);

        return $profiles->map(fn (DsrProfile $profile): array => [
            'profile' => $profile,
            'dsr_no' => (string) $profile->dsr_no,
            'name' => (string) ($profile->user?->name ?? 'Unassigned representative'),
            'territory' => $profile->territory,
            'representative_type' => (string) ($profile->representative_type ?? 'dsr'),
            'status' => (string) ($profile->status ?? 'inactive'),
            ...$summaries[$profile->id],
        ])->values();
    }

    /**
     * Build a unified, newest-first money and activity ledger.
     *
     * Design note: a partial cash deposit can produce both a
     * DsrCashMovement(due_carry_forward) and a DsrDueMovement(carry_forward)
     * for the same deposit. The cash movement row carries both the cash-out
     * and the positive due change; the matching due movement is skipped so the
     * due balance is never counted twice. Standalone due movements (not linked
     * to a cash movement) are still shown as their own due-only row.
     *
     * Running balances are calculated across the filtered window in ascending
     * date order and then reversed for display, so the newest row shows the
     * closing balance for the selected period.
     *
     * @return array{
     *     rows: array<int, array{
     *         date: Carbon,
     *         type: string,
     *         type_label: string,
     *         reference: ?string,
     *         description: string,
     *         debit: string,
     *         credit: string,
     *         due_change: string,
     *         quantity: ?int,
     *         value: ?string,
     *         status: string,
     *         url: ?string,
     *         running_cash: string,
     *         running_due: string,
     *         meta: array<string, mixed>
     *     }>,
     *     totals: array<string, string|int>
     * }
     */
    public function entries(DsrProfile $profile, ?string $from = null, ?string $to = null, int $limit = 300): array
    {
        $sourceLimit = max($limit * 3, 600);
        $rows = [];

        $collections = $this->applyDateRange(
            CustomerCollection::query()
                ->where('dsr_profile_id', $profile->id)
                ->with('customer:id,name'),
            'collection_date',
            $from,
            $to,
        )->latest('collection_date')->limit($sourceLimit)->get();

        foreach ($collections as $collection) {
            $method = $collection->method instanceof PaymentMethod
                ? $collection->method->label()
                : ucfirst((string) $collection->method);
            $customerName = $collection->customer?->name ?? 'Retailer';
            $amount = MoneyMath::round((string) $collection->amount);

            $rows[] = $this->row(
                date: $collection->collection_date ?? $collection->created_at ?? now(),
                type: 'collection',
                typeLabel: 'Collection',
                reference: $collection->collection_no,
                description: "{$customerName} · {$method}",
                debit: $amount,
                status: 'collected',
                url: Route::has('dsrs.ledger') ? route('dsrs.ledger', $profile) : null,
                meta: [
                    'id' => $collection->id,
                    'customer' => $customerName,
                    'method' => $collection->method instanceof PaymentMethod ? $collection->method->value : $collection->method,
                    'affects_cash' => true,
                ],
            );
        }

        $deposits = $this->applyDateRange(
            DsrCashDeposit::query()
                ->where('dsr_profile_id', $profile->id)
                ->with('account:id,name'),
            'deposit_date',
            $from,
            $to,
        )->latest('deposit_date')->limit($sourceLimit)->get();

        foreach ($deposits as $deposit) {
            $amount = MoneyMath::round((string) $deposit->amount);
            $canManageDeposits = Auth::user()?->can('dsr-settlements.manage') ?? false;

            $rows[] = $this->row(
                date: $deposit->deposit_date ?? $deposit->created_at ?? now(),
                type: 'deposit',
                typeLabel: 'Cash Deposit',
                reference: $deposit->reference_no,
                description: 'Office deposit · '.($deposit->account?->name ?? 'Cash account'),
                credit: $amount,
                status: (string) $deposit->status,
                url: $canManageDeposits && Route::has('dsrs.deposits.queue') ? route('dsrs.deposits.queue') : null,
                value: $amount,
                meta: [
                    'id' => $deposit->id,
                    'account' => $deposit->account?->name,
                    'approved' => $deposit->status === 'approved',
                    // A pending deposit has not moved cash yet, so it is shown
                    // as a commitment without reducing the running balance.
                    'affects_cash' => $deposit->status === 'approved',
                ],
            );
        }

        $cashMovements = $this->applyDateRange(
            DsrCashMovement::query()
                ->where('dsr_profile_id', $profile->id)
                ->whereNotIn('type', ['collection', 'deposit'])
                ->with('deposit:id,reference_no'),
            'movement_date',
            $from,
            $to,
        )->latest('movement_date')->limit($sourceLimit)->get();

        $linkedCarryDepositIds = $cashMovements
            ->where('type', 'due_carry_forward')
            ->pluck('dsr_cash_deposit_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach ($cashMovements as $movement) {
            $amount = MoneyMath::round((string) $movement->amount);
            $isCarryForward = $movement->type === 'due_carry_forward';
            $isCashIn = MoneyMath::gt($amount, '0.00');

            $rows[] = $this->row(
                date: $movement->movement_date ?? $movement->created_at ?? now(),
                type: $isCarryForward ? 'due_carry_forward' : 'cash_'.(string) $movement->type,
                typeLabel: $isCarryForward ? 'Cash → Due' : ucfirst(str_replace('_', ' ', (string) $movement->type)),
                reference: $movement->deposit?->reference_no,
                description: $isCarryForward
                    ? 'Undeposited cash carried forward to representative due'
                    : ($movement->note ?: 'Cash custody adjustment'),
                debit: $isCashIn ? $amount : '0.00',
                credit: $isCashIn ? '0.00' : $this->absolute($amount),
                dueChange: $isCarryForward ? $this->absolute($amount) : '0.00',
                status: $isCarryForward ? 'carried_forward' : 'cash_adjustment',
                value: $this->absolute($amount),
                meta: [
                    'id' => $movement->id,
                    'dsr_cash_deposit_id' => $movement->dsr_cash_deposit_id,
                    'affects_cash' => true,
                ],
            );
        }

        $dueMovements = $this->applyDateRange(
            DsrDueMovement::query()
                ->where('dsr_profile_id', $profile->id)
                ->with('deposit:id,reference_no'),
            'movement_date',
            $from,
            $to,
        )->latest('movement_date')->limit($sourceLimit)->get();

        foreach ($dueMovements as $due) {
            if ($due->type === 'carry_forward'
                && $due->dsr_cash_deposit_id !== null
                && in_array((int) $due->dsr_cash_deposit_id, $linkedCarryDepositIds, true)) {
                continue;
            }

            $amount = MoneyMath::round((string) $due->amount);
            $isSettlement = $due->type === 'deposit_settlement';
            $isCarryForward = $due->type === 'carry_forward';

            $rows[] = $this->row(
                date: $due->movement_date ?? $due->created_at ?? now(),
                type: match (true) {
                    $isCarryForward => 'due_carry_forward',
                    $isSettlement => 'due_settlement',
                    default => 'due_adjustment',
                },
                typeLabel: match (true) {
                    $isCarryForward => 'Due Carried Forward',
                    $isSettlement => 'Due Settled',
                    default => 'Due Adjustment',
                },
                reference: $due->deposit?->reference_no,
                description: $isCarryForward
                    ? 'Representative due carried forward'
                    : ($isSettlement ? 'Due settled against a cash deposit' : ($due->note ?: 'Representative due adjustment')),
                dueChange: $isSettlement ? '-'.$this->absolute($amount) : $amount,
                status: $isSettlement ? 'settled' : 'due',
                value: $this->absolute($amount),
                meta: [
                    'id' => $due->id,
                    'due_type' => $due->type,
                    'affects_cash' => false,
                ],
            );
        }

        $invoices = $this->applyDateRange(
            SalesInvoice::query()
                ->where('dsr_profile_id', $profile->id)
                ->where('status', SalesInvoiceStatus::Posted)
                ->with(['customer:id,name', 'items:id,sales_invoice_id,quantity']),
            'invoice_date',
            $from,
            $to,
        )->latest('invoice_date')->limit($sourceLimit)->get();

        foreach ($invoices as $invoice) {
            $customerName = $invoice->customer?->name ?? 'Walk-in retailer';
            $quantity = (int) $invoice->items->sum('quantity');

            $rows[] = $this->row(
                date: $invoice->invoice_date ?? $invoice->posted_at ?? $invoice->created_at ?? now(),
                type: 'sale',
                typeLabel: 'Field Sale',
                reference: $invoice->invoice_no,
                description: "{$customerName} · ".ucfirst((string) ($invoice->sale_channel ?? 'field')),
                quantity: $quantity,
                value: MoneyMath::round((string) $invoice->grand_total),
                status: 'posted',
                url: Route::has('dsrs.invoices.show') ? route('dsrs.invoices.show', [$profile, $invoice]) : null,
                meta: [
                    'id' => $invoice->id,
                    'due_amount' => MoneyMath::round((string) $invoice->due_amount),
                    'affects_cash' => false,
                ],
            );
        }

        $stockMovements = $this->applyDateRange(
            DsrStockMovement::query()
                ->where('dsr_profile_id', $profile->id)
                ->whereIn('type', ['issue', 'sale', 'return', 'sale_return', 'damaged', 'adjustment'])
                ->with('unit.product'),
            'movement_date',
            $from,
            $to,
        )->latest('movement_date')->limit($sourceLimit)->get();

        foreach ($stockMovements as $movement) {
            $quantity = (int) $movement->quantity;
            $unitValue = MoneyMath::round((string) $movement->unit_value);
            $value = MoneyMath::mul((string) $quantity, $unitValue);
            $productName = $movement->unit?->displayName() ?? 'Product';

            $rows[] = $this->row(
                date: $movement->movement_date ?? $movement->created_at ?? now(),
                type: 'stock_'.$movement->type,
                typeLabel: match ($movement->type) {
                    'issue' => 'Stock Issued',
                    'sale' => 'Stock Sold',
                    'return' => 'Stock Returned',
                    'sale_return' => 'Customer Return',
                    'damaged' => 'Damaged Stock',
                    default => 'Stock Adjustment',
                },
                reference: $movement->issue_reference ?? $movement->note,
                description: $productName,
                quantity: $quantity,
                value: $value,
                status: match ($movement->type) {
                    'issue' => 'received',
                    'sale' => 'sold',
                    'return' => 'returned',
                    'sale_return' => 'restored',
                    'damaged' => 'damaged',
                    default => 'adjusted',
                },
                meta: [
                    'id' => $movement->id,
                    'movement_type' => $movement->type,
                    'affects_cash' => false,
                ],
            );
        }

        // Ascending first so the running cash and due balances accumulate in
        // transaction order; the display list is reversed afterwards.
        usort($rows, fn (array $a, array $b): int => $a['date']->getTimestamp() <=> $b['date']->getTimestamp());

        $runningCash = '0.00';
        $runningDue = '0.00';

        foreach ($rows as $index => $row) {
            if ($row['meta']['affects_cash'] ?? false) {
                $runningCash = MoneyMath::add($runningCash, $row['debit']);
                $runningCash = MoneyMath::sub($runningCash, $row['credit']);
            }

            $runningDue = MoneyMath::add($runningDue, $row['due_change']);

            $rows[$index]['running_cash'] = $runningCash;
            $rows[$index]['running_due'] = $runningDue;
        }

        $rows = array_slice(array_reverse($rows), 0, $limit);

        return [
            'rows' => $rows,
            'totals' => $this->summary($profile, $from, $to),
        ];
    }

    /**
     * Build summary rows keyed by representative id.
     *
     * @param  EloquentCollection<int, DsrProfile>  $profiles
     * @return array<int, array<string, string|int>>
     */
    private function summariesFor(EloquentCollection $profiles, ?string $from, ?string $to): array
    {
        $ids = $profiles->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $collections = $this->applyDateRange(
            CustomerCollection::query()->whereIn('dsr_profile_id', $ids),
            'collection_date',
            $from,
            $to,
        )
            ->selectRaw("dsr_profile_id, SUM(amount) as total, SUM(CASE WHEN method = '".PaymentMethod::Cash->value."' THEN amount ELSE 0 END) as cash_total, COUNT(*) as entry_count")
            ->groupBy('dsr_profile_id')
            ->get()
            ->keyBy('dsr_profile_id');

        $deposits = $this->applyDateRange(
            DsrCashDeposit::query()->whereIn('dsr_profile_id', $ids),
            'deposit_date',
            $from,
            $to,
        )
            ->selectRaw('dsr_profile_id, status, SUM(amount) as total, COUNT(*) as entry_count')
            ->groupBy('dsr_profile_id', 'status')
            ->get()
            ->groupBy('dsr_profile_id');

        $cashMovements = DsrCashMovement::query()
            ->whereIn('dsr_profile_id', $ids)
            ->selectRaw('dsr_profile_id, SUM(amount) as total')
            ->groupBy('dsr_profile_id')
            ->get()
            ->keyBy('dsr_profile_id');

        $dueMovements = DsrDueMovement::query()
            ->whereIn('dsr_profile_id', $ids)
            ->selectRaw('dsr_profile_id, SUM(amount) as total')
            ->groupBy('dsr_profile_id')
            ->get()
            ->keyBy('dsr_profile_id');

        $invoices = $this->applyDateRange(
            SalesInvoice::query()
                ->whereIn('dsr_profile_id', $ids)
                ->where('status', SalesInvoiceStatus::Posted),
            'invoice_date',
            $from,
            $to,
        )
            ->selectRaw('dsr_profile_id, COUNT(*) as entry_count, SUM(grand_total) as total, SUM(due_amount) as due_total')
            ->groupBy('dsr_profile_id')
            ->get()
            ->keyBy('dsr_profile_id');

        $stockMovements = $this->applyDateRange(
            DsrStockMovement::query()->whereIn('dsr_profile_id', $ids),
            'movement_date',
            $from,
            $to,
        )
            ->selectRaw("dsr_profile_id, SUM(CASE WHEN type = 'issue' THEN quantity ELSE 0 END) as received_units, SUM(CASE WHEN type = 'sale' THEN ABS(quantity) ELSE 0 END) as sold_units")
            ->groupBy('dsr_profile_id')
            ->get()
            ->keyBy('dsr_profile_id');

        $heldMovements = DsrStockMovement::query()
            ->whereIn('dsr_profile_id', $ids)
            ->selectRaw('dsr_profile_id, unit_id, SUM(quantity) as quantity, SUM(quantity * unit_value) as value')
            ->groupBy('dsr_profile_id', 'unit_id')
            ->havingRaw('SUM(quantity) > 0')
            ->get()
            ->groupBy('dsr_profile_id');

        $custodyAccounts = $this->custodyAccounts($profiles);

        $summaries = [];

        foreach ($profiles as $profile) {
            $profileId = (int) $profile->id;
            $collection = $collections->get($profileId);
            $profileDeposits = $deposits->get($profileId, collect());
            $approvedDeposits = $profileDeposits->firstWhere('status', 'approved');
            $pendingDeposits = $profileDeposits->firstWhere('status', 'pending');
            $invoice = $invoices->get($profileId);
            $stock = $stockMovements->get($profileId);
            $held = $heldMovements->get($profileId, collect());

            $approvedTotal = MoneyMath::round((string) ($approvedDeposits?->total ?? 0));
            $pendingTotal = MoneyMath::round((string) ($pendingDeposits?->total ?? 0));
            $cashInHand = MoneyMath::max('0.00', MoneyMath::round((string) ($cashMovements->get($profileId)?->total ?? 0)));
            $dueBalance = MoneyMath::max('0.00', MoneyMath::round((string) ($dueMovements->get($profileId)?->total ?? 0)));
            $availableCash = MoneyMath::max(
                '0.00',
                MoneyMath::sub(MoneyMath::add($cashInHand, $dueBalance), $pendingTotal),
            );

            $summaries[$profileId] = [
                'collected_total' => MoneyMath::round((string) ($collection?->total ?? 0)),
                'collected_count' => (int) ($collection?->entry_count ?? 0),
                'cash_collected' => MoneyMath::round((string) ($collection?->cash_total ?? 0)),
                'deposited_total' => $approvedTotal,
                'deposited_pending' => $pendingTotal,
                'deposit_count' => (int) $profileDeposits->sum(fn ($row): int => (int) $row->entry_count),
                'cash_in_hand' => $cashInHand,
                'due_balance' => $dueBalance,
                'available_cash' => $availableCash,
                'retailer_due' => MoneyMath::round((string) ($invoice?->due_total ?? 0)),
                'sales_count' => (int) ($invoice?->entry_count ?? 0),
                'sales_total' => MoneyMath::round((string) ($invoice?->total ?? 0)),
                'products_sold_units' => (int) ($stock?->sold_units ?? 0),
                'products_held_units' => (int) $held->sum(fn ($row): int => (int) $row->quantity),
                'products_held_value' => MoneyMath::round((string) $held->sum(fn ($row): float => (float) $row->value)),
                'stock_received_units' => (int) ($stock?->received_units ?? 0),
                'custody_account_balance' => MoneyMath::round((string) ($custodyAccounts[$profile->dsr_no] ?? 0)),
            ];
        }

        return $summaries;
    }

    /**
     * Current custody account balances keyed by DSR number.
     *
     * @param  EloquentCollection<int, DsrProfile>  $profiles
     * @return array<string, string>
     */
    private function custodyAccounts(EloquentCollection $profiles): array
    {
        $names = $profiles
            ->pluck('dsr_no')
            ->filter()
            ->map(fn (string $dsrNo): string => "Representative Cash Custody — {$dsrNo}")
            ->values()
            ->all();

        if ($names === []) {
            return [];
        }

        return Account::query()
            ->whereIn('name', $names)
            ->pluck('current_balance', 'name')
            ->mapWithKeys(fn ($balance, string $name): array => [
                str_replace('Representative Cash Custody — ', '', $name) => MoneyMath::round((string) $balance),
            ])
            ->all();
    }

    /**
     * @return Builder<CustomerCollection|DsrCashDeposit|DsrDueMovement|SalesInvoice|DsrStockMovement>
     */
    private function applyDateRange(Builder $query, string $column, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from !== null && $from !== '', fn (Builder $builder): Builder => $builder->where($column, '>=', $from.' 00:00:00'))
            ->when($to !== null && $to !== '', fn (Builder $builder): Builder => $builder->where($column, '<=', $to.' 23:59:59'));
    }

    /**
     * Return the absolute value of a two-decimal money string.
     */
    private function absolute(string $amount): string
    {
        return str_starts_with($amount, '-') ? substr($amount, 1) : $amount;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{date: Carbon, type: string, type_label: string, reference: ?string, description: string, debit: string, credit: string, due_change: string, quantity: ?int, value: ?string, status: string, url: ?string, running_cash: string, running_due: string, meta: array<string, mixed>}
     */
    private function row(
        \DateTimeInterface $date,
        string $type,
        string $typeLabel,
        ?string $reference,
        string $description,
        string $debit = '0.00',
        string $credit = '0.00',
        string $dueChange = '0.00',
        ?int $quantity = null,
        ?string $value = null,
        string $status = 'recorded',
        ?string $url = null,
        array $meta = [],
    ): array {
        return [
            'date' => Carbon::instance($date),
            'type' => $type,
            'type_label' => $typeLabel,
            'reference' => $reference,
            'description' => $description,
            'debit' => $debit,
            'credit' => $credit,
            'due_change' => $dueChange,
            'quantity' => $quantity,
            'value' => $value,
            'status' => $status,
            'url' => $url,
            'running_cash' => '0.00',
            'running_due' => '0.00',
            'meta' => $meta,
        ];
    }
}
