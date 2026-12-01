<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Dsr\StoreDsrIssueRequest;
use App\Models\DsrProfile;
use App\Models\Unit;
use App\Services\DsrOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DsrController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', DsrProfile::class);
        $profiles = DsrProfile::query()
            ->when(! $request->user()->isSuperAdmin(), fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('user')
            ->withCount('retailers')
            ->withSum('stockMovements', 'quantity')
            ->orderBy('dsr_no')
            ->paginate(25);

        return view('dsr.index', compact('profiles'));
    }

    public function issue(StoreDsrIssueRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        $validated = $request->validated();
        $operations->issue($dsr, Unit::query()->findOrFail((int) $validated['unit_id']), (int) $validated['quantity'], (float) $validated['unit_value'], $validated['location_id'] ?? null);

        return back()->with('success', "Stock issued to {$dsr->dsr_no}.");
    }
}
