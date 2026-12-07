@php
    $user = auth()->user();
    $unreadCount = \App\Services\NotificationService::unreadCountFor($user);
    $dropdownUrl = route('notifications.dropdown', [], false);
    $indexUrl = route('notifications.index', [], false);
    $readAllUrl = route('notifications.read-all', [], false);
@endphp

<div class="relative"
     x-data="{
        notifyOpen: false,
        activeTab: 'all',
        unreadCount: {{ (int) $unreadCount }},
        loaded: false,
        loading: false,
        loadError: false,
        markingAll: false,
        items: [],
        dropdownUrl: @js($dropdownUrl),
        indexUrl: @js($indexUrl),
        readAllUrl: @js($readAllUrl),
        csrf: @js(csrf_token()),

        async toggle() {
            this.notifyOpen = !this.notifyOpen;
            if (this.notifyOpen && !this.loaded && !this.loading) {
                await this.fetchDropdown();
            }
        },

        async fetchDropdown() {
            this.loading = true;
            this.loadError = false;
            try {
                const response = await fetch(this.dropdownUrl, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    throw new Error('Request failed');
                }
                const payload = await response.json();
                this.items = Array.isArray(payload.items) ? payload.items : [];
                if (typeof payload.unread_count === 'number') {
                    this.unreadCount = payload.unread_count;
                    this.syncSidebarBadges();
                }
                this.loaded = true;
            } catch (error) {
                this.loadError = true;
            } finally {
                this.loading = false;
            }
        },

        isVisible(item) {
            if (!item) return false;
            if (this.activeTab === 'unread') return !item.read;
            if (this.activeTab === 'approvals') return item.type === 'warning';
            return true;
        },

        filteredItems() {
            return this.items.filter((item) => this.isVisible(item));
        },

        approvalsCount() {
            return this.items.filter((item) => item.type === 'warning' && !item.read).length;
        },

        typeBadgeClasses(type) {
            if (type === 'warning') return 'bg-warning/10 text-warning ring-warning/25';
            if (type === 'success') return 'bg-success/10 text-success ring-success/25';
            if (type === 'error') return 'bg-danger/10 text-danger ring-danger/25';
            return 'bg-brand-500/10 text-brand-500 ring-brand-500/25';
        },

        typePillClasses(type) {
            if (type === 'warning') return 'bg-warning/10 text-warning';
            if (type === 'success') return 'bg-success/10 text-success';
            if (type === 'error') return 'bg-danger/10 text-danger';
            return 'bg-brand-500/10 text-brand-500';
        },

        typeDotClasses(type) {
            if (type === 'warning') return 'bg-warning';
            if (type === 'success') return 'bg-success';
            if (type === 'error') return 'bg-danger';
            return 'bg-brand-500';
        },

        typeLabel(type) {
            if (type === 'warning') return 'Approval';
            if (type === 'success') return 'Approved';
            if (type === 'error') return 'Rejected';
            return 'Update';
        },

        syncSidebarBadges() {
            const label = this.unreadCount > 99 ? '99+' : String(this.unreadCount);
            document.querySelectorAll('[data-notifications-badge]').forEach((el) => {
                if (this.unreadCount > 0) {
                    el.textContent = label;
                    el.style.display = '';
                } else {
                    el.style.display = 'none';
                }
            });
            document.querySelectorAll('[data-notifications-dot]').forEach((el) => {
                el.style.display = this.unreadCount > 0 ? '' : 'none';
            });
        },

        markRead(item, navigateUrl = null) {
            if (item && !item.read) {
                item.read = true;
                this.unreadCount = Math.max(0, this.unreadCount - 1);
                this.syncSidebarBadges();
                fetch(item.read_url, {
                    method: 'PATCH',
                    keepalive: true,
                    headers: {
                        'X-CSRF-TOKEN': this.csrf,
                        'Accept': 'application/json',
                    },
                }).catch(() => {});
            }
            if (navigateUrl) {
                window.location.href = navigateUrl;
            }
        },

        async markAllRead() {
            if (this.markingAll || this.unreadCount === 0) {
                return;
            }

            this.markingAll = true;
            try {
                const response = await fetch(this.readAllUrl, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': this.csrf,
                        'Accept': 'application/json',
                    },
                });

                if (!response.ok) {
                    throw new Error('Request failed');
                }

                if (window.location.pathname === this.indexUrl) {
                    window.location.reload();
                    return;
                }

                this.items.forEach((item) => {
                    item.read = true;
                });
                this.unreadCount = 0;
                this.syncSidebarBadges();
                window.Alpine?.store('toast')?.show('All notifications marked as read.', 'success');
            } catch (error) {
                window.Alpine?.store('toast')?.show('Could not mark notifications as read. Please try again.', 'error');
            } finally {
                this.markingAll = false;
            }
        }
     }"
     @click.outside="notifyOpen = false"
     @keydown.escape.window="notifyOpen = false">

    {{-- Topbar Bell Trigger --}}
    <button type="button"
            @click="toggle()"
            class="relative grid size-11 place-items-center rounded-full bg-surface text-muted shadow-card transition-[transform,background-color,color,box-shadow] duration-200 hover:text-ink active:scale-[0.97] cursor-pointer"
            :class="notifyOpen ? 'ring-2 ring-brand-500/25 text-brand-500' : ''"
            aria-label="Notifications"
            :aria-expanded="notifyOpen ? 'true' : 'false'">
        <x-icon name="bell" class="size-5" />
        <template x-if="unreadCount > 0">
            <span class="absolute -right-0.5 -top-0.5 flex h-[19px] min-w-[19px] items-center justify-center rounded-full bg-danger px-1 text-[10px] font-bold leading-none text-white ring-2 ring-surface tabular-nums shadow-xs">
                <span x-text="unreadCount > 99 ? '99+' : unreadCount"></span>
            </span>
        </template>
    </button>

    {{-- Polished Notification Panel / Modal (lazy-loaded on first open) --}}
    <div x-show="notifyOpen" x-cloak
         x-transition:enter="transition duration-200 ease-[cubic-bezier(.16,1,.3,1)]"
         x-transition:enter-start="opacity-0 scale-95 -translate-y-2"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition duration-150 ease-in"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         role="dialog"
         aria-label="Notifications panel"
         class="fixed right-3 top-[4.75rem] z-50 w-[calc(100vw-1.5rem)] max-w-[420px] origin-top-right overflow-hidden rounded-3xl border border-line bg-surface shadow-2xl sm:absolute sm:right-0 sm:top-auto sm:mt-2.5 sm:w-[410px]">

        {{-- Header --}}
        <div class="border-b border-line bg-canvas/45 px-5 pt-4 pb-3.5">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="grid size-9 shrink-0 place-items-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="bell" class="size-4.5" />
                    </span>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm font-bold tracking-tight text-ink">Notifications</h3>
                            <span x-show="unreadCount > 0"
                                  class="inline-flex items-center rounded-full bg-brand-500/10 px-2 py-0.5 text-[10px] font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums"
                                  x-text="unreadCount + ' new'"></span>
                            <span x-show="unreadCount === 0" x-cloak
                                  class="inline-flex items-center rounded-full bg-success/10 px-2 py-0.5 text-[10px] font-semibold text-success">
                                All read
                            </span>
                        </div>
                        <p class="mt-0.5 text-[11px] text-muted truncate">Approvals, transfers &amp; stock activity</p>
                    </div>
                </div>

                <button type="button"
                        @click="notifyOpen = false"
                        class="grid size-8 shrink-0 place-items-center rounded-xl text-muted transition-colors hover:bg-soft hover:text-ink cursor-pointer"
                        aria-label="Close notifications">
                    <x-svg.x class="size-4" />
                </button>
            </div>

            {{-- Instant Filter Tabs --}}
            <div x-show="loaded && items.length > 0" x-cloak class="mt-3.5 grid grid-cols-3 gap-1 rounded-2xl border border-line bg-surface p-1 text-xs">
                <button type="button"
                        @click="activeTab = 'all'"
                        class="flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-1.5 font-semibold transition-all cursor-pointer"
                        :class="activeTab === 'all' ? 'bg-brand-500 text-on-brand shadow-xs' : 'text-muted hover:text-ink hover:bg-soft/60'">
                    <span>All</span>
                    <span class="rounded-full px-1.5 py-0.2 text-[10px] tabular-nums"
                          :class="activeTab === 'all' ? 'bg-white/20 text-on-brand' : 'bg-soft text-muted'"
                          x-text="items.length"></span>
                </button>
                <button type="button"
                        @click="activeTab = 'unread'"
                        class="flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-1.5 font-semibold transition-all cursor-pointer"
                        :class="activeTab === 'unread' ? 'bg-brand-500 text-on-brand shadow-xs' : 'text-muted hover:text-ink hover:bg-soft/60'">
                    <span>Unread</span>
                    <span class="rounded-full px-1.5 py-0.2 text-[10px] tabular-nums"
                          :class="activeTab === 'unread' ? 'bg-white/20 text-on-brand' : 'bg-soft text-brand-500'"
                          x-text="unreadCount"></span>
                </button>
                <button type="button"
                        @click="activeTab = 'approvals'"
                        class="flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-1.5 font-semibold transition-all cursor-pointer"
                        :class="activeTab === 'approvals' ? 'bg-brand-500 text-on-brand shadow-xs' : 'text-muted hover:text-ink hover:bg-soft/60'">
                    <span>Approvals</span>
                    <span x-show="approvalsCount() > 0"
                          class="rounded-full px-1.5 py-0.2 text-[10px] tabular-nums"
                          :class="activeTab === 'approvals' ? 'bg-white/20 text-on-brand' : 'bg-warning/15 text-warning'"
                          x-text="approvalsCount()"></span>
                </button>
            </div>
        </div>

        {{-- Notification Feed --}}
        <div class="max-h-[380px] overflow-y-auto custom-scrollbar divide-y divide-line/70">
            <div x-show="loading" class="px-6 py-10 text-center text-xs text-muted">
                Loading notifications...
            </div>

            <div x-show="!loading && loadError" x-cloak class="px-6 py-10 text-center space-y-2">
                <p class="text-sm font-semibold text-danger">Could not load notifications.</p>
                <button type="button" @click="fetchDropdown()" class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:bg-soft cursor-pointer">Retry</button>
            </div>

            <template x-if="loaded && !loading && !loadError && items.length === 0">
                <div class="px-6 py-12 text-center">
                    <div class="mx-auto mb-3.5 grid size-14 place-items-center rounded-3xl bg-soft text-brand-500 ring-1 ring-line">
                        <x-icon name="bell" class="size-7" />
                    </div>
                    <p class="text-sm font-bold text-ink">No notifications yet</p>
                    <p class="mt-1 text-xs text-muted leading-relaxed">
                        Transfer approvals, purchase updates, and stock alerts will appear here.
                    </p>
                </div>
            </template>

            <template x-for="item in filteredItems()" :key="item.id">
                <div class="group relative flex items-start gap-3 px-4 py-3.5 transition-colors hover:bg-soft/50"
                     :class="item.read ? 'bg-surface' : 'bg-brand-500/[0.04]'">
                    <span x-show="!item.read"
                          class="absolute inset-y-3 left-0 w-1 rounded-r-full bg-brand-500"></span>

                    <span class="mt-0.5 grid size-10 shrink-0 place-items-center rounded-2xl ring-1"
                          :class="typeBadgeClasses(item.type)">
                        <x-icon name="bell" class="size-4.5" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <a :href="item.url"
                           @click.prevent="markRead(item, item.url)"
                           class="block focus:outline-hidden">
                            <div class="flex items-start justify-between gap-2">
                                <span class="text-[13px] leading-snug transition-colors group-hover:text-brand-500"
                                      :class="item.read ? 'font-medium text-muted' : 'font-bold text-ink'"
                                      x-text="item.title"></span>
                                <span x-show="!item.read"
                                      class="mt-1.5 size-2 shrink-0 rounded-full bg-brand-500 ring-2 ring-brand-500/20"></span>
                            </div>

                            <p x-show="item.body" class="mt-1 text-xs leading-relaxed text-muted line-clamp-2" x-text="item.body"></p>
                        </a>

                        <div class="mt-2 flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 text-[11px] text-muted">
                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                      :class="typePillClasses(item.type)">
                                    <span class="size-1.5 rounded-full" :class="typeDotClasses(item.type)"></span>
                                    <span x-text="typeLabel(item.type)"></span>
                                </span>
                                <span class="text-muted/50">&middot;</span>
                                <span x-text="item.created_at_human"></span>
                            </div>

                            <div class="flex items-center gap-1">
                                <button type="button"
                                        x-show="!item.read"
                                        @click.stop="markRead(item)"
                                        class="inline-flex items-center gap-1 rounded-lg border border-line bg-surface px-2 py-0.5 text-[10px] font-semibold text-muted transition-colors hover:border-success/50 hover:bg-success/10 hover:text-success cursor-pointer"
                                        title="Mark as read">
                                    <x-icon name="check" class="size-3" />
                                    <span>Read</span>
                                </button>
                                <a :href="item.url"
                                   @click.prevent="markRead(item, item.url)"
                                   class="inline-flex items-center gap-0.5 rounded-lg px-1.5 py-0.5 text-[10px] font-semibold text-brand-500 opacity-0 transition-opacity group-hover:opacity-100 hover:bg-brand-500/10">
                                    <span>Open</span>
                                    <x-icon name="arrow-up-right" class="size-3" />
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <template x-if="loaded && !loading && items.length > 0 && filteredItems().length === 0">
                <div class="px-6 py-10 text-center">
                    <div class="mx-auto mb-3 grid size-12 place-items-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                        <x-icon name="check" class="size-6" />
                    </div>
                    <p class="text-sm font-bold text-ink"
                       x-text="activeTab === 'approvals' ? 'No pending approvals' : 'You are all caught up!'"></p>
                    <p class="mt-1 text-xs text-muted"
                       x-text="activeTab === 'approvals' ? 'All transfer and order approvals are handled.' : 'Every recent notification has been marked as read.'"></p>
                </div>
            </template>
        </div>

        {{-- Footer Actions --}}
        <div class="flex items-center gap-2 border-t border-line bg-canvas/35 px-4 py-3">
            <form method="POST"
                  action="{{ route('notifications.read-all') }}"
                  @submit.prevent="markAllRead()"
                  class="flex-1"
                  x-show="unreadCount > 0">
                @csrf
                @method('PATCH')
                <button type="submit"
                        :disabled="markingAll"
                        class="btn-scale inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-2 text-xs font-semibold text-ink shadow-2xs transition-colors hover:bg-soft hover:text-brand-500 disabled:opacity-60 cursor-pointer">
                    <x-icon name="check" class="size-3.5 text-success" />
                    <span x-text="markingAll ? 'Marking...' : 'Mark all as read'">Mark all as read</span>
                </button>
            </form>

            <a href="{{ route('notifications.index') }}"
               class="btn-scale inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-brand-500 px-3.5 py-2 text-xs font-semibold text-on-brand shadow-xs transition-colors hover:bg-brand-600">
                <span>View all notifications</span>
                <x-icon name="arrow-up-right" class="size-3.5" />
            </a>
        </div>
    </div>
</div>