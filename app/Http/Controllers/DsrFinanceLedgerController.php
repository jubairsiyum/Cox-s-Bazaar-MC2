<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DsrProfile;
use App\Services\DsrFinanceLedgerService;
use App\Services\MoneyMath;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DsrFinanceLedgerController extends Controller
{
    public function index(Request $request, DsrFinanceLedgerService $ledger): View
    {
        $this->authorize('viewAny', DsrProfile::class);

        $dates = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $dates['from'] ?? null;
        $to = $dates['to'] ?? null;

        $rows = $ledger->overview($from, $to);

        if (! $request->user()->isSuperAdmin() && ! $request->user()->can('dsr.manage')) {
            $rows = $rows
                ->filter(fn (array $row): bool => (int) $row['profile']->user_id === (int) $request->user()->id)
                ->values();
        }

        return view('dsr.finance-index', [
            'rows' => $rows,
            'from' => $from,
            'to' => $to,
            'totals' => $this->totals($rows),
        ]);
    }

    public function show(Request $request, DsrProfile $dsr, DsrFinanceLedgerService $ledger): View
    {
        $this->authorize('view', $dsr);

        $dates = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $dates['from'] ?? null;
        $to = $dates['to'] ?? null;

        $dsr->loadMissing('user');
        $entries = $ledger->entries($dsr, $from, $to);

        return view('dsr.finance-ledger', [
            'dsr' => $dsr,
            'summary' => $entries['totals'],
            'rows' => $entries['rows'],
            'totals' => $entries['totals'],
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * Aggregate the per-representative overview rows into page-level KPI totals.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, string|int>
     */
    private function totals(Collection $rows): array
    {
        $totals = [
            'collected_total' => '0.00',
            'deposited_total' => '0.00',
            'deposited_pending' => '0.00',
            'cash_in_hand' => '0.00',
            'due_balance' => '0.00',
            'retailer_due' => '0.00',
            'sales_total' => '0.00',
            'products_sold_units' => 0,
            'products_held_units' => 0,
        ];

        foreach ($rows as $row) {
            foreach (['collected_total', 'deposited_total', 'deposited_pending', 'cash_in_hand', 'due_balance', 'retailer_due', 'sales_total'] as $key) {
                $totals[$key] = MoneyMath::add($totals[$key], (string) ($row[$key] ?? '0.00'));
            }

            $totals['products_sold_units'] += (int) ($row['products_sold_units'] ?? 0);
            $totals['products_held_units'] += (int) ($row['products_held_units'] ?? 0);
        }

        return $totals;
    }
}
