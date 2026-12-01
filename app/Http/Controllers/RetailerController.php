<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RetailerController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Customer::class);

        $retailers = Customer::query()
            ->active()
            ->when($request->filled('search'), fn ($query) => $query->search($request->string('search')->toString()))
            ->when($request->string('type')->toString() === 'provisional', fn ($query) => $query->where('is_provisional', true))
            ->when($request->string('type')->toString() === 'verified', fn ($query) => $query->where('is_provisional', false))
            ->withCount(['dsrAssignments as active_route_count' => fn ($query) => $query->where('active', true)])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('retailers.index', compact('retailers'));
    }
}
