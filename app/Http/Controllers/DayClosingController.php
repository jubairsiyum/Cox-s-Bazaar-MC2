<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\DayClosedException;
use App\Models\DayClosing;
use App\Models\Location;
use App\Services\BranchScope;
use App\Services\CsvExportService;
use App\Services\DayClosingService;
use App\Services\MoneyMath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DayClosingController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', DayClosing::class);

        $user = $request->user();
        $query = DayClosing::query()->with(['location', 'closedBy', 'reopenedBy']);

        if (BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            $query->where('location_id', $branchId);
        } else {
            if ($request->filled('location_id')) {
                $query->where('location_id', (int) $request->input('location_id'));
            }
        }

        if ($request->filled('status') && in_array($request->string('status')->toString(), ['closed', 'reopened'], true)) {
            $query->where('status', $request->string('status')->toString());
        }

        $closings = $query->orderByDesc('closing_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $today = now()->toDateString();
        $todayClosingQuery = DayClosing::query()
            ->where('closing_date', '>=', $today)
            ->where('closing_date', '<', Carbon::parse($today)->addDay()->toDateString())
            ->where('status', 'closed');

        if (BranchScope::isRestricted($user)) {
            $todayClosingQuery->where('location_id', BranchScope::locationId($user));
        }

        $compliance = DayClosingService::getTodayBranchCompliance($today, $user);

        $isTodayClosed = BranchScope::isUnrestricted($user)
            ? ($compliance['total_branches'] > 0 && $compliance['unclosed_count'] === 0)
            : $todayClosingQuery->exists();

        $todayClosing = (clone $todayClosingQuery)->with(['closedBy', 'location'])->first();

        // For branch managers: compute rich single-branch daily summary
        $branchSummary = null;
        if (BranchScope::isRestricted($user)) {
            $branchId = BranchScope::locationId($user);
            if ($branchId !== null) {
                $payable = DayClosingService::getPayableToHqSummary($branchId);
                $calcSummary = DayClosingService::calculateSummary($branchId, $today);
                $location = Location::query()->find($branchId);

                $branchSummary = [
                    'location' => $location,
                    'is_closed' => $isTodayClosed,
                    'closing' => $todayClosing,
                    'today_sales' => (float) $calcSummary['cash_sales'],
                    'remitted_amount' => (float) $payable['transferred_to_hq'],
                    'remaining_payable' => (float) $payable['left_amount'],
                    'system_cash' => (float) $calcSummary['system_cash'],
                    'counted_cash' => $todayClosing ? (float) $todayClosing->counted_cash : 0.0,
                    'variance' => $todayClosing ? (float) $todayClosing->variance : 0.0,
                    'variance_status' => $todayClosing ? $todayClosing->variance_status : null,
                    'caption' => $payable['caption'],
                ];
            }
        }

        return view('day-closings.index', [
            'closings' => $closings,
            'isSuperAdmin' => $user->isSuperAdmin(),
            'isTodayClosed' => $isTodayClosed,
            'todayClosing' => $todayClosing,
            'branchSummary' => $branchSummary,
            'compliance' => $compliance,
            'locations' => BranchScope::isUnrestricted($user) ? Location::query()->active()->orderBy('name')->get() : collect(),
        ]);
    }

    /**
     * Export daily cash closings as a professional CSV honoring branch isolation and filters.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', DayClosing::class);

        $user = $request->user();
        $query = DayClosing::query()->with(['location', 'closedBy', 'reopenedBy']);

        if (BranchScope::isRestricted($user)) {
            $query->where('location_id', BranchScope::locationId($user));
        } elseif ($request->filled('location_id')) {
            $query->where('location_id', (int) $request->input('location_id'));
        }

        if ($request->filled('status') && in_array($request->string('status')->toString(), ['closed', 'reopened'], true)) {
            $query->where('status', $request->string('status')->toString());
        }

        $closings = $query->orderByDesc('closing_date')->orderByDesc('id')->get();

        $activeFilters = [];
        if ($request->filled('location_id') && BranchScope::isUnrestricted($user)) {
            $locName = Location::query()->whereKey((int) $request->input('location_id'))->value('name');
            if ($locName !== null) {
                $activeFilters[] = 'Branch: '.$locName;
            }
        }
        if ($request->filled('status')) {
            $activeFilters[] = 'Status: '.ucfirst($request->string('status')->toString());
        }

        $scopeLabel = BranchScope::isRestricted($user)
            ? (Location::query()->whereKey(BranchScope::locationId($user))->value('name') ?? 'Assigned Branch')
            : 'All Branches';

        $filename = 'day_closings_'.($activeFilters !== [] ? 'filtered_' : 'all_').now()->format('Y-m-d_His').'.csv';

        return CsvExportService::stream(
            $filename,
            'DAILY CASH CLOSING REPORT',
            [
                ['Generated At', now()->format('d M Y, h:i A'), 'Generated By', (string) ($user?->name ?? 'System')],
                ['Branch Scope', $scopeLabel, 'Active Filters', $activeFilters !== [] ? implode(' | ', $activeFilters) : 'None (All Closings)'],
                ['Total Records', (string) $closings->count()],
            ],
            function ($out) use ($closings): void {
                fputcsv($out, [
                    '#',
                    'Closing Date',
                    'Branch',
                    'Opening Cash (BDT)',
                    'Cash Sales (BDT)',
                    'Cash Collections (BDT)',
                    'Cash Expenses (BDT)',
                    'Expected Cash (BDT)',
                    'Counted Cash (BDT)',
                    'Variance (BDT)',
                    'Variance Status',
                    'Status',
                    'Closed By',
                    'Closed At',
                    'Note',
                ]);

                $totalSales = '0.00';
                $totalCollections = '0.00';
                $totalExpenses = '0.00';
                $totalExpected = '0.00';
                $totalCounted = '0.00';
                $totalVariance = '0.00';

                foreach ($closings as $idx => $closing) {
                    $sales = MoneyMath::clean((string) $closing->cash_sales);
                    $collections = MoneyMath::clean((string) $closing->cash_collections);
                    $expenses = MoneyMath::clean((string) $closing->cash_expenses);
                    $expected = MoneyMath::clean((string) $closing->expected_cash);
                    $counted = MoneyMath::clean((string) $closing->counted_cash);
                    $variance = MoneyMath::clean((string) $closing->variance);

                    $totalSales = MoneyMath::add($totalSales, $sales);
                    $totalCollections = MoneyMath::add($totalCollections, $collections);
                    $totalExpenses = MoneyMath::add($totalExpenses, $expenses);
                    $totalExpected = MoneyMath::add($totalExpected, $expected);
                    $totalCounted = MoneyMath::add($totalCounted, $counted);
                    $totalVariance = MoneyMath::add($totalVariance, $variance);

                    fputcsv($out, [
                        (string) ($idx + 1),
                        $closing->closing_date?->format('Y-m-d') ?? '',
                        CsvExportService::safe($closing->location?->name ?? ''),
                        MoneyMath::clean((string) $closing->opening_cash),
                        $sales,
                        $collections,
                        $expenses,
                        $expected,
                        $counted,
                        $variance,
                        ucfirst((string) ($closing->variance_status ?? 'exact')),
                        ucfirst((string) $closing->status),
                        CsvExportService::safe($closing->closedBy?->name ?? ''),
                        $closing->closed_at?->format('Y-m-d H:i') ?? '',
                        CsvExportService::safe($closing->note ?? ''),
                    ]);
                }

                fputcsv($out, []);
                fputcsv($out, [
                    '',
                    'GRAND TOTAL',
                    $closings->count().' Closings',
                    '',
                    $totalSales,
                    $totalCollections,
                    $totalExpenses,
                    $totalExpected,
                    $totalCounted,
                    $totalVariance,
                    '',
                    '',
                    '',
                    '',
                    '',
                ]);
            }
        );
    }

    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('create', DayClosing::class);

        $user = $request->user();

        if ($request->filled('location_id') && ! BranchScope::canAccess($user, $request->input('location_id'))) {
            abort(403, 'You can only close the day for your own branch.');
        }

        $locationId = BranchScope::locationId($user);

        if ($locationId === null && BranchScope::isUnrestricted($user)) {
            $mainWarehouseId = Location::mainWarehouse()?->id;

            $defaultLocationId = Location::query()
                ->active()
                ->when($mainWarehouseId !== null, fn ($q) => $q->where('id', '!=', $mainWarehouseId))
                ->whereNotIn('name', [Location::MAIN_WAREHOUSE_NAME, 'Main Warehouse'])
                ->orderBy('name')
                ->value('id')
                ?? Location::query()->active()->value('id')
                ?? 1;

            $locationId = (int) $request->input('location_id', $defaultLocationId);
        }

        abort_if($locationId === null, 403, 'You must be assigned to a branch location to close the day.');

        $date = $request->input('closing_date', now()->toDateString());
        $existing = DayClosing::query()
            ->where('location_id', $locationId)
            ->where('closing_date', '>=', $date)
            ->where('closing_date', '<', Carbon::parse($date)->addDay()->toDateString())
            ->first();

        // If today is already closed and locked, redirect back to index
        if ($existing && $existing->status === 'closed' && ! $user->isSuperAdmin()) {
            return redirect()->route('day-closings.index')
                ->with('error', "Business day for {$date} is already closed and locked. Contact Super Admin to reopen.");
        }

        $summary = DayClosingService::calculateSummary($locationId, $date);

        return view('day-closings.create', [
            'location' => Location::query()->findOrFail($locationId),
            'locations' => BranchScope::isUnrestricted($user) ? Location::query()->active()->orderBy('name')->get() : collect(),
            'closingDate' => $date,
            'summary' => $summary,
            'existing' => $existing,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', DayClosing::class);

        $user = $request->user();
        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'closing_date' => ['required', 'date'],
            'counted_cash' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if (! BranchScope::canAccess($user, $validated['location_id'])) {
            return back()->withInput()->with('error', 'You can only close the day for your own branch.');
        }

        try {
            $closing = DayClosingService::closeDay(
                (int) $validated['location_id'],
                $validated['closing_date'],
                $validated['counted_cash'],
                $user,
                $validated['note'] ?? null
            );
        } catch (DayClosedException $exception) {
            return redirect()->route('day-closings.index')
                ->with('error', $exception->getMessage());
        }

        $varianceText = (float) $closing->variance != 0.0
            ? ' with variance: ৳'.number_format((float) $closing->variance, 2)
            : ' with exact zero variance.';

        return redirect()->route('day-closings.index')
            ->with('success', "Day {$closing->closing_date->format('d M Y')} closed successfully{$varianceText}");
    }

    public function reopen(Request $request, DayClosing $dayClosing): RedirectResponse
    {
        $this->authorize('reopen', $dayClosing);

        abort_unless($dayClosing->closing_date->isToday(), 403, 'Historical past days are permanently locked and cannot be reopened.');

        $validated = $request->validate([
            'reopen_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        DayClosingService::reopenDay($dayClosing, $request->user(), $validated['reopen_reason']);

        return redirect()->route('day-closings.index')
            ->with('success', "Day {$dayClosing->closing_date->format('d M Y')} has been reopened by Super Admin.");
    }
}
