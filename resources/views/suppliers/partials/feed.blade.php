<div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card"
     x-data="{
         filter: 'all',
         search: '',
         matches(type, title, body) {
             if (this.filter !== 'all' && type !== this.filter) return false;
             const q = this.search.trim().toLowerCase();
             if (!q) return true;
             return title.toLowerCase().includes(q) || body.toLowerCase().includes(q);
         }
     }">
    <div class="flex items-center gap-3 pb-4 mb-5 border-b border-line">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
            <x-icon name="bell" class="size-5" />
        </div>
        <div>
            <h2 class="text-base sm:text-lg font-bold text-ink">Notifications &amp; Activity</h2>
            <p class="text-xs text-muted">New purchase orders and every payment recorded against {{ $supplier->name }}, with branch-wise dues cleared / still owing.</p>
        </div>
    </div>

    @if($feed->isEmpty())
        <x-empty-state message="No notifications yet — new purchase orders and recorded payments will appear here." />
    @else
        {{-- Filter & Search Toolbar --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between mb-4">
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" x-on:click="filter = 'all'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'all' ? 'bg-brand-500 text-on-brand shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    All ({{ $feed->count() }})
                </button>
                <button type="button" x-on:click="filter = 'info'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'info' ? 'bg-brand-500 text-on-brand shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    Orders &amp; Info
                </button>
                <button type="button" x-on:click="filter = 'success'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'success' ? 'bg-success text-white shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    Payments
                </button>
                <button type="button" x-on:click="filter = 'warning'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'warning' ? 'bg-warning text-white shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    Alerts
                </button>
            </div>
            <div class="relative w-full sm:w-64">
                <x-icon name="search" class="size-4 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="search" x-model="search" placeholder="Search activity..."
                       class="w-full rounded-xl border border-line bg-surface pl-9 pr-3 py-2 text-xs text-ink placeholder:text-muted focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-all">
            </div>
        </div>

        <div class="space-y-3">
            @foreach($feed as $notification)
                @php
                    $notifType = $notification->data['type'] ?? 'info';
                    $notifTitle = $notification->data['title'] ?? 'Notification';
                    $notifBody = $notification->data['body'] ?? '';
                @endphp
                <div class="flex items-start gap-3 rounded-2xl border border-line bg-soft/40 px-4 py-3 transition-colors hover:bg-soft/70"
                     x-show="matches(@js($notifType), @js($notifTitle), @js($notifBody))">
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-xl
                        @if($notifType === 'success') bg-success/10 text-success
                        @elseif($notifType === 'warning') bg-warning/10 text-warning
                        @else bg-brand-500/10 text-brand-500 @endif">
                        <x-icon :name="$notifType === 'success' ? 'payments' : ($notifType === 'warning' ? 'alert-triangle' : 'truck')" class="size-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <p class="text-sm font-semibold text-ink">{{ $notifTitle }}</p>
                            @if($notification->read_at === null)
                                <span class="size-2 rounded-full bg-brand-500 shrink-0" title="Unread"></span>
                            @endif
                        </div>
                        <p class="text-xs text-muted mt-0.5 leading-relaxed">{{ $notifBody }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <span class="block text-[11px] font-medium text-ink whitespace-nowrap">{{ $notification->created_at->diffForHumans() }}</span>
                        <span class="block text-[10px] text-muted whitespace-nowrap tabular-nums">{{ $notification->created_at->format('d M Y, h:i A') }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
