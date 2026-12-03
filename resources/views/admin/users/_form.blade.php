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
        'DSR' => [
            'scope' => 'Field Sales',
            'desc' => 'Carries assigned hand stock, sells to retailers, collects dues, and submits deposits.',
        ],
        'SR' => [
            'scope' => 'Field Sales',
            'desc' => 'Field sales representative for flexible retailer visits and sales activity without DSR cash custody.',
        ],
        'Super Admin' => [
            'scope' => 'All Branches',
            'desc' => 'Unrestricted access across all branches, users & system settings.',
        ],
    ];

    $initialName = (string) old('name', $user?->name ?? '');
    $initialEmail = (string) old('email', $user?->email ?? '');
    $initialPhone = (string) old('phone', $user?->phone ?? '');
    $dsrProfile = $isEdit ? $user->dsrProfile : null;
    $isDsr = (bool) old('is_dsr', collect($selectedRoles)->intersect(['DSR', 'SR'])->isNotEmpty());
    $dsrRetailerIds = old('retailer_ids', $dsrProfile?->retailers()->where('active', true)->pluck('retailer_id')->all() ?? []);
    $dsrBrandIds = old('brand_ids', $dsrProfile?->brandAssignments()->where('active', true)->pluck('brand_id')->all() ?? []);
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
        name: @js($initialName),
        email: @js($initialEmail),
         phone: @js($initialPhone),
         isDsr: @js($isDsr),
         settlementFrequency: @js(old('settlement_frequency', $dsrProfile?->settlement_frequency ?? 'weekly')),
         retailerSearch: '',
        showPassword: false,
        showConfirm: false,
        branchScopedRoles: ['Outlet Manager', 'Manager', 'Sales Staff', 'Storekeeper', 'Accountant'],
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
                    <input type="text" id="name" name="name" value="{{ old('name', $user?->name) }}" x-model="name" required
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
                    <input type="email" id="email" name="email" value="{{ old('email', $user?->email) }}" x-model="email" required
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
                    <input type="text" id="phone" name="phone" value="{{ old('phone', $user?->phone) }}" x-model="phone"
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

                <div x-show="!needsBranchWarning && !hasSuperAdmin"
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

    </div>

    <div class="rounded-3xl border border-line bg-surface p-6 sm:p-7 shadow-card space-y-6"
         x-effect="if (selectedRoles.includes('DSR') || selectedRoles.includes('SR')) { isDsr = true; }">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between pb-4 border-b border-line">
            <div class="flex items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="trips" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Field Representative Setup</h2>
                    <p class="text-xs text-muted">Configure the field representative profile, settlement cadence, territory, brand scope, and retailer route assignments.</p>
                </div>
            </div>

            <label class="inline-flex items-center gap-2.5 rounded-2xl border border-line bg-surface px-3.5 py-2 text-xs sm:text-sm font-semibold text-ink shadow-2xs cursor-pointer hover:border-brand-500/40 transition-colors shrink-0">
                <input type="checkbox" x-model="isDsr" class="size-4 rounded border-line text-brand-500 focus:ring-brand-500/30 cursor-pointer">
                <span>Configure field representative settings</span>
            </label>
        </div>

        <div x-show="isDsr" x-cloak class="space-y-5">
            <div class="grid gap-5 sm:grid-cols-3">
                <div>
                    <label for="settlement_frequency" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Settlement Frequency
                    </label>
                    <select id="settlement_frequency" name="settlement_frequency" x-model="settlementFrequency"
                            class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                        <option value="weekly">Weekly</option>
                        <option value="daily">Daily</option>
                        <option value="custom">Custom</option>
                    </select>
                </div>

                <div>
                    <label for="territory" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Assigned Territory / Area
                    </label>
                    <input id="territory" name="territory" value="{{ old('territory', $dsrProfile?->territory ?? '') }}"
                           placeholder="e.g. Cox's Bazar Sadar"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                </div>

                <div>
                    <label for="joined_at" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Joining Date
                    </label>
                    <input id="joined_at" type="date" name="joined_at" value="{{ old('joined_at', $dsrProfile?->joined_at?->format('Y-m-d') ?? '') }}"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                </div>
            </div>

            <div x-show="settlementFrequency === 'custom'" x-cloak>
                <label for="custom_settlement_frequency" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Custom Settlement Schedule
                </label>
                <input id="custom_settlement_frequency" name="custom_settlement_frequency"
                       value="{{ old('custom_settlement_frequency', $dsrProfile?->custom_settlement_frequency ?? '') }}"
                       placeholder="e.g. Every 10 days or Month-end"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                <p class="mt-1 text-xs text-muted">Describe when the representative must settle collected cash and outstanding stock.</p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="representative_address" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Representative Address
                    </label>
                    <textarea id="representative_address" name="representative_address" rows="2" placeholder="Home or operational hub address"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">{{ old('representative_address', $dsrProfile?->address ?? '') }}</textarea>
                </div>

                <div>
                    <label for="profile_note" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Representative Notes
                    </label>
                    <textarea id="profile_note" name="profile_note" rows="2" placeholder="Route notes or commission instructions"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">{{ old('profile_note', $dsrProfile?->note ?? '') }}</textarea>
                </div>
            </div>

            {{-- Assigned Product Brands --}}
            <div class="rounded-2xl border border-line bg-soft/35 p-4 sm:p-5 space-y-3">
                <div>
                    <p class="text-sm font-bold text-ink">Assigned product brands <span class="text-xs font-normal text-muted">(optional)</span></p>
                    <p class="mt-0.5 text-xs text-muted">When brands are selected, the representative can only sell products from those brands. Leave blank for no brand restriction.</p>
                </div>
                <div class="flex flex-wrap gap-2.5">
                    @forelse(($brands ?? collect()) as $brand)
                        <label class="inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-3.5 py-2 text-sm font-medium text-ink cursor-pointer hover:border-brand-500/40 transition-colors">
                            <input type="checkbox" name="brand_ids[]" value="{{ $brand->id }}" @checked(in_array($brand->id, $dsrBrandIds)) class="size-4 rounded border-line text-brand-500 focus:ring-brand-500/30">
                            <span>{{ $brand->name }}</span>
                        </label>
                    @empty
                        <p class="text-xs text-muted">Create brands in Master Data before assigning product responsibilities.</p>
                    @endforelse
                </div>
            </div>

            {{-- Assigned Route Retailers --}}
            <div class="rounded-2xl border border-line bg-soft/35 p-4 sm:p-5 space-y-4">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-bold text-ink">Assigned route retailers <span class="text-xs font-normal text-muted">(optional)</span></p>
                        <p class="mt-0.5 text-xs text-muted">DSR sales are limited to active assigned retailers. SRs may serve retailers outside their suggested route.</p>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        @if(($retailers ?? collect())->isNotEmpty())
                            <input type="search" x-model="retailerSearch" placeholder="Filter retailers..."
                                   class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs text-ink placeholder:text-muted focus:border-brand-500 focus:outline-hidden">
                        @endif
                        <a href="{{ route('retailers.index') }}" target="_blank" class="text-xs font-semibold text-brand-500 hover:text-brand-600 whitespace-nowrap">Open Retailer Directory ↗</a>
                    </div>
                </div>

                <div class="grid max-h-80 gap-3 overflow-y-auto pr-1 sm:grid-cols-2 lg:grid-cols-3 custom-scrollbar">
                    @forelse(($retailers ?? collect()) as $retailer)
                        @php
                            $searchHaystack = strtolower(trim(($retailer->customer?->name ?? '') . ' ' . $retailer->retailer_code . ' ' . ($retailer->customer?->mobile ?? '')));
                        @endphp
                        <label x-show="!retailerSearch || @js($searchHaystack).includes(retailerSearch.toLowerCase())"
                               class="flex cursor-pointer gap-3 rounded-xl border border-line bg-surface p-3 text-sm transition hover:border-brand-500/40">
                            <input type="checkbox" name="retailer_ids[]" value="{{ $retailer->id }}" @checked(in_array($retailer->id, $dsrRetailerIds)) class="mt-0.5 size-4 rounded border-line text-brand-500 focus:ring-brand-500/30 shrink-0">
                            <span class="min-w-0">
                                <span class="block truncate font-semibold text-ink">{{ $retailer->customer?->name }}</span>
                                <span class="mt-0.5 block truncate text-xs text-muted tabular-nums">{{ $retailer->retailer_code }} · {{ $retailer->customer?->mobile ?: 'No mobile' }}</span>
                                <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $retailer->customer?->is_provisional ? 'bg-warning/15 text-warning' : 'bg-success/15 text-success' }}">
                                    {{ $retailer->customer?->is_provisional ? 'Provisional' : 'Verified' }}
                                </span>
                            </span>
                        </label>
                    @empty
                        <div class="sm:col-span-2 lg:col-span-3 rounded-xl border border-dashed border-line p-4 text-sm text-muted">
                            No active retailers are available yet. Create or activate an accounting customer, then manage it from the Retailer Directory.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
        @error('is_dsr')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
        @error('settlement_frequency')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
        @error('retailer_ids')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
        @error('brand_ids')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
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
