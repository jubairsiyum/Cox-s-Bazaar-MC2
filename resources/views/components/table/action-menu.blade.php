@props([
    'label' => 'Row actions',
])

<div class="inline-flex items-center justify-end">
    {{-- Wide Desktop (>= 1536px): show inline action buttons directly --}}
    <div class="hidden 2xl:inline-flex items-center justify-end gap-1.5">
        {{ $slot }}
    </div>

    {{-- Laptop / MacBook Air / Tablet / Mobile (< 1536px): compact 3-dot popover menu --}}
    <div class="relative inline-flex 2xl:hidden"
         x-data="{
             open: false,
             top: 0,
             right: 0,
             flipUp: false,
             toggle() {
                 if (this.open) {
                     this.open = false;
                     return;
                 }
                 const rect = this.$refs.trigger.getBoundingClientRect();
                 const spaceBelow = window.innerHeight - rect.bottom;
                 this.flipUp = spaceBelow < 210 && rect.top > 210;
                 this.top = this.flipUp ? rect.top - 6 : rect.bottom + 6;
                 this.right = Math.max(12, window.innerWidth - rect.right);
                 this.open = true;
             }
         }"
         @keydown.escape.window="open = false"
         @scroll.window="open = false"
         @resize.window="open = false">
        <button type="button"
                x-ref="trigger"
                @click.stop="toggle()"
                :aria-expanded="open"
                aria-label="{{ $label }}"
                title="{{ $label }}"
                class="inline-flex size-8 items-center justify-center rounded-xl border border-line bg-surface text-muted shadow-2xs transition-colors hover:border-brand-500/40 hover:bg-soft hover:text-ink cursor-pointer"
                :class="open ? 'border-brand-500/50 bg-soft text-brand-500' : ''">
            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <circle cx="5" cy="12" r="1.75" />
                <circle cx="12" cy="12" r="1.75" />
                <circle cx="19" cy="12" r="1.75" />
            </svg>
        </button>

        <template x-teleport="body">
            <div x-show="open"
                 x-cloak
                 @click.outside="open = false"
                 @click="open = false"
                 x-transition:enter="transition ease-out duration-150"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-100"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 :style="`position: fixed; z-index: 99999; right: ${right}px; ${flipUp ? 'bottom: ' + (window.innerHeight - top) + 'px;' : 'top: ' + top + 'px;'}`"
                 class="erp-action-popover min-w-[168px] max-w-[240px] rounded-2xl border border-line bg-surface p-1.5 shadow-xl ring-1 ring-ink/5 flex flex-col gap-0.5">
                {{ $slot }}
            </div>
        </template>
    </div>
</div>
