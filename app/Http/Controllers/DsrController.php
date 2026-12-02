<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Dsr\StoreDsrIssueRequest;
use App\Http\Requests\Dsr\StoreDsrSaleRequest;
use App\Http\Requests\Dsr\StoreDsrCollectionRequest;
use App\Http\Requests\Dsr\StoreDsrDepositRequest;
use App\Models\CustomerCollection;
use App\Models\DsrCashDeposit;
use App\Models\DsrStockMovement;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\User;
use App\Models\Customer;
use App\Models\DsrRetailer;
use App\Models\Retailer;
use App\Models\Account;
use App\Enums\SalesInvoiceStatus;
use App\Services\CustomerCollectionService;
use App\Services\AuditService;
use App\Models\DsrProfile;
use App\Models\Unit;
use App\Services\DsrOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class DsrController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', DsrProfile::class);
        $profileQuery = DsrProfile::query()
            ->when(! $request->user()->isSuperAdmin(), fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('user')
            ->withCount('retailers')
            ->withSum('stockMovements', 'quantity');

        $profiles = (clone $profileQuery)
            ->when(! $request->user()->isSuperAdmin() && ! $request->user()->can('dsr.manage'), fn ($query) => $query->where('user_id', $request->user()->id))
            ->orderBy('dsr_no')
            ->paginate(25);
        $profileIds = $profiles->getCollection()->pluck('id');
        $today = now()->toDateString();
        $metrics = [
            'sales_today' => SalesInvoice::query()->whereIn('dsr_profile_id', $profileIds)->where('status', SalesInvoiceStatus::Posted)->whereDate('invoice_date', $today)->sum('grand_total'),
            'collections_today' => CustomerCollection::query()->whereIn('dsr_profile_id', $profileIds)->whereDate('collection_date', $today)->sum('amount'),
            'pending_deposits' => DsrCashDeposit::query()->whereIn('dsr_profile_id', $profileIds)->where('status', 'pending')->sum('amount'),
            'stock_value' => $profileIds->isEmpty() ? 0 : DsrStockMovement::query()->whereIn('dsr_profile_id', $profileIds)->selectRaw('COALESCE(SUM(quantity * unit_value), 0) as value')->value('value'),
        ];

        return view('dsr.index', [
            'profiles' => $profiles,
            'metrics' => $metrics,
            'hasRepresentativeProfile' => $request->user()->dsrProfile()->exists(),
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
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'settlement_frequency' => ['required', 'in:daily,weekly'], 'retailer_ids' => ['nullable', 'array'], 'retailer_ids.*' => ['integer', 'exists:retailers,id']]);
        $dsr = DsrProfile::create(['user_id' => $data['user_id'], 'settlement_frequency' => $data['settlement_frequency']]);
        foreach ($data['retailer_ids'] ?? [] as $retailerId) { $retailer = Retailer::query()->findOrFail($retailerId); DsrRetailer::create(['dsr_profile_id' => $dsr->id, 'retailer_id' => $retailer->id, 'assigned_from' => today()]); }
        return redirect()->route('dsrs.index')->with('success', "DSR {$dsr->dsr_no} created.");
    }

    public function ledger(Request $request, DsrProfile $dsr): View
    {
        $this->authorize('view', $dsr);
        $customerId = $request->integer('customer_id');
        $invoices = $dsr->salesInvoices()->with(['customer', 'creator', 'items.unit'])->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->where('status', SalesInvoiceStatus::Posted)->orderByDesc('invoice_date')->paginate(25, ['*'], 'sales_page');
        $collections = $dsr->collections()->with(['customer', 'creator'])->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->orderByDesc('collection_date')->paginate(25, ['*'], 'collection_page');
        $collectionInvoices = SalesInvoice::query()
            ->with('customer')
            ->whereNotNull('dsr_profile_id')
            ->where('status', SalesInvoiceStatus::Posted)
            ->where('due_amount', '>', 0)
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->orderByDesc('invoice_date')
            ->limit(100)
            ->get();
        $stock = DsrStockMovement::query()->where('dsr_profile_id', $dsr->id)->with('unit.product')->selectRaw('unit_id, SUM(quantity) as quantity, SUM(quantity * unit_value) as value')->groupBy('unit_id')->havingRaw('SUM(quantity) > 0')->get();
        $stockMovements = DsrStockMovement::query()->where('dsr_profile_id', $dsr->id)->with('unit.product')->latest('movement_date')->limit(30)->get();
        $recentDeposits = $dsr->cashDeposits()->with('account')->latest('deposit_date')->limit(10)->get();

        return view('dsr.ledger', ['dsr' => $dsr, 'invoices' => $invoices, 'collections' => $collections, 'collectionInvoices' => $collectionInvoices, 'customers' => Customer::query()->active()->orderBy('name')->get(), 'units' => Unit::query()->with('product')->orderBy('id')->get(), 'locations' => \App\Models\Location::query()->active()->orderBy('name')->get(), 'accounts' => Account::query()->active()->orderBy('name')->get(), 'stock' => $stock, 'stockMovements' => $stockMovements, 'recentDeposits' => $recentDeposits]);
    }

    public function operation(Request $request, DsrProfile $dsr): View
    {
        $this->authorize('view', $dsr);
        $section = (string) $request->route('section');
        abort_unless(in_array($section, ['sales', 'collections', 'retailer', 'stock', 'deposit'], true), 404);

        $data = [
            'dsr' => $dsr,
            'section' => $section,
            'customers' => Customer::query()->active()->orderBy('name')->get(),
            'units' => Unit::query()->with('product')->orderBy('id')->get(),
            'locations' => \App\Models\Location::query()->active()->orderBy('name')->get(),
        ];

        if (in_array($section, ['sales', 'collections'], true)) {
            $data['invoices'] = $dsr->salesInvoices()->with(['customer', 'creator'])->where('status', SalesInvoiceStatus::Posted)->latest('invoice_date')->limit(25)->get();
            $data['collectionInvoices'] = SalesInvoice::query()->with('customer')->whereNotNull('dsr_profile_id')->where('status', SalesInvoiceStatus::Posted)->where('due_amount', '>', 0)->latest('invoice_date')->limit(100)->get();
        }

        if ($section === 'stock') {
            abort_unless($dsr->isDsr(), 403, 'Only DSR users have hand-stock operations.');
            $data['stock'] = DsrStockMovement::query()->where('dsr_profile_id', $dsr->id)->with('unit.product')->selectRaw('unit_id, SUM(quantity) as quantity')->groupBy('unit_id')->havingRaw('SUM(quantity) > 0')->get();
            $data['stockMovements'] = DsrStockMovement::query()->where('dsr_profile_id', $dsr->id)->with('unit.product')->latest('movement_date')->limit(20)->get();
        }

        if ($section === 'deposit') {
            abort_unless($dsr->isDsr(), 403, 'Only DSR users have cash deposit operations.');
            $data['accounts'] = Account::query()->active()->orderBy('name')->get();
            $data['recentDeposits'] = $dsr->cashDeposits()->with('account')->latest('deposit_date')->limit(15)->get();
        }

        return view('dsr.operation', $data);
    }

    public function issue(StoreDsrIssueRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        abort_unless($dsr->isDsr(), 422, 'Only DSR users can receive hand stock from the warehouse.');
        abort_unless($operations->canOperate($dsr), 422, 'This DSR user is inactive and cannot receive hand stock.');
        $validated = $request->validated();
        $operations->issue($dsr, Unit::query()->findOrFail((int) $validated['unit_id']), (int) $validated['quantity'], (float) $validated['unit_value'], $validated['location_id'] ?? null);

        return back()->with('success', "Stock issued to {$dsr->dsr_no}.");
    }

    public function sale(StoreDsrSaleRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $data = $request->validated();
        abort_unless($operations->canOperate($dsr), 422, 'This field representative is inactive and cannot record field transactions.');

        $customer = Customer::query()->findOrFail((int) $data['customer_id']);
        $saleSubtotal = round(collect($data['items'])->sum(fn (array $item): float => ((float) $item['quantity'] * (float) $item['unit_price']) - (float) ($item['discount'] ?? 0)), 2);
        $paidAmount = (float) ($data['paid_amount'] ?? 0);
        abort_unless($paidAmount <= $saleSubtotal + 0.01, 422, 'Initial payment cannot exceed the sale total.');
        if ($customer->is_provisional && $paidAmount + 0.01 < $saleSubtotal) {
            abort(422, 'A provisional retailer must pay in full for the first transaction. Admin verification is required before credit sales.');
        }

        $invoice = \DB::transaction(function () use ($data, $dsr, $request): SalesInvoice {
            $invoice = SalesInvoice::create([
                'invoice_date' => $data['invoice_date'], 'customer_id' => $data['customer_id'], 'dsr_profile_id' => $dsr->id,
                'sale_channel' => 'dsr', 'location_id' => $data['location_id'], 'status' => SalesInvoiceStatus::Draft,
                'paid_amount' => 0, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
            ]);
            foreach ($data['items'] as $item) {
                $invoice->items()->create(['unit_id' => $item['unit_id'], 'quantity' => $item['quantity'], 'unit_price' => $item['unit_price'], 'discount' => $item['discount'] ?? 0, 'subtotal' => ((float) $item['quantity'] * (float) $item['unit_price']) - (float) ($item['discount'] ?? 0)]);
            }
            \App\Services\SalesInvoiceService::recalculate($invoice);
            \App\Services\SalesInvoiceService::post($invoice);
            $initialPayment = (float) ($data['paid_amount'] ?? 0);
            if ($initialPayment > 0) {
                $collection = CustomerCollection::create([
                    'customer_id' => $invoice->customer_id, 'dsr_profile_id' => $dsr->id, 'collection_source' => 'dsr',
                    'collection_date' => $invoice->invoice_date, 'amount' => $initialPayment, 'method' => 'cash',
                    'location_id' => $invoice->location_id, 'note' => "Initial payment for {$invoice->invoice_no}", 'created_by' => $request->user()->id,
                ]);
                $collection->allocations()->create(['sales_invoice_id' => $invoice->id, 'amount' => $initialPayment]);
                CustomerCollectionService::applyAllocations($collection);
            }
            return $invoice;
        });
        AuditService::posted($invoice, "DSR sale {$invoice->invoice_no} posted.");
        return back()->with('success', "DSR sale {$invoice->invoice_no} posted.");
    }

    public function collection(StoreDsrCollectionRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $data = $request->validated();
        abort_unless($operations->canCollect($dsr), 422, 'Only an active SR or DSR can record a retailer collection.');
        $allocated = round(collect($data['allocations'])->sum(fn (array $row): float => (float) $row['amount']), 2);
        abort_unless(abs($allocated - (float) $data['amount']) < 0.01, 422, 'Collection allocations must equal the collection amount.');
        foreach ($data['allocations'] as $allocation) {
            $invoice = SalesInvoice::query()->findOrFail((int) $allocation['sales_invoice_id']);
            abort_unless((int) $invoice->customer_id === (int) $data['customer_id'], 422, 'Every allocation must belong to the selected retailer.');
            abort_unless($invoice->dsr_profile_id !== null, 422, 'A field representative collection must be allocated to a field-sale invoice.');
        }

        $collection = \DB::transaction(function () use ($data, $dsr, $request): CustomerCollection {
            $collection = CustomerCollection::create([
                'customer_id' => $data['customer_id'], 'dsr_profile_id' => $dsr->id, 'collection_source' => 'dsr',
                'collection_date' => $data['collection_date'], 'amount' => $data['amount'], 'method' => $data['method'],
                'location_id' => $data['location_id'], 'reference_no' => $data['reference_no'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
            ]);
            foreach ($data['allocations'] as $allocation) { $collection->allocations()->create($allocation); }
            CustomerCollectionService::applyAllocations($collection);
            return $collection;
        });
        AuditService::created($collection, "DSR collection {$collection->collection_no} recorded.");
        return back()->with('success', "Collection {$collection->collection_no} recorded.");
    }

    public function quickCustomer(Request $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        abort_unless($operations->canOperate($dsr), 422, 'This representative is inactive and cannot add a retailer.');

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

        DsrRetailer::firstOrCreate(
            ['dsr_profile_id' => $dsr->id, 'retailer_id' => $retailer->id],
            ['assigned_from' => today(), 'active' => true],
        );

        AuditService::created($customer, "Provisional retailer '{$customer->name}' created by {$dsr->dsr_no} during field operation.");

        return redirect()->route('dsrs.ledger', ['dsr' => $dsr, 'customer_id' => $customer->id])
            ->with('success', "Provisional retailer {$customer->customer_id} created. Complete verification from Customers before extending credit.");
    }

    public function deposit(StoreDsrDepositRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        abort_unless($operations->canHandleCash($dsr), 422, 'Only an active DSR can submit a cash deposit.');
        abort_unless(Account::query()->whereKey($request->validated('account_id'))->active()->exists(), 422, 'The selected account is not active.');
        $deposit = $operations->recordDeposit($dsr, $request->validated(), $request->user()->id);
        AuditService::created($deposit, "DSR deposit {$deposit->reference_no} submitted.");
        return back()->with('success', 'Deposit submitted for approval.');
    }

    public function approveDeposit(Request $request, DsrCashDeposit $deposit, DsrOperationsService $operations): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        $operations->approveDeposit($deposit, $request->user()->id);
        AuditService::log('approved', $deposit, [], $deposit->fresh()->toArray(), 'DSR cash deposit approved.');
        return back()->with('success', 'DSR deposit approved and account balance updated.');
    }

    public function settlement(Request $request, DsrProfile $dsr, DsrOperationsService $operations): View
    {
        $this->authorize('view', $dsr);
        $from = $request->input('from', now()->startOfWeek()->toDateString());
        $to = $request->input('to', now()->endOfWeek()->toDateString());
        return view('dsr.settlement', ['dsr' => $dsr, 'settlement' => $operations->buildSettlement($dsr, $from, $to), 'from' => $from, 'to' => $to]);
    }

    public function approveSettlement(Request $request, \App\Models\DsrSettlement $settlement): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-settlements.manage'), 403);
        abort_unless($settlement->status === 'draft', 422, 'Only draft settlements can be approved.');
        $settlement->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        AuditService::log('approved', $settlement, [], $settlement->fresh()->toArray(), 'DSR settlement approved.');
        return back()->with('success', 'DSR settlement approved.');
    }
}
