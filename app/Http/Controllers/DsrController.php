<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SalesInvoiceStatus;
use App\Enums\StockTransferStatus;
use App\Exceptions\InsufficientStockException;
use App\Helpers\Money;
use App\Http\Requests\Dsr\StoreDsrCollectionRequest;
use App\Http\Requests\Dsr\StoreDsrDepositRequest;
use App\Http\Requests\Dsr\StoreDsrIssueRequest;
use App\Http\Requests\Dsr\StoreDsrSaleRequest;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\DsrCashDeposit;
use App\Models\DsrCashMovement;
use App\Models\DsrDueMovement;
use App\Models\DsrProfile;
use App\Models\DsrRetailer;
use App\Models\DsrSettlement;
use App\Models\DsrStockMovement;
use App\Models\Location;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\CustomerCollectionService;
use App\Services\DsrNotifier;
use App\Services\DsrOperationsService;
use App\Services\InvoicePdfService;
use App\Services\MoneyMath;
use App\Services\NumberingService;
use App\Services\SalesInvoiceService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DsrController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', DsrProfile::class);
        $baseProfileQuery = DsrProfile::query()
            ->when(
                ! $request->user()->isSuperAdmin() && ! $request->user()->can('dsr.manage') && ! $request->user()->can('dsr-settlements.manage'),
                fn ($query) => $query->where('user_id', $request->user()->id)
            );

        $profiles = (clone $baseProfileQuery)
            ->with('user')
            ->withCount('retailers')
            ->withSum(['salesInvoices as posted_sales_total' => fn ($invoices) => $invoices->where('status', SalesInvoiceStatus::Posted)], 'grand_total')
            ->withSum('collections', 'amount')
            ->withSum('collections as collected_total', 'amount')
            ->withSum('cashMovements as cash_held', 'amount')
            ->withSum('dueMovements as due_balance', 'amount')
            ->withSum(['cashDeposits as approved_deposits_total' => fn ($deposits) => $deposits->where('status', 'approved')], 'amount')
            ->withSum(['cashDeposits as pending_deposits_total' => fn ($deposits) => $deposits->where('status', 'pending')], 'amount')
            ->withSum(['stockMovements as received_stock_quantity' => fn ($movements) => $movements->where('type', 'issue')], 'quantity')
            ->withSum(['stockMovements as sold_stock_quantity' => fn ($movements) => $movements->where('type', 'sale')], 'quantity')
            ->withSum('stockMovements as remaining_stock_quantity', 'quantity')
            ->orderBy('dsr_no')
            ->paginate(25);

        $profileMeta = (clone $baseProfileQuery)->get(['id', 'dsr_no', 'representative_type', 'status']);
        $profileIds = $profileMeta->pluck('id');
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $nextMonthStart = now()->startOfMonth()->addMonth()->toDateString();

        $representativeAccounts = $profileMeta
            ->pluck('dsr_no')
            ->map(fn (string $number): string => "Representative Cash Custody — {$number}");

        $salesTotals = $profileIds->isEmpty()
            ? null
            : SalesInvoice::query()
                ->whereIn('dsr_profile_id', $profileIds)
                ->where('status', SalesInvoiceStatus::Posted)
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN invoice_date >= ? AND invoice_date < ? THEN grand_total ELSE 0 END), 0) as sales_today, '.
                    'COALESCE(SUM(CASE WHEN invoice_date >= ? AND invoice_date < ? THEN grand_total ELSE 0 END), 0) as sales_month, '.
                    'COALESCE(SUM(due_amount), 0) as retailer_due',
                    [$today, $tomorrow, $monthStart, $nextMonthStart]
                )
                ->first();

        $representativeCustody = $representativeAccounts->isEmpty()
            ? 0.0
            : (float) Account::query()->whereIn('name', $representativeAccounts)->sum('current_balance');
        $representativeCash = $profileIds->isEmpty()
            ? 0.0
            : max(0.0, (float) DsrCashMovement::query()->whereIn('dsr_profile_id', $profileIds)->sum('amount'));
        $representativeDue = $profileIds->isEmpty()
            ? '0.00'
            : MoneyMath::max('0.00', (string) DsrDueMovement::query()->whereIn('dsr_profile_id', $profileIds)->sum('amount'));
        $pendingDeposits = $profileIds->isEmpty()
            ? 0.0
            : (float) DsrCashDeposit::query()->whereIn('dsr_profile_id', $profileIds)->where('status', 'pending')->sum('amount');

        $metrics = [
            'sales_today' => (float) ($salesTotals?->sales_today ?? 0),
            'sales_month' => (float) ($salesTotals?->sales_month ?? 0),
            'collections_today' => $profileIds->isEmpty()
                ? 0
                : CustomerCollection::query()
                    ->whereIn('dsr_profile_id', $profileIds)
                    ->where('collection_date', '>=', $today)
                    ->where('collection_date', '<', $tomorrow)
                    ->sum('amount'),
            'pending_deposits' => $pendingDeposits,
            'stock_value' => $profileIds->isEmpty()
                ? 0
                : DsrStockMovement::query()->whereIn('dsr_profile_id', $profileIds)->selectRaw('COALESCE(SUM(quantity * unit_value), 0) as value')->value('value'),
            'retailer_due' => (float) ($salesTotals?->retailer_due ?? 0),
            'cash_held' => $representativeCash,
            'custody_balance' => $representativeCustody,
            'dsr_due' => (float) $representativeDue,
            'total_collected' => $profileIds->isEmpty()
                ? 0
                : CustomerCollection::query()->whereIn('dsr_profile_id', $profileIds)->sum('amount'),
            'total_deposited' => $profileIds->isEmpty()
                ? 0
                : DsrCashDeposit::query()->whereIn('dsr_profile_id', $profileIds)->where('status', 'approved')->sum('amount'),
            'available_cash' => (float) MoneyMath::max('0.00', MoneyMath::sub(
                MoneyMath::add($representativeCash, $representativeDue),
                $pendingDeposits,
            )),
            'pending_settlements' => $profileIds->isEmpty()
                ? 0
                : DsrSettlement::query()->whereIn('dsr_profile_id', $profileIds)->whereIn('status', ['submitted', 'under_review'])->count(),
            'pending_stock_transfers' => $profileIds->isEmpty()
                ? 0
                : StockTransfer::query()->whereIn('to_dsr_profile_id', $profileIds)->whereIn('status', [StockTransferStatus::Draft, StockTransferStatus::InTransit])->count(),
            'total_dsrs' => $profileMeta->where('representative_type', 'dsr')->count(),
            'total_srs' => $profileMeta->where('representative_type', 'sr')->count(),
            'active_representatives' => $profileMeta->where('status', 'active')->count(),
        ];

        $retailerBalances = collect();
        $recentCollections = collect();
        $movementTimeline = collect();

        if ($request->user()->isFieldRepresentative() && $profiles->count() === 1) {
            /** @var DsrProfile $repProfile */
            $repProfile = $profiles->first();
            $retailerBalances = $this->retailerBalancesFor($repProfile);
            $recentCollections = $repProfile->collections()
                ->with(['customer', 'allocations.salesInvoice'])
                ->latest('collection_date')
                ->latest('id')
                ->limit(10)
                ->get();
            $movementTimeline = app(DsrOperationsService::class)->presentStockMovementTimeline($repProfile, $request->user(), 15);
        }

        return view('dsr.index', [
            'profiles' => $profiles,
            'metrics' => $metrics,
            'hasRepresentativeProfile' => $request->user()->dsrProfile()->exists(),
            'retailerBalances' => $retailerBalances,
            'recentCollections' => $recentCollections,
            'movementTimeline' => $movementTimeline,
        ]);
    }

    public function incomingTransfers(Request $request, DsrProfile $dsr): View
    {
        $this->authorize('view', $dsr);

        $transfers = StockTransfer::query()
            ->where('to_dsr_profile_id', $dsr->id)
            ->whereIn('status', [StockTransferStatus::Draft, StockTransferStatus::InTransit])
            ->with([
                'fromLocation:id,name',
                'items.unit.product',
                'items.productUnits',
            ])
            ->withCount('items')
            ->orderByDesc('transfer_date')
            ->paginate(15);

        $operations = app(DsrOperationsService::class);
        $heldStock = $operations->currentStock($dsr);
        $receivedTransfers = StockTransfer::query()
            ->where('to_dsr_profile_id', $dsr->id)
            ->where('status', StockTransferStatus::Received)
            ->with([
                'fromLocation:id,name',
                'approver:id,name',
                'items.unit.product',
                'items.productUnits',
            ])
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('dsr.transfers', [
            'dsr' => $dsr,
            'transfers' => $transfers,
            'heldStock' => $heldStock,
            'receivedTransfers' => $receivedTransfers,
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('dsr.manage'), 403);

        return redirect()->route('users.create')->with('info', 'Create the representative as a user, then enable DSR user and assign retailers in the DSR Assignment section.');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('dsr.manage'), 403);
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'settlement_frequency' => ['nullable', 'in:daily,weekly'], 'representative_type' => ['required', 'in:dsr,sr'], 'retailer_ids' => ['nullable', 'array'], 'retailer_ids.*' => ['integer', 'exists:retailers,id']]);
        $settlementFrequency = $data['representative_type'] === 'sr' ? 'daily' : ($data['settlement_frequency'] ?? 'weekly');
        $dsr = DsrProfile::create(['user_id' => $data['user_id'], 'representative_type' => $data['representative_type'], 'settlement_frequency' => $settlementFrequency]);
        foreach ($data['retailer_ids'] ?? [] as $retailerId) {
            DsrRetailer::create(['dsr_profile_id' => $dsr->id, 'retailer_id' => $retailerId, 'assigned_from' => today()]);
        }

        return redirect()->route('dsrs.index')->with('success', "DSR {$dsr->dsr_no} created.");
    }

    public function ledger(Request $request, DsrProfile $dsr, ?string $section = null): View
    {
        $this->authorize('view', $dsr);
        $customerId = $request->integer('customer_id');
        $invoices = $dsr->salesInvoices()->with(['customer', 'creator', 'items.unit'])->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->where('status', SalesInvoiceStatus::Posted)->orderByDesc('invoice_date')->paginate(25, ['*'], 'sales_page')->withQueryString();
        $collections = $dsr->collections()->with(['customer', 'creator', 'allocations.salesInvoice'])->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->orderByDesc('collection_date')->orderByDesc('id')->paginate(25, ['*'], 'collection_page')->withQueryString();
        $collectionInvoices = SalesInvoice::query()
            ->with('customer')
            ->whereNotNull('dsr_profile_id')
            ->whereIn('customer_id', Retailer::query()->active()->whereHas('customer', fn ($query) => $query->active())->select('customer_id'))
            ->where('status', SalesInvoiceStatus::Posted)
            ->where('due_amount', '>', 0)
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->orderByDesc('invoice_date')
            ->limit(100)
            ->get();
        $operations = app(DsrOperationsService::class);
        $stock = $operations->currentStock($dsr);
        $stockMovements = $operations->recentStockMovements($dsr);
        $movementTimeline = $operations->presentStockMovementTimeline($dsr, $request->user());
        $incomingTransfers = StockTransfer::query()
            ->where('to_dsr_profile_id', $dsr->id)
            ->whereIn('status', [StockTransferStatus::Draft, StockTransferStatus::InTransit])
            ->with(['fromLocation:id,name', 'items.unit.product'])
            ->latest('transfer_date')
            ->get();
        $stockReturns = $dsr->stockReturns()->with(['items.unit.product', 'approver', 'rejecter'])->latest('requested_at')->limit(10)->get();
        $recentDeposits = $dsr->cashDeposits()->with('account')->latest('deposit_date')->limit(10)->get();

        $customers = $this->retailersFor($dsr);

        $locations = $dsr->isDsr() || $dsr->isSr()
            ? collect([Location::mainWarehouse()])->filter()->values()
            : Location::query()->active()->orderBy('name')->get();

        // Issue 2.1: Use availableRepresentativeUnits() to include stock quantities with brand filtering
        $units = $this->availableRepresentativeUnits($dsr);
        $issueUnits = Unit::query()->with('product')->orderBy('id')->get();

        // Issue 3.4: Calculate current cash held from custody account
        // Finding 4: Use DsrOperationsService::cashHeld instead of string query
        $cashHeld = $operations->cashHeld($dsr);
        $dueBalance = $operations->dueBalance($dsr);
        $availableCash = $operations->availableCash($dsr);
        $recentDueMovements = $dsr->dueMovements()->with('creator')->latest('movement_date')->latest('id')->limit(10)->get();

        // Issue 4.2: Check if representative can operate
        $canOperate = $operations->canOperate($dsr);

        $initialSection = match ($section) {
            'sale' => 'sale',
            'collection', 'collections' => 'collection',
            'retailer' => 'retailer',
            'hand-stock' => 'hand_stock',
            'stock' => 'stock',
            'deposit' => 'deposit',
            default => null,
        };
        $initialLedgerTab = $section === 'collections' && ! $request->filled('tab') ? 'collections' : null;

        return view('dsr.ledger', ['dsr' => $dsr, 'invoices' => $invoices, 'collections' => $collections, 'collectionInvoices' => $collectionInvoices, 'customers' => $customers, 'units' => $units, 'issueUnits' => $issueUnits, 'locations' => $locations, 'accounts' => Account::query()->active()->orderBy('name')->get(), 'stock' => $stock, 'stockMovements' => $stockMovements, 'movementTimeline' => $movementTimeline, 'incomingTransfers' => $incomingTransfers, 'stockReturns' => $stockReturns, 'recentDeposits' => $recentDeposits, 'cashHeld' => $cashHeld, 'dueBalance' => $dueBalance, 'availableCash' => $availableCash, 'recentDueMovements' => $recentDueMovements, 'canOperate' => $canOperate, 'initialSection' => $initialSection, 'initialLedgerTab' => $initialLedgerTab]);
    }

    public function operation(Request $request, DsrProfile $dsr): View
    {
        $this->authorize('view', $dsr);
        $section = (string) $request->route('section');
        abort_unless(in_array($section, ['sales', 'collections', 'retailer', 'stock', 'deposit'], true), 404);
        $operations = app(DsrOperationsService::class);

        $data = [
            'dsr' => $dsr,
            'section' => $section,
            'canOperate' => $operations->canOperate($dsr),
            'customers' => $this->retailersFor($dsr),
            'units' => $section === 'sales'
                ? $this->availableRepresentativeUnits($dsr)
                : Unit::query()->with('product')->orderBy('id')->get(),
            'locations' => $dsr->isDsr() || $dsr->isSr()
                ? collect([Location::mainWarehouse()])->filter()
                : Location::query()->active()->orderBy('name')->get(),
        ];

        if (in_array($section, ['sales', 'collections'], true)) {
            $data['invoices'] = $dsr->salesInvoices()->with(['customer', 'creator'])->where('status', SalesInvoiceStatus::Posted)->latest('invoice_date')->limit(25)->get();
            if ($section === 'collections') {
                $data['collections'] = $dsr->collections()
                    ->with(['customer', 'allocations.salesInvoice'])
                    ->latest('collection_date')
                    ->latest('id')
                    ->limit(15)
                    ->get();
            }
            $eligibleCustomerIds = Retailer::query()
                ->active()
                ->whereHas('customer', fn ($query) => $query->active())
                ->pluck('customer_id');
            $data['collectionInvoices'] = SalesInvoice::query()->with('customer')->whereNotNull('dsr_profile_id')->whereIn('customer_id', $eligibleCustomerIds)->where('status', SalesInvoiceStatus::Posted)->where('due_amount', '>', 0)->latest('invoice_date')->limit(100)->get();
        }

        if ($section === 'stock') {
            abort_unless($dsr->isDsr() || $dsr->isSr(), 403, 'Only field representatives have assigned-stock operations.');
            abort_unless($request->user()->id === $dsr->user_id || $request->user()->can('dsr-stock.manage') || $request->user()->can('dsr.manage'), 403, 'Assigned stock is limited to the representative and authorized warehouse users.');
            $data['stock'] = $operations->currentStock($dsr);
            $data['stockMovements'] = $operations->recentStockMovements($dsr, 20);
            $data['movementTimeline'] = $operations->presentStockMovementTimeline($dsr, $request->user(), 30);
            $data['incomingTransfers'] = StockTransfer::query()
                ->where('to_dsr_profile_id', $dsr->id)
                ->whereIn('status', [StockTransferStatus::Draft, StockTransferStatus::InTransit])
                ->with(['fromLocation:id,name', 'items.unit.product'])
                ->latest('transfer_date')
                ->get();
            $data['stockReturns'] = $dsr->stockReturns()->with(['items.unit.product', 'approver', 'rejecter'])->latest('requested_at')->limit(10)->get();
        }

        if ($section === 'deposit') {
            abort_unless($dsr->isDsr() || $dsr->isSr(), 403, 'Only field representatives have cash deposit operations.');
            abort_unless($request->user()->can('dsr-deposits.submit') || $request->user()->can('dsr-settlements.manage'), 403);
            $data['accounts'] = Account::query()->active()->orderBy('name')->get();
            $data['recentDeposits'] = $dsr->cashDeposits()->with('account')->latest('deposit_date')->limit(15)->get();
            $data['cashHeld'] = $operations->cashHeld($dsr);
            $data['dueBalance'] = $operations->dueBalance($dsr);
            $data['availableCash'] = $operations->availableCash($dsr);
        }

        return view('dsr.operation', $data);
    }

    public function printStockMovement(Request $request, DsrProfile $dsr, DsrOperationsService $operations): View
    {
        $this->authorize('view', $dsr);
        abort_unless($dsr->isDsr() || $dsr->isSr(), 403, 'Only field representatives have assigned-stock operations.');
        abort_unless(
            $request->user()->id === $dsr->user_id || $request->user()->can('dsr-stock.manage') || $request->user()->can('dsr.manage'),
            403,
            'Assigned stock is limited to the representative and authorized warehouse users.'
        );

        $validated = $request->validate([
            'kind' => ['required', Rule::in(['movement', 'transfer_item', 'return_item'])],
            'entry' => ['required', 'integer', 'min:1'],
        ]);

        $entry = $operations->findPrintableStockMovement(
            $dsr,
            (string) $validated['kind'],
            (int) $validated['entry'],
            $request->user()
        );

        return view('dsr.stock-movement-print', [
            'dsr' => $dsr->loadMissing('user'),
            'entry' => $entry,
        ]);
    }

    public function showInvoice(Request $request, DsrProfile $dsr, SalesInvoice $salesInvoice): View
    {
        $this->authorizeRepresentativeInvoice($dsr, $salesInvoice);

        $salesInvoice->load([
            'items.unit',
            'customer',
            'location',
            'branch',
            'creator',
            'salesOrder',
            'returns',
            'allocations.customerCollection',
        ]);

        return view('sales-invoices.show', [
            'invoice' => $salesInvoice,
            'dsr' => $dsr,
            'backRoute' => route('dsrs.ledger', $dsr),
            'printRoute' => route('dsrs.invoices.print', [$dsr, $salesInvoice]),
        ]);
    }

    public function printInvoice(Request $request, DsrProfile $dsr, SalesInvoice $salesInvoice, InvoicePdfService $pdf): Response
    {
        $this->authorizeRepresentativeInvoice($dsr, $salesInvoice);

        return response($pdf->printHtml(
            $salesInvoice,
            backUrl: route('dsrs.invoices.show', [$dsr, $salesInvoice]),
        ));
    }

    private function authorizeRepresentativeInvoice(DsrProfile $dsr, SalesInvoice $salesInvoice): void
    {
        $this->authorize('view', $dsr);
        abort_unless($dsr->isDsr() || $dsr->isSr(), 403, 'Only field representatives can access field invoices.');
        abort_unless($salesInvoice->dsr_profile_id !== null, 403, 'This invoice is not a field invoice.');

        $belongsToRep = (int) $salesInvoice->dsr_profile_id === (int) $dsr->id
            || $dsr->collections()
                ->whereHas('allocations', fn ($query) => $query->where('sales_invoice_id', $salesInvoice->id))
                ->exists();

        abort_unless($belongsToRep, 403, 'You do not have permission to access this field invoice.');
    }

    public function issue(StoreDsrIssueRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $this->authorizeRepresentativeAction($request, $dsr, 'dsr-stock.manage', ['dsr-stock.manage']);
        abort_unless($dsr->isDsr() || $dsr->isSr(), 422, 'Only field representatives can receive assigned stock.');
        abort_unless($operations->canOperate($dsr), 422, 'This representative is inactive and cannot receive assigned stock.');
        $validated = $request->validated();
        $movement = \DB::transaction(function () use ($validated, $dsr, $operations, $request): array {
            DsrProfile::query()->whereKey($dsr->id)->lockForUpdate()->firstOrFail();
            $existing = DsrStockMovement::query()->where('submission_key', $validated['submission_key'])->lockForUpdate()->first();
            if ($existing !== null) {
                return [$existing, false, $existing->issue_reference];
            }

            $movementType = $validated['movement'] ?? 'issue';
            $issueReference = $movementType === 'issue'
                ? NumberingService::next('dsr_issue_prefix', 'DSI')
                : null;
            $firstMovement = null;
            foreach ($validated['items'] as $index => $line) {
                $unit = Unit::query()->findOrFail((int) $line['unit_id']);
                $movement = match ($movementType) {
                    'return' => $operations->returnToWarehouse($dsr, $unit, (int) $line['quantity'], $validated['location_id'] ?? null, $validated['note'] ?? null),
                    'damage' => $operations->recordDamage($dsr, $unit, (int) $line['quantity'], $validated['note'] ?? null),
                    'adjustment_in' => $operations->adjustAssignedStock($dsr, $unit, (int) $line['quantity'], (int) ($validated['location_id'] ?? Location::mainWarehouse()?->id), $request->user()->id, $validated['approval_reference'].': '.($validated['note'] ?? 'Authorized stock increase')),
                    'adjustment_out' => $operations->adjustAssignedStock($dsr, $unit, -(int) $line['quantity'], (int) ($validated['location_id'] ?? Location::mainWarehouse()?->id), $request->user()->id, $validated['approval_reference'].': '.($validated['note'] ?? 'Authorized stock decrease')),
                    default => $operations->issue($dsr, $unit, (int) $line['quantity'], $validated['location_id'] ?? null, null, $issueReference),
                };
                $movement->update([
                    'submission_key' => $index === 0 ? $validated['submission_key'] : null,
                    'issue_reference' => $issueReference,
                ]);
                $firstMovement ??= $movement;
            }

            return [$firstMovement, true, $issueReference];
        });
        [$movement, $wasCreated, $issueReference] = $movement;

        if (! $wasCreated) {
            return back()->with('success', 'This stock submission was already recorded. No duplicate movement was created.');
        }

        if (str_starts_with((string) ($validated['movement'] ?? ''), 'adjustment_')) {
            AuditService::log('approved', $dsr, [], ['movement' => $validated['movement'], 'items' => $validated['items']], 'Authorized representative stock adjustment recorded.');
        }

        DsrNotifier::stockMovementRecorded($dsr, (string) ($validated['movement'] ?? 'issue'), $issueReference, count($validated['items']));

        return back()->with('success', $issueReference !== null
            ? "Stock issue {$issueReference} recorded for {$dsr->dsr_no}."
            : "Stock movement recorded for {$dsr->dsr_no}.");
    }

    public function sale(StoreDsrSaleRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $this->authorizeRepresentativeAction($request, $dsr, 'dsr-sales.manage', ['dsr-settlements.manage']);
        $data = $request->validated();
        abort_unless($operations->canOperate($dsr), 422, 'This field representative is inactive and cannot record field transactions.');
        abort_unless($dsr->isDsr() || $dsr->isSr(), 422, 'Sales require an active SR or DSR profile.');

        abort_unless($operations->retailerIsAssigned($dsr, (int) $data['customer_id']), 403, 'This retailer is not assigned to the selected DSR.');
        $mainWarehouseId = Location::mainWarehouse()?->id;
        $locationId = isset($data['location_id']) ? (int) $data['location_id'] : $mainWarehouseId;
        abort_if($locationId === null, 422, 'Main Warehouse must be configured to post field sales.');
        if ($dsr->isSr() || $dsr->isDsr()) {
            abort_unless($locationId === (int) $mainWarehouseId, 422, 'Representative sales must be posted through the Main Warehouse channel.');
        }
        $customer = Customer::query()->findOrFail((int) $data['customer_id']);
        $saleSubtotal = '0.00';
        foreach ($data['items'] as $item) {
            $lineGross = MoneyMath::mul((int) $item['quantity'], (string) $item['unit_price']);
            $lineDiscount = MoneyMath::clean((string) ($item['discount'] ?? '0.00'));
            abort_unless(MoneyMath::comp($lineDiscount, $lineGross) <= 0, 422, 'A product discount cannot exceed that line total.');
            $saleSubtotal = MoneyMath::add($saleSubtotal, MoneyMath::sub($lineGross, $lineDiscount));
        }
        $paidAmount = MoneyMath::clean((string) ($data['paid_amount'] ?? '0.00'));
        abort_unless(MoneyMath::comp($paidAmount, $saleSubtotal) <= 0, 422, 'Initial payment cannot exceed the sale total.');
        if ($customer->is_provisional && MoneyMath::comp($paidAmount, $saleSubtotal) < 0) {
            abort(422, 'A provisional retailer must pay in full for the first transaction. Admin verification is required before credit sales.');
        }

        // Finding 5: Validate brand restrictions BEFORE invoice creation to avoid orphaned drafts
        foreach ($data['items'] as $item) {
            abort_unless($operations->isBrandAllowed($dsr, (int) $item['unit_id']), 403, 'This representative is not assigned to one or more selected product brands.');
        }

        try {
            $invoice = \DB::transaction(function () use ($data, $dsr, $request, $locationId): SalesInvoice {
                DsrProfile::query()->whereKey($dsr->id)->lockForUpdate()->firstOrFail();
                $existingInvoice = SalesInvoice::withTrashed()->where('submission_key', $data['submission_key'])->lockForUpdate()->first();
                if ($existingInvoice !== null) {
                    return $existingInvoice;
                }

                $invoice = SalesInvoice::create([
                    'invoice_date' => $data['invoice_date'], 'customer_id' => $data['customer_id'], 'dsr_profile_id' => $dsr->id,
                    'submission_key' => $data['submission_key'],
                    'sale_channel' => $dsr->isDsr() ? 'dsr' : 'sr', 'location_id' => $locationId, 'status' => SalesInvoiceStatus::Draft,
                    'paid_amount' => 0, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
                ]);
                foreach ($data['items'] as $item) {
                    $lineGross = MoneyMath::mul((int) $item['quantity'], (string) $item['unit_price']);
                    $discount = MoneyMath::clean((string) ($item['discount'] ?? '0.00'));
                    $invoice->items()->create(['unit_id' => $item['unit_id'], 'quantity' => $item['quantity'], 'unit_price' => $item['unit_price'], 'discount' => $discount, 'subtotal' => MoneyMath::sub($lineGross, $discount)]);
                }
                SalesInvoiceService::recalculate($invoice);
                SalesInvoiceService::post($invoice);
                $initialPayment = (float) ($data['paid_amount'] ?? 0);
                if ($initialPayment > 0) {
                    $collection = CustomerCollection::create([
                        'customer_id' => $invoice->customer_id, 'dsr_profile_id' => $dsr->id, 'collection_source' => $dsr->representative_type,
                        'submission_key' => $data['submission_key'],
                        'collection_date' => $invoice->invoice_date, 'amount' => $initialPayment, 'method' => $data['initial_payment_method'] ?? 'cash',
                        'location_id' => $invoice->location_id, 'note' => "Initial payment for {$invoice->invoice_no}", 'created_by' => $request->user()->id,
                    ]);
                    $collection->allocations()->create(['sales_invoice_id' => $invoice->id, 'amount' => $initialPayment]);
                    CustomerCollectionService::applyAllocations($collection);
                }

                return $invoice;
            });
        } catch (InsufficientStockException $e) {
            // Finding 2: Catch InsufficientStockException and return user-friendly message
            return back()->withInput()->with('error', $e->getMessage());
        }
        if (! $invoice->wasRecentlyCreated) {
            return back()->with('success', "Sale {$invoice->invoice_no} was already recorded; no duplicate invoice was created.");
        }
        AuditService::posted($invoice, "DSR sale {$invoice->invoice_no} posted.");
        DsrNotifier::saleRecorded($dsr, $invoice, $customer);

        return back()->with('success', "DSR sale {$invoice->invoice_no} posted.");
    }

    public function collection(StoreDsrCollectionRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $this->authorizeRepresentativeAction($request, $dsr, 'dsr-sales.manage', ['dsr-settlements.manage']);
        $data = $request->validated();
        abort_unless($operations->canCollect($dsr), 422, 'Only an active SR or DSR can record a retailer collection.');
        $allocationSum = '0.00';
        foreach ($data['allocations'] as $row) {
            $allocationSum = MoneyMath::add($allocationSum, (string) $row['amount']);
        }
        abort_unless(MoneyMath::comp($allocationSum, (string) $data['amount']) === 0, 422, 'Collection allocations must equal the collection amount.');
        abort_unless($operations->retailerIsAssigned($dsr, (int) $data['customer_id']), 403, 'This retailer is not assigned to the selected DSR.');
        foreach ($data['allocations'] as $allocation) {
            $invoice = SalesInvoice::query()->findOrFail((int) $allocation['sales_invoice_id']);
            abort_unless((int) $invoice->customer_id === (int) $data['customer_id'], 422, 'Every allocation must belong to the selected retailer.');
            abort_unless($invoice->dsr_profile_id !== null, 422, 'A field representative collection must be allocated to a field-sale invoice.');
            abort_unless($invoice->status === SalesInvoiceStatus::Posted, 422, 'Collections can only be allocated to posted invoices.');
            abort_unless($operations->retailerIsAssigned($dsr, (int) $invoice->customer_id), 403, 'This retailer is not assigned to the selected DSR.');
            abort_unless(MoneyMath::comp((string) $allocation['amount'], (string) $invoice->due_amount) <= 0, 422, 'An allocation cannot exceed the invoice outstanding balance.');
        }

        $collection = \DB::transaction(function () use ($data, $dsr, $request): CustomerCollection {
            DsrProfile::query()->whereKey($dsr->id)->lockForUpdate()->firstOrFail();
            $existingCollection = CustomerCollection::withTrashed()->where('submission_key', $data['submission_key'])->lockForUpdate()->first();
            if ($existingCollection !== null) {
                return $existingCollection;
            }

            // Issue 4.4: Move reference_no duplicate check inside transaction with lock
            $reference = trim((string) ($data['reference_no'] ?? ''));
            if ($reference !== '') {
                abort_if(CustomerCollection::withTrashed()->where('reference_no', $reference)->lockForUpdate()->exists(), 422, 'This payment reference has already been used.');
                // Finding 3: Add cross-check against deposit reference numbers
                abort_if(DsrCashDeposit::query()->where('reference_no', $reference)->lockForUpdate()->exists(), 422, 'This reference is already used by a deposit.');
            }

            $lockedInvoices = SalesInvoice::query()
                ->whereIn('id', collect($data['allocations'])->pluck('sales_invoice_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            foreach ($data['allocations'] as $allocation) {
                $invoice = $lockedInvoices->get((int) $allocation['sales_invoice_id']);
                abort_if($invoice === null || MoneyMath::comp((string) $allocation['amount'], (string) $invoice->due_amount) > 0, 422, 'Invoice outstanding changed; refresh and retry the allocation.');
            }

            $locationId = $data['location_id']
                ?? $lockedInvoices->first()?->location_id
                ?? Location::mainWarehouse()?->id
                ?? Location::query()->active()->value('id')
                ?? Location::query()->value('id');
            abort_if($locationId === null, 422, 'No location is configured to record this collection.');

            $collection = CustomerCollection::create([
                'customer_id' => $data['customer_id'], 'dsr_profile_id' => $dsr->id, 'collection_source' => $dsr->representative_type,
                'submission_key' => $data['submission_key'],
                'collection_date' => $data['collection_date'], 'amount' => $data['amount'], 'method' => $data['method'],
                'location_id' => $locationId, 'reference_no' => $data['reference_no'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
            ]);
            foreach ($data['allocations'] as $allocation) {
                $collection->allocations()->create($allocation);
            }
            CustomerCollectionService::applyAllocations($collection);

            return $collection;
        });
        if (! $collection->wasRecentlyCreated) {
            return back()->with('success', "Collection {$collection->collection_no} was already recorded; no duplicate payment was created.");
        }
        AuditService::created($collection, "DSR collection {$collection->collection_no} recorded.");
        DsrNotifier::collectionRecorded($dsr, $collection);

        return back()->with('success', "Collection {$collection->collection_no} recorded.");
    }

    public function quickCustomer(Request $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $this->authorizeRepresentativeAction($request, $dsr, 'dsr-sales.manage', ['dsr-settlements.manage']);
        abort_unless($operations->canOperate($dsr) && ($dsr->isDsr() || $dsr->isSr()), 422, 'Only an active field representative can add a retailer.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'regex:/^(?:0|\+?880)1[3-9]\d{8}$/'],
            'address' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Enter the retailer or shop name.',
            'mobile.required' => 'Enter a mobile number so the office can verify this retailer.',
            'mobile.regex' => 'Enter a valid Bangladesh mobile number, for example 017XXXXXXXX or +8801XXXXXXXXX.',
        ]);

        $existing = Customer::query()->where('mobile', $validated['mobile'])->first();
        if ($existing !== null) {
            return back()->withInput()->with('error', "A retailer with this mobile number already exists: {$existing->name} ({$existing->customer_id}). Select that retailer instead of creating a duplicate.");
        }

        [$customer, $retailer] = \DB::transaction(function () use ($validated, $request, $dsr): array {
            $customer = Customer::create([
                ...$validated,
                'status' => 'active',
                'is_provisional' => true,
                'created_by' => $request->user()->id,
            ]);
            $retailer = Retailer::create([
                'customer_id' => $customer->id,
                'retailer_code' => 'RTL-'.str_pad((string) $customer->id, 6, '0', STR_PAD_LEFT),
                'status' => 'active',
            ]);
            DsrRetailer::updateOrCreate(
                ['dsr_profile_id' => $dsr->id, 'retailer_id' => $retailer->id],
                ['assigned_from' => today(), 'assigned_until' => null, 'active' => true],
            );

            return [$customer, $retailer];
        });

        AuditService::created($customer, "Provisional retailer '{$customer->name}' created by {$dsr->dsr_no} during field operation.");
        DsrNotifier::provisionalRetailerCreated($dsr, $customer);

        return redirect()->route('dsrs.ledger', ['dsr' => $dsr, 'customer_id' => $customer->id])
            ->with('success', "Provisional retailer {$customer->customer_id} created. Complete verification from Customers before extending credit.");
    }

    public function deposit(StoreDsrDepositRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $this->authorizeRepresentativeAction($request, $dsr, 'dsr-deposits.submit', ['dsr-settlements.manage']);
        abort_unless($operations->canHandleCash($dsr), 422, 'Only an active field representative can submit a cash deposit.');
        abort_unless(Account::query()->whereKey($request->validated('account_id'))->active()->exists(), 422, 'The selected account is not active.');
        $availableCash = $operations->availableCash($dsr);
        abort_if(MoneyMath::gt((string) $request->validated('amount'), $availableCash), 422, "The deposit cannot exceed the representative's available cash in hand (৳".Money::format($availableCash, false).').');
        $deposit = $operations->recordDeposit($dsr, $request->validated(), $request->user()->id);
        AuditService::created($deposit, "DSR deposit {$deposit->reference_no} submitted.");
        DsrNotifier::depositSubmitted($dsr, $deposit);

        return back()->with('success', 'Deposit submitted for approval.');
    }

    public function approveDeposit(Request $request, DsrCashDeposit $deposit, DsrOperationsService $operations): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        abort_if((int) $deposit->dsr?->user_id === (int) $request->user()->id, 403, 'Representatives cannot approve their own cash deposit.');

        try {
            $operations->approveDeposit($deposit, $request->user()->id);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->with('error', $exception->getMessage());
        }

        AuditService::log('approved', $deposit, [], $deposit->fresh()->toArray(), 'DSR cash deposit approved.');
        DsrNotifier::depositApproved($deposit, $request->user());

        return back()->with('success', 'DSR deposit approved and account balance updated.');
    }

    public function depositQueue(Request $request): View
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        $deposits = DsrCashDeposit::query()
            ->with(['dsr.user', 'account', 'creator'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when(! $request->filled('status'), fn ($query) => $query->where('status', 'pending'))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = $request->string('search')->toString();
                $query->where(fn ($filter) => $filter
                    ->where('reference_no', 'like', "%{$term}%")
                    ->orWhereHas('dsr.user', fn ($user) => $user->where('name', 'like', "%{$term}%")));
            })
            ->latest('deposit_date')
            ->paginate(25)
            ->withQueryString();

        return view('dsr.queues.deposits', compact('deposits'));
    }

    public function settlementQueue(Request $request): View
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        $settlements = DsrSettlement::query()
            ->with(['dsr.user', 'approver'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when(! $request->filled('status'), fn ($query) => $query->whereIn('status', ['submitted', 'under_review']))
            ->when($request->filled('search'), fn ($query) => $query->whereHas('dsr.user', fn ($user) => $user->where('name', 'like', '%'.$request->string('search')->toString().'%')->orWhere('dsr_no', 'like', '%'.$request->string('search')->toString().'%')))
            ->orderByDesc('period_to')
            ->paginate(25)
            ->withQueryString();

        return view('dsr.queues.settlements', compact('settlements'));
    }

    public function settlement(Request $request, DsrProfile $dsr, DsrOperationsService $operations): View
    {
        $this->authorize('view', $dsr);
        // Representatives reconcile hand stock and collections at the end of each day.
        // The date range remains editable for authorized weekly/custom reviews.
        $defaultFrom = today()->toDateString();
        $defaultTo = today()->toDateString();
        $dates = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = $dates['from'] ?? $defaultFrom;
        $to = $dates['to'] ?? $defaultTo;
        $settlement = $operations->buildSettlement($dsr, $from, $to);
        $settlement->load(['items.unit.product', 'approver']);
        $settlement->loadMissing('items');
        $stockVariance = $settlement->items->filter(fn ($item) => $item->physical_quantity !== null && $item->physical_quantity !== $item->expected_closing_quantity)->count();
        $cashVariance = $settlement->cash_reported_value === null ? null : MoneyMath::sub((string) $settlement->cash_reported_value, (string) $settlement->cash_held_value);
        $metrics = [
            'opening_stock_value' => (float) $settlement->items->sum(fn ($item) => $item->opening_quantity * (float) $item->unit?->product?->purchase_price),
            'received_stock_value' => (float) $settlement->issued_value,
            'unsold_stock_value' => (float) $settlement->items->sum(fn ($item) => $item->expected_closing_quantity * (float) $item->unit?->product?->purchase_price),
            'total_retailer_due' => (float) SalesInvoice::query()->where('dsr_profile_id', $dsr->id)->where('status', SalesInvoiceStatus::Posted)->sum('due_amount'),
            'cash_currently_held' => MoneyMath::max('0.00', (string) Account::query()->where('name', "Representative Cash Custody — {$dsr->dsr_no}")->value('current_balance')),
            'stock_variance_count' => $stockVariance,
            'cash_variance' => $cashVariance,
        ];

        return view('dsr.settlement', compact('dsr', 'settlement', 'from', 'to', 'metrics'));
    }

    public function submitSettlement(Request $request, DsrProfile $dsr, DsrSettlement $settlement): RedirectResponse
    {
        abort_unless((int) $settlement->dsr_profile_id === (int) $dsr->id, 404);
        abort_unless($request->user()->can('dsr.view') && ($request->user()->isSuperAdmin() || $request->user()->can('dsr.manage') || $request->user()->can('dsr-settlements.manage') || $request->user()->id === $dsr->user_id), 403);
        abort_unless(in_array($settlement->status, ['draft', 'rejected', 'reopened'], true), 422, 'This settlement cannot be submitted from its current status.');

        $settlement->update(['status' => 'submitted']);
        AuditService::log('submitted', $settlement, [], $settlement->fresh()->toArray(), 'Representative settlement submitted for review.');
        DsrNotifier::settlementSubmitted($dsr, $settlement);

        return back()->with('success', 'Settlement submitted for review.');
    }

    public function reviewSettlement(Request $request, DsrSettlement $settlement): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        abort_if((int) $settlement->dsr_profile_id === (int) $request->user()->dsrProfile?->id, 403, 'Representatives cannot review their own settlement.');
        $data = $request->validate(['decision' => ['required', Rule::in(['under_review', 'rejected'])], 'note' => ['nullable', 'string', 'max:2000']]);
        abort_unless(in_array($settlement->status, ['submitted', 'under_review'], true), 422, 'Only submitted settlements can be reviewed.');

        $oldStatus = $settlement->status;
        $settlement->update(['status' => $data['decision'], 'note' => $data['note'] ?? $settlement->note]);
        AuditService::log($data['decision'], $settlement, ['status' => $oldStatus], $settlement->fresh()->toArray(), 'Representative settlement reviewed.');
        DsrNotifier::settlementReviewed($settlement, $data['decision'], $request->user(), $data['note'] ?? null);

        return back()->with('success', 'Settlement review decision saved.');
    }

    public function reopenSettlement(Request $request, DsrSettlement $settlement): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        abort_unless($settlement->status === 'approved', 422, 'Only approved settlements can be reopened.');
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);

        $settlement->update(['status' => 'reopened', 'note' => $data['note'], 'approved_by' => null, 'approved_at' => null]);
        AuditService::log('reopened', $settlement, ['status' => 'approved'], $settlement->fresh()->toArray(), 'Approved representative settlement reopened for authorized correction.');
        DsrNotifier::settlementReopened($settlement, $request->user(), $data['note']);

        return back()->with('success', 'Settlement reopened. Make corrections using authorized stock or financial transactions, then resubmit.');
    }

    public function reconcileSettlement(Request $request, DsrProfile $dsr, DsrSettlement $settlement): RedirectResponse
    {
        abort_unless((int) $settlement->dsr_profile_id === (int) $dsr->id, 404);
        abort_unless($request->user()->can('dsr.view') && ($request->user()->isSuperAdmin() || $request->user()->can('dsr.manage') || $request->user()->can('dsr-settlements.manage') || $request->user()->can('dsr-stock.manage') || $request->user()->id === $dsr->user_id), 403);
        abort_unless(in_array($settlement->status, ['draft', 'rejected', 'reopened'], true), 422, 'Physical stock can only be submitted for an editable settlement.');
        $data = $request->validate(['physical' => ['nullable', 'array'], 'physical.*' => ['required', 'integer', 'min:0'], 'cash_reported' => ['nullable', 'numeric', 'min:0']]);

        foreach ($data['physical'] ?? [] as $itemId => $quantity) {
            $item = $settlement->items()->whereKey($itemId)->firstOrFail();
            $item->update(['physical_quantity' => $quantity]);
        }

        if (array_key_exists('cash_reported', $data)) {
            $settlement->update(['cash_reported_value' => MoneyMath::clean((string) $data['cash_reported'])]);
        }

        AuditService::log('reconciled', $settlement, [], ['physical_counts' => $data['physical'] ?? [], 'cash_reported' => $data['cash_reported'] ?? null], 'Representative submitted physical and cash reconciliation.');

        return back()->with('success', 'Physical stock counts recorded. Discrepancies remain visible for review and were not automatically adjusted.');
    }

    public function approveSettlement(Request $request, DsrSettlement $settlement): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        abort_unless(in_array($settlement->status, ['submitted', 'under_review'], true), 422, 'Only submitted or under-review settlements can be approved.');
        abort_if((int) $settlement->dsr_profile_id === (int) $request->user()->dsrProfile?->id, 403, 'Representatives cannot approve their own settlement.');
        \DB::transaction(function () use ($settlement, $request): void {
            $locked = DsrSettlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['submitted', 'under_review'], true), 422, 'This settlement is no longer awaiting approval.');
            $locked->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        });
        AuditService::log('approved', $settlement, [], $settlement->fresh()->toArray(), 'DSR settlement approved.');
        DsrNotifier::settlementApproved($settlement, $request->user());

        return back()->with('success', 'DSR settlement approved.');
    }

    /**
     * Active retailers available to the representative. Route assignments are
     * guidance only and do not hide active retailers from the dropdown.
     *
     * @return Collection<int, Customer>
     */
    private function retailersFor(DsrProfile $dsr): Collection
    {
        return Customer::query()
            ->active()
            ->whereHas('retailer', fn ($query) => $query->where('status', 'active'))
            ->orderBy('name')
            ->get();
    }

    /**
     * Build per-retailer sales, paid, and due balances for one representative dashboard.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function retailerBalancesFor(DsrProfile $profile): \Illuminate\Support\Collection
    {
        $invoiceAgg = SalesInvoice::query()
            ->where('dsr_profile_id', $profile->id)
            ->where('status', SalesInvoiceStatus::Posted)
            ->selectRaw('customer_id, COUNT(*) as invoice_count, SUM(grand_total) as total_sales, SUM(paid_amount) as total_paid, SUM(due_amount) as total_due')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $collectionAgg = CustomerCollection::query()
            ->where('dsr_profile_id', $profile->id)
            ->selectRaw('customer_id, SUM(amount) as collected_amount')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $customerIds = $invoiceAgg->keys()->merge($collectionAgg->keys())->unique()->values();
        if ($customerIds->isEmpty()) {
            return collect();
        }

        $customers = Customer::query()
            ->whereKey($customerIds)
            ->get(['id', 'name', 'mobile'])
            ->keyBy('id');

        return $customerIds
            ->map(function ($customerId) use ($invoiceAgg, $collectionAgg, $customers): ?array {
                $customer = $customers->get($customerId);
                if ($customer === null) {
                    return null;
                }

                $inv = $invoiceAgg->get($customerId);
                $col = $collectionAgg->get($customerId);

                $totalSales = round((float) ($inv?->total_sales ?? 0), 2);
                $totalPaid = round(max((float) ($inv?->total_paid ?? 0), (float) ($col?->collected_amount ?? 0)), 2);
                $totalDue = round((float) ($inv?->total_due ?? 0), 2);

                return [
                    'customer_id' => (int) $customerId,
                    'customer_name' => $customer->name,
                    'customer_mobile' => $customer->mobile,
                    'invoice_count' => (int) ($inv?->invoice_count ?? 0),
                    'total_sales' => $totalSales,
                    'total_paid' => $totalPaid,
                    'total_due' => $totalDue,
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b): int {
                return ($b['total_due'] <=> $a['total_due'])
                    ?: ($b['total_sales'] <=> $a['total_sales'])
                    ?: ($b['total_paid'] <=> $a['total_paid']);
            })
            ->take(15)
            ->values();
    }

    private function authorizeRepresentativeAction(Request $request, DsrProfile $profile, string $managementPermission, array $additionalPermissions = []): void
    {
        $actorProfile = $request->user()?->dsrProfile;
        $canManageRepresentative = $request->user()->can('dsr.manage')
            || collect($additionalPermissions)->contains(fn (string $permission): bool => $request->user()->can($permission));

        if ($actorProfile !== null && (int) $actorProfile->id !== (int) $profile->id && ! $canManageRepresentative) {
            abort(403, 'You may only operate using your own representative profile.');
        }

        if ($actorProfile === null && ! $canManageRepresentative) {
            abort(403, 'You are not authorized to operate this representative profile.');
        }
    }

    /**
     * @return Collection<int, Unit>
     */
    private function availableRepresentativeUnits(DsrProfile $profile): Collection
    {
        $quantities = DsrStockMovement::query()
            ->where('dsr_profile_id', $profile->id)
            ->selectRaw('unit_id, SUM(quantity) as available_quantity')
            ->groupBy('unit_id')
            ->havingRaw('SUM(quantity) > 0')
            ->pluck('available_quantity', 'unit_id');

        $assignedBrandIds = $profile->brandAssignments()->where('active', true)->whereHas('brand')->pluck('brand_id');

        return Unit::query()
            ->with('product')
            ->whereKey($quantities->keys())
            ->when($assignedBrandIds->isNotEmpty(), fn ($query) => $query->whereHas('product', fn ($product) => $product->whereIn('brand_id', $assignedBrandIds)))
            ->orderBy('id')
            ->get()
            ->each(fn (Unit $unit) => $unit->setAttribute('representative_available', (int) $quantities->get($unit->id, 0)));
    }
}
