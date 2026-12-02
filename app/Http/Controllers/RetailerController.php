<?php

namespace App\Http\Controllers;

use App\Http\Requests\Retailer\StoreRetailerRequest;
use App\Http\Requests\Retailer\UpdateRetailerRequest;
use App\Models\Customer;
use App\Models\Retailer;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RetailerController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', Customer::class);

        return view('retailers.create');
    }

    public function store(StoreRetailerRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $duplicate = Customer::query()->where('mobile', $validated['mobile'])->first();
        if ($duplicate !== null) {
            return back()->withInput()->withErrors(['mobile' => "A customer or retailer already uses this mobile number: {$duplicate->name}."]);
        }

        $retailer = DB::transaction(function () use ($validated, $request): Retailer {
            $customer = Customer::create(['name' => $validated['name'], 'mobile' => $validated['mobile'], 'email' => $validated['email'] ?? null, 'address' => $validated['address'] ?? null, 'city' => $validated['city'] ?? null, 'postcode' => $validated['postcode'] ?? null, 'note' => $validated['note'] ?? null, 'status' => $validated['status'], 'is_provisional' => (bool) $validated['is_provisional'], 'created_by' => $request->user()->id]);
            $retailer = Retailer::create(['customer_id' => $customer->id, 'retailer_code' => 'RTL-'.str_pad((string) $customer->id, 6, '0', STR_PAD_LEFT), 'status' => $validated['status'], 'route_note' => $validated['route_note'] ?? null]);

            AuditService::created($customer, "Accounting customer '{$customer->name}' created from retailer onboarding.");

            return $retailer;
        });
        AuditService::created($retailer, "Retailer {$retailer->retailer_code} created.");

        return redirect()->route('retailers.index')->with('success', "Retailer {$retailer->retailer_code} created successfully.");
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Retailer::class);

        $retailers = Retailer::query()
            ->whereHas('customer')
            ->when(! $request->user()->can('customers.manage') && $request->user()->dsrProfile?->isDsr(), fn ($query) => $query->whereHas('assignments', fn ($assignments) => $assignments->where('dsr_profile_id', $request->user()->dsrProfile->id)->where('active', true)))
            ->when(! $request->user()->can('customers.manage') && $request->user()->dsrProfile?->isSr(), fn ($query) => $query->active())
            ->with('customer')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $query->whereHas('customer', fn ($customer) => $customer->search($request->string('search')->toString()));
            })
            ->when($request->string('type')->toString() === 'provisional', fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->where('is_provisional', true)))
            ->when($request->string('type')->toString() === 'verified', fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->where('is_provisional', false)))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->withCount(['assignments as active_route_count' => fn ($query) => $query->where('active', true)])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('retailers.index', compact('retailers'));
    }

    public function show(Retailer $retailer): View
    {
        $this->authorize('view', $retailer);
        $retailer->load(['customer', 'assignments.dsr.user']);

        return view('retailers.show', compact('retailer'));
    }

    public function edit(Retailer $retailer): View
    {
        $this->authorize('update', $retailer);
        $retailer->load('customer');

        return view('retailers.edit', compact('retailer'));
    }

    public function update(UpdateRetailerRequest $request, Retailer $retailer): RedirectResponse
    {
        $validated = $request->validated();
        $duplicate = Customer::query()->where('mobile', $validated['mobile'])->where('id', '!=', $retailer->customer_id)->first();
        if ($duplicate !== null) {
            return back()->withInput()->withErrors(['mobile' => "Another customer or retailer already uses this mobile number: {$duplicate->name}."]);
        }

        DB::transaction(function () use ($validated, $retailer): void {
            $customer = $retailer->customer;
            $originalCustomer = $customer->getOriginal();
            $originalRetailer = $retailer->getOriginal();
            $customer->update([
                'name' => $validated['name'], 'mobile' => $validated['mobile'], 'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null, 'city' => $validated['city'] ?? null,
                'postcode' => $validated['postcode'] ?? null, 'note' => $validated['note'] ?? null,
                'status' => $validated['status'], 'is_provisional' => (bool) $validated['is_provisional'],
            ]);
            $retailer->update(['status' => $validated['status'], 'route_note' => $validated['route_note'] ?? null]);
            AuditService::updated($customer, $originalCustomer, "Accounting customer '{$customer->name}' updated via retailer record.");
            AuditService::updated($retailer, $originalRetailer, "Retailer {$retailer->retailer_code} updated.");
        });

        return redirect()->route('retailers.show', $retailer)->with('success', 'Retailer updated successfully.');
    }

    public function destroy(Retailer $retailer): RedirectResponse
    {
        $this->authorize('delete', $retailer);
        if ($retailer->assignments()->exists()) {
            return back()->with('error', 'This retailer has route history and cannot be deleted. Set it inactive instead.');
        }

        $code = $retailer->retailer_code;
        $retailer->delete();
        AuditService::deleted($retailer, "Retailer {$code} deleted; linked accounting customer retained.");

        return redirect()->route('retailers.index')->with('success', 'Retailer deleted. The linked accounting customer was retained.');
    }

    public function toggleStatus(Retailer $retailer): RedirectResponse
    {
        $this->authorize('update', $retailer);
        $status = $retailer->status === 'active' ? 'inactive' : 'active';
        DB::transaction(function () use ($retailer, $status): void {
            $retailer->update(['status' => $status]);
            $retailer->customer->update(['status' => $status]);
        });

        return back()->with('success', "Retailer status changed to {$status}.");
    }
}
