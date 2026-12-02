<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\Brand;
use App\Models\DsrProfile;
use App\Models\DsrRetailer;
use App\Models\Location;
use App\Models\Retailer;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BranchScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Display a listing of the users.
     *
     * Strict branch isolation: branch users see only their own branch's
     * users and the branch filter is offered to the Super Admin only.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $canFilterBranch = BranchScope::isUnrestricted($request->user());

        $users = BranchScope::scopeQuery(User::query()->withTrashed(), $request->user(), 'branch_id')
            ->with('roles', 'branch', 'dsrProfile')
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = $request->string('search')->toString();

                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                });
            })
            ->when($request->filled('role'), function ($query) use ($request) {
                $query->whereHas('roles', fn ($q) => $q->where('name', $request->string('role')->toString()));
            })
            ->when($request->filled('branch_id') && $canFilterBranch, function ($query) use ($request) {
                $query->where('branch_id', (int) $request->input('branch_id'));
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->string('status')->toString());
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(),
            'locations' => $this->scopedLocations($request),
            'retailers' => $this->retailerDirectory(),
            'canFilterBranch' => $canFilterBranch,
        ]);
    }

    /**
     * Show the form for creating a new user.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', User::class);

        return view('admin.users.create', [
            'roles' => $this->assignableRoles($request),
            'locations' => $this->scopedLocations($request),
            'retailers' => $this->retailerDirectory(),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Store a newly created user.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // Strict branch isolation: branch users create users for their own
        // branch only (Super Admin may choose any branch, or none).
        if (BranchScope::isRestricted($request->user())) {
            $validated['branch_id'] = BranchScope::locationId($request->user());
        }

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
                'email_verified_at' => now(),
                'status' => $validated['status'],
                'branch_id' => $validated['branch_id'] ?? null,
            ]);

            if (! empty($validated['roles'])) {
                $user->syncRoles($validated['roles']);
            }
            $this->syncDsrProfile($user, $validated);

            return $user;
        });

        AuditService::created($user, 'User account created.');

        return redirect()->route('users.index')->with('success', 'User created successfully.');
    }

    /**
     * Show the form for editing the specified user.
     */
    public function edit(Request $request, User $user): View
    {
        $this->authorize('update', $user);

        return view('admin.users.edit', [
            'user' => $user->load('roles'),
            'roles' => $this->assignableRoles($request),
            'locations' => $this->scopedLocations($request),
            'retailers' => $this->retailerDirectory(),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Update the specified user.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validated();
        $original = $user->getOriginal();

        // Strict branch isolation: branch users keep accounts locked to their
        // own branch (Super Admin may choose any branch, or none).
        if (BranchScope::isRestricted($request->user())) {
            $validated['branch_id'] = BranchScope::locationId($request->user());
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'status' => $validated['status'],
            'branch_id' => $validated['branch_id'] ?? null,
        ]);

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        DB::transaction(function () use ($user, $validated): void {
            $user->save();

            if (array_key_exists('roles', $validated)) {
                $user->syncRoles($validated['roles'] ?? []);
            }
            $this->syncDsrProfile($user, $validated);
        });

        AuditService::updated($user, $original, 'User account updated.');

        return redirect()->route('users.index')->with('success', 'User updated successfully.');
    }

    /**
     * Activate or deactivate the specified user.
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        // Hard invariant: no one may deactivate their own account, including
        // Super Admins, whose Gate bypass would otherwise override the policy.
        abort_if($request->user()->is($user), 403, 'You cannot change your own account status.');

        $this->authorize('toggleStatus', $user);

        DB::transaction(function () use ($user): void {
            $user->isActive() ? $user->deactivate() : $user->activate();

            $profile = $user->dsrProfile;
            if ($profile !== null) {
                $profile->update(['status' => $user->isActive() ? 'active' : 'inactive']);
                if ($user->isActive() && $profile->isDsr()) {
                    $user->assignRole('DSR');
                } else {
                    $user->removeRole('DSR');
                }
            }
        });

        $action = $user->isActive() ? 'activated' : 'deactivated';

        AuditService::log('updated', $user, [], ['status' => $user->status->value], "User {$action}.");

        return redirect()->route('users.index')->with('success', "User {$action} successfully.");
    }

    /**
     * Remove the specified user.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 403, 'You cannot delete your own account.');
        abort_if($user->isSuperAdmin(), 403, 'The Super Admin account cannot be deleted.');

        $this->authorize('delete', $user);

        $user->delete();

        AuditService::deleted($user, 'User account deleted.');

        return redirect()->route('users.index')->with('success', 'User deleted successfully.');
    }

    /**
     * Branch choices for the user forms: their own branch only for branch
     * users, every location for the Super Admin (strict branch isolation).
     *
     * @return Collection<int, Location>
     */
    private function scopedLocations(Request $request): Collection
    {
        return BranchScope::scopeQuery(Location::query(), $request->user(), 'id')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Roles the acting administrator may assign in the UI.
     *
     * @return Collection<int, Role>
     */
    private function assignableRoles(Request $request): Collection
    {
        return Role::query()
            ->when(! ($request->user()?->isSuperAdmin() ?? false), fn ($query) => $query->where('name', '!=', 'Super Admin'))
            ->orderBy('name')
            ->get();
    }

    /** @param array<string, mixed> $validated */
    private function syncDsrProfile(User $user, array $validated): void
    {
        $roles = collect($validated['roles'] ?? []);
        $representativeType = $roles->contains('DSR') ? 'dsr' : ($roles->contains('SR') ? 'sr' : null);
        $enabled = $representativeType !== null;
        $profile = DsrProfile::query()->where('user_id', $user->id)->first();

        if ($profile !== null && $profile->representative_type !== $representativeType && $profile->stockMovements()->where('quantity', '>', 0)->exists()) {
            throw ValidationException::withMessages([
                'roles' => 'The representative type cannot be changed while assigned stock remains. Reconcile stock first.',
            ]);
        }

        if (! $enabled) {
            if ($profile !== null) {
                $profile->update(['status' => 'inactive']);
                $profile->retailers()->where('active', true)->update(['active' => false, 'assigned_until' => today()]);
                $profile->brandAssignments()->where('active', true)->update(['active' => false, 'assigned_until' => today()]);
                $user->removeRole('DSR');
            }

            return;
        }

        $profile ??= DsrProfile::create([
            'user_id' => $user->id,
            'representative_type' => $representativeType,
            'settlement_frequency' => $representativeType === 'dsr' ? ($validated['settlement_frequency'] ?? 'weekly') : 'daily',
        ]);
        $settlementFrequency = $representativeType === 'sr' ? 'daily' : ($validated['settlement_frequency'] ?? 'weekly');
        $profile->update(['representative_type' => $representativeType, 'status' => $user->isActive() ? 'active' : 'inactive', 'settlement_frequency' => $settlementFrequency, 'custom_settlement_frequency' => $representativeType === 'dsr' && $settlementFrequency === 'custom' ? ($validated['custom_settlement_frequency'] ?? null) : null, 'territory' => $validated['territory'] ?? null, 'joined_at' => $validated['joined_at'] ?? null, 'address' => $validated['representative_address'] ?? null, 'note' => $validated['profile_note'] ?? null]);

        $selectedBrandIds = collect($validated['brand_ids'] ?? [])->map(fn (mixed $id): int => (int) $id)->unique()->values();
        $profile->brandAssignments()
            ->where('active', true)
            ->whereNotIn('brand_id', $selectedBrandIds->isEmpty() ? [0] : $selectedBrandIds->all())
            ->update(['active' => false, 'assigned_until' => today()]);

        foreach ($selectedBrandIds as $brandId) {
            if (! $profile->brandAssignments()->where('brand_id', $brandId)->where('active', true)->exists()) {
                $profile->brandAssignments()->create(['brand_id' => $brandId, 'assigned_from' => today(), 'active' => true]);
            }
        }
        if ($user->isActive() && $representativeType === 'dsr') {
            $user->assignRole('DSR');
        } else {
            $user->removeRole('DSR');
        }

        // Route assignments are suggestions for SRs and access boundaries for DSRs.
        $selectedRetailerIds = collect($validated['retailer_ids'] ?? [])->map(fn (mixed $id): int => (int) $id)->unique()->values();
        $profile->retailers()
            ->where('active', true)
            ->whereNotIn('retailer_id', $selectedRetailerIds->isEmpty() ? [0] : $selectedRetailerIds->all())
            ->update(['active' => false, 'assigned_until' => today()]);

        foreach ($selectedRetailerIds as $retailerId) {
            $retailer = Retailer::query()->findOrFail($retailerId);
            if ($representativeType === 'dsr') {
                DsrRetailer::query()
                    ->where('retailer_id', $retailer->id)
                    ->where('dsr_profile_id', '!=', $profile->id)
                    ->where('active', true)
                    ->whereHas('dsr', fn ($query) => $query->where('representative_type', 'dsr'))
                    ->update(['active' => false, 'assigned_until' => today()]);
            }

            if (! $profile->retailers()->where('retailer_id', $retailer->id)->where('active', true)->exists()) {
                $profile->retailers()->create(['retailer_id' => $retailer->id, 'assigned_from' => today(), 'active' => true]);
            }
        }
    }

    private function retailerDirectory(): Collection
    {
        return Retailer::query()->active()->whereHas('customer', fn ($query) => $query->active())->with('customer')->orderBy('retailer_code')->get();
    }
}
