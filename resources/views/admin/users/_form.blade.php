@php
    $isEdit = isset($user) && $user !== null;
    $selectedRoles = collect(old('roles', $isEdit ? $user->roles->pluck('name')->all() : []))
        ->map(fn ($role): string => (string) $role)
        ->values()
        ->all();

    $autoBranchId = ! $isEdit && $locations->count() === 1 && ! (auth()->user()?->isSuperAdmin() ?? false)
        ? (string) $locations->first()->id
        : '';

    $initialBranchId = (string) old('branch_id', $isEdit ? ($user->branch_id ?? '') : $autoBranchId);

    $roleDescriptions = [
        'Outlet Manager' => [
            'scope' => 'Branch',
            'desc' => 'Manages POS, sales, purchases & stock for their assigned branch.',
        ],
        'Manager' => [
            'scope' => 'Branch',
            'desc' => 'Branch operations manager with user management & approval access.',
        ],
        'Sales Staff' => [
            'scope' => 'Branch',
            'desc' => 'POS billing, sales orders, invoices & customer collections.',
        ],
        'Storekeeper' => [
            'scope' => 'Branch',
            'desc' => 'Inventory control, stock adjustments, transfers & receiving.',
        ],
        'Accountant' => [
            'scope' => 'Branch',
            'desc' => 'Cash & bank accounts, expenses, payments & financial reports.',
        ],
        'Supplier' => [
            'scope' => 'External Portal',
            'desc' => 'Vendor login only — opens their linked Supplier Portal profile.',
        ],
        'Super Admin' => [
            'scope' => 'All Branches',
            'desc' => 'Unrestricted access across all branches, users & system settings.',
        ],
    ];
@endphp

{{-- Validation Summary --}}
@if ($errors->any())
    <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 flex items-start gap-3">
        <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-danger/15 text-danger">
            <x-icon name="alert-triangle" class="size-4" />
        </div>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-danger">Please fix the highlighted fields</p>
            <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs text-ink/90">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

<div
    x-data="{
        selectedRoles: @js($selectedRoles),
        branchId: @js($initialBranchId),
        showPassword: false,
        showConfirm: false,
        branchScopedRoles: ['Outlet Manager', 'Manager', 'Sales Staff', 'Storekeeper', 'Accountant'],
        get hasSupplier() {
            return this.selectedRoles.includes('Supplier');
        },
        get hasSuperAdmin() {
            return this.selectedRoles.includes('Super Admin');
        },
        get hasBranchRole() {
            return this.selectedRoles.some((role) => this.branchScopedRoles.includes(role));
        },
        get needsBranchWarning() {
            return this.hasBranchRole && !this.hasSuperAdmin && !this.branchId;
        },
        isRoleSelected(roleName) {
            return this.selectedRoles.includes(roleName);
        }
    }"
    class="space-y-6"
>
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {{-- Left Column: Account Details --}}
        <div class="lg:col-span-7 rounded-3xl border border-line bg-surface p-6 sm:p-7 shadow-card space-y-5">
            <div class="flex items-center gap-3 pb-4 border-b border-line">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="drivers" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Account Details</h2>
                    <p class="text-xs text-muted">Identity, login email, phone contact, and account status.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label for="name" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Full Name <span class="text-danger">*</span>
                    </label>
                    <input type="text" id="name" name="name" value="{{ old('name', $user?->name) }}" required
                           placeholder="e.g. RM Anik"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('name') border-danger @enderror">
                    @error('name')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="email" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Email Address <span class="text-danger">*</span>
                    </label>
                    <input type="email" id="email" name="email" value="{{ old('email', $user?->email) }}" required
                           placeholder="e.g. anik@cberp.local"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('email') border-danger @enderror">
                    @error('email')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="phone" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Phone Number
                    </label>
                    <input type="text" id="phone" name="phone" value="{{ old('phone', $user?->phone) }}"
                           placeholder="e.g. +8801712345678"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all tabular-nums @error('phone') border-danger @enderror">
                    @error('phone')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="status" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Account Status <span class="text-danger">*</span>
                    </label>
                    <select id="status" name="status" required
                            class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('status') border-danger @enderror">
                        @php $currentStatus = old('status', $isEdit ? $user->status->value : 'active'); @endphp
                        <option value="active" @selected($currentStatus === 'active')>Active</option>
                        <option value="inactive" @selected($currentStatus === 'inactive')>Inactive</option>
                    </select>
                    @error('status')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Right Column: Security & Password --}}
        <div class="lg:col-span-5 rounded-3xl border border-line bg-surface p-6 sm:p-7 shadow-card space-y-5">
            <div class="flex items-center gap-3 pb-4 border-b border-line">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-svg.key class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">{{ $isEdit ? 'Password Update' : 'Security & Password' }}</h2>
                    <p class="text-xs text-muted">
                        {{ $isEdit ? 'Leave blank to keep the existing password.' : 'Set a strong initial login password for this account.' }}
                    </p>
                </div>
            </div>

            <div class="space-y-4">
                <div>
                    <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        {{ $isEdit ? 'New Password' : 'Password' }}
                        @unless($isEdit)<span class="text-danger">*</span>@endunless
                    </label>
                    <div class="relative">
                        <input :type="showPassword ? 'text' : 'password'" id="password" name="password"
                               @unless($isEdit) required @endunless
                               autocomplete="new-password"
                               placeholder="{{ $isEdit ? 'Leave blank to keep current' : 'Minimum 8 characters' }}"
                               class="w-full rounded-xl border border-line bg-surface pl-3.5 pr-11 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('password') border-danger @enderror">
                        <button type="button" @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-muted hover:text-ink transition-colors cursor-pointer">
                            <span x-show="!showPassword"><x-svg.eye class="size-4" /></span>
                            <span x-show="showPassword" x-cloak><x-svg.eye-close class="size-4" /></span>
                        </button>
                    </div>
                    @error('password')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        {{ $isEdit ? 'Confirm New Password' : 'Confirm Password' }}
                        @unless($isEdit)<span class="text-danger">*</span>@endunless
                    </label>
                    <div class="relative">
                        <input :type="showConfirm ? 'text' : 'password'" id="password_confirmation" name="password_confirmation"
                               @unless($isEdit) required @endunless
                               autocomplete="new-password"
                               placeholder="Re-enter password"
                               class="w-full rounded-xl border border-line bg-surface pl-3.5 pr-11 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                        <button type="button" @click="showConfirm = !showConfirm"
                                :aria-label="showConfirm ? 'Hide confirmation password' : 'Show confirmation password'"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-muted hover:text-ink transition-colors cursor-pointer">
                            <span x-show="!showConfirm"><x-svg.eye class="size-4" /></span>
                            <span x-show="showConfirm" x-cloak><x-svg.eye-close class="size-4" /></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Roles & Branch Assignment Card --}}
    <div class="rounded-3xl border border-line bg-surface p-6 sm:p-7 shadow-card space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between pb-4 border-b border-line">
            <div class="flex items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="roles" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Branch &amp; Role Assignment</h2>
                    <p class="text-xs text-muted">Assign the user's operational branch and select one or more roles.</p>
                </div>
            </div>
        </div>

        {{-- Branch Selector --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
            <div>
                <label for="branch_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Assigned Branch
                </label>
                <select id="branch_id" name="branch_id" x-model="branchId"
                        class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('branch_id') border-danger @enderror">
                    <option value="">— Select Branch —</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" @selected($initialBranchId === (string) $location->id)>{{ $location->name }}</option>
                    @endforeach
                </select>
                @error('branch_id')
                    <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Dynamic Branch Context Guidance --}}
            <div class="md:pt-6">
                <div x-show="needsBranchWarning" x-cloak
                     class="rounded-2xl border border-warning/30 bg-warning/10 px-4 py-3 text-xs text-ink flex items-start gap-2.5">
                    <x-icon name="alert-triangle" class="size-4 text-warning shrink-0 mt-0.5" />
                    <div>
                        <span class="font-semibold text-warning">Branch recommended:</span>
                        <span>Outlet Managers and branch staff only see records belonging to their assigned branch. Select a branch above so they can operate immediately.</span>
                    </div>
                </div>

                <div x-show="!needsBranchWarning && hasSuperAdmin" x-cloak
                     class="rounded-2xl border border-line bg-soft/70 px-4 py-3 text-xs text-muted flex items-start gap-2.5">
                    <x-svg.info-circle class="size-4 text-brand-500 shrink-0 mt-0.5" />
                    <span><strong class="text-ink">Super Admin</strong> has unrestricted access across every branch, regardless of branch selection.</span>
                </div>

                <div x-show="!needsBranchWarning && !hasSuperAdmin && hasSupplier && !hasBranchRole" x-cloak
                     class="rounded-2xl border border-line bg-soft/70 px-4 py-3 text-xs text-muted flex items-start gap-2.5">
                    <x-svg.info-circle class="size-4 text-brand-500 shrink-0 mt-0.5" />
                    <span><strong class="text-ink">Supplier</strong> logins only view their own Supplier Portal; assigning a branch is optional.</span>
                </div>

                <div x-show="!needsBranchWarning && !hasSuperAdmin && (!hasSupplier || hasBranchRole)"
                     class="rounded-2xl border border-line bg-soft/70 px-4 py-3 text-xs text-muted flex items-start gap-2.5">
                    <x-icon name="warehouse" class="size-4 text-brand-500 shrink-0 mt-0.5" />
                    <span>All non-Super-Admin staff are isolated to the branch selected here.</span>
                </div>
            </div>
        </div>

        {{-- Roles Grid --}}
        <div class="space-y-3">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink">
                    Roles &amp; Access Scope
                </label>
                <span class="text-xs text-muted">
                    Select <strong class="text-ink">Supplier</strong> only for external vendor portal logins.
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($roles as $role)
                    @php
                        $meta = $roleDescriptions[$role->name] ?? [
                            'scope' => 'Custom',
                            'desc' => 'Custom permission set configured in Roles & Permissions.',
                        ];
                    @endphp
                    <label
                        data-role="{{ $role->name }}"
                        :class="selectedRoles.includes($el.dataset.role)
                            ? 'border-brand-500 bg-brand-500/8 ring-1 ring-brand-500/30'
                            : 'border-line bg-surface hover:border-brand-500/40 hover:bg-soft/50'"
                        class="group flex items-start gap-3 rounded-2xl border p-3.5 cursor-pointer transition-all select-none"
                    >
                        <input type="checkbox"
                               name="roles[]"
                               value="{{ $role->name }}"
                               x-model="selectedRoles"
                               @checked(in_array($role->name, $selectedRoles, true))
                               class="mt-0.5 size-4 rounded border-line text-brand-500 focus:ring-brand-500/30 cursor-pointer shrink-0">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-ink">{{ $role->name }}</span>
                                <span class="inline-flex items-center rounded-full bg-soft px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-muted border border-line/60">
                                    {{ $meta['scope'] }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs leading-relaxed text-muted">{{ $meta['desc'] }}</p>
                        </div>
                    </label>
                @endforeach
            </div>

            @error('roles')
                <p class="text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
            @error('roles.*')
                <p class="text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- Conditional Supplier Profile Section (Only shown when Supplier role is selected) --}}
        <div x-show="hasSupplier"
             x-cloak
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 -translate-y-1"
             x-transition:enter-end="opacity-100 translate-y-0"
             class="rounded-2xl border border-brand-500/30 bg-brand-500/5 p-5 space-y-4">
            <div class="flex items-start gap-3">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-500/15 text-brand-500">
                    <x-icon name="truck" class="size-4" />
                </div>
                <div>
                    <h3 class="text-sm font-bold text-ink">Supplier Portal Profile</h3>
                    <p class="text-xs text-muted mt-0.5">
                        Required because the <strong class="text-ink">Supplier</strong> role is selected. Creates or links a vendor profile in Suppliers so this login opens their own Supplier Portal.
                    </p>
                </div>
            </div>

            <div class="max-w-xl">
                <label for="supplier_name" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Supplier / Company Name <span class="text-danger">*</span>
                </label>
                <input type="text"
                       id="supplier_name"
                       name="supplier_name"
                       value="{{ old('supplier_name', $isEdit ? $user->supplier?->name : null) }}"
                       :disabled="!hasSupplier"
                       :required="hasSupplier"
                       placeholder="e.g. Matin Traders Ltd"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('supplier_name') border-danger @enderror">
                @error('supplier_name')
                    <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </div>

    {{-- Form Footer Actions --}}
    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3 pt-2">
        <a href="{{ route('users.index') }}"
           class="btn-scale inline-flex items-center justify-center rounded-2xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink hover:bg-soft hover:border-brand-500/40 transition-colors">
            Cancel
        </a>
        <button type="submit"
                class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 px-6 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
            <x-icon name="check" class="size-4" />
            <span>{{ $isEdit ? 'Update User' : 'Create User' }}</span>
        </button>
    </div>
</div>
