@php
    $imeiRows = array_values($imeiRows ?? []);
    $imeiErrors = collect($errors->getMessages())
        ->filter(fn ($messages, $key) => str_starts_with($key, 'imeis.'))
        ->map(fn ($messages) => $messages[0])
        ->all();
    $imeiInputClass = 'w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-mono text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all';
@endphp

<div x-data="imeiTable(@js($imeiRows), @js($imeiErrors))"
     @barcode-scanned.window="receiveScan($event.detail.code)"
     class="space-y-4">
    @error('imeis')
        <p class="text-xs font-medium text-danger">{{ $message }}</p>
    @enderror

    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-muted leading-relaxed">
            Scan or type each IMEI. <span class="font-semibold text-ink">Enter</span> moves to IMEI 2, then starts the next unit.
            Every unit needs at least one IMEI.
        </p>
        <span class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums sm:self-auto">
            <span x-text="okCount"></span>
            <span>units</span>
            <span>=</span>
            <span x-text="okCount"></span>
            <span>stock</span>
        </span>
    </div>

    <div class="space-y-2.5">
        <template x-for="(row, index) in rows" :key="row.key">
            <div class="grid grid-cols-[2rem_minmax(0,1fr)_minmax(0,1fr)_auto] items-start gap-2.5 rounded-2xl border p-3 transition-colors"
                 :class="rowMessage(index) ? 'border-danger/40 bg-danger/5' : 'border-line bg-canvas/40'">
                <span class="pt-2.5 text-center text-xs font-bold text-muted tabular-nums" x-text="index + 1"></span>

                <input type="text"
                       inputmode="numeric"
                       autocomplete="off"
                       data-imei-input
                       placeholder="IMEI 1"
                       aria-label="IMEI 1 for unit"
                       :name="'imeis[' + index + '][imei_1]'"
                       :data-imei-index="index"
                       data-imei-field="imei_1"
                       x-model="row.imei_1"
                       @focus="activate(index, 'imei_1')"
                       @blur="deactivate()"
                       @input="serverErrors = {}"
                       @keydown.enter.prevent="advance(index, 'imei_1')"
                       class="{{ $imeiInputClass }}">

                <input type="text"
                       inputmode="numeric"
                       autocomplete="off"
                       data-imei-input
                       placeholder="IMEI 2"
                       aria-label="IMEI 2 for unit"
                       :name="'imeis[' + index + '][imei_2]'"
                       :data-imei-index="index"
                       data-imei-field="imei_2"
                       x-model="row.imei_2"
                       @focus="activate(index, 'imei_2')"
                       @blur="deactivate()"
                       @input="serverErrors = {}"
                       @keydown.enter.prevent="advance(index, 'imei_2')"
                       class="{{ $imeiInputClass }}">

                <button type="button"
                        @click="removeRow(index)"
                        title="Remove this unit"
                        aria-label="Remove this unit"
                        class="btn-scale mt-0.5 inline-flex size-10 items-center justify-center rounded-xl border border-line bg-surface text-muted hover:border-danger/40 hover:bg-danger/10 hover:text-danger transition-colors cursor-pointer">
                    <x-svg.x class="size-3.5" />
                </button>

                <p x-show="rowMessage(index)" x-cloak class="col-span-full text-xs font-medium text-danger" x-text="rowMessage(index)"></p>
            </div>
        </template>
    </div>

    <button type="button"
            @click="addRow()"
            class="btn-scale inline-flex items-center gap-2 rounded-xl border border-brand-500/30 bg-brand-500/10 px-4 py-2 text-xs font-semibold text-brand-500 hover:bg-brand-500 hover:text-on-brand transition-colors cursor-pointer">
        <x-icon name="plus" class="size-3.5" />
        <span>Add IMEI row</span>
    </button>
</div>
