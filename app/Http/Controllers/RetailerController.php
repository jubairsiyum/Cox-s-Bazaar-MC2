<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Retailer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RetailerController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Customer::class);

        $retailers = Retailer::query()
            ->active()
            ->whereHas('customer', fn ($query) => $query->active())
            ->with('customer')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $query->whereHas('customer', fn ($customer) => $customer->search($request->string('search')->toString()));
            })
            ->when($request->string('type')->toString() === 'provisional', fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->where('is_provisional', true)))
            ->when($request->string('type')->toString() === 'verified', fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->where('is_provisional', false)))
            ->withCount(['assignments as active_route_count' => fn ($query) => $query->where('active', true)])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('retailers.index', compact('retailers'));
    }
}
