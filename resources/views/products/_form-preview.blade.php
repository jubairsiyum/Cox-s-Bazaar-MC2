            {{-- Live Product View Card --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                            <x-icon name="box" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-base font-bold text-ink">Product View</h2>
                            <p class="text-xs text-muted mt-0.5 tabular-nums" x-text="units.length + (units.length === 1 ? ' unit' : ' units')">0 units</p>
                        </div>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                          :class="details.status === 'active' ? 'bg-success/10 text-success ring-1 ring-success/20' : 'bg-danger/10 text-danger ring-1 ring-danger/20'">
                        <span class="size-1.5 rounded-full" :class="details.status === 'active' ? 'bg-success' : 'bg-danger'"></span>
                        <span x-text="statusLabel">Active</span>
                    </span>
                </div>

                <div class="p-6 space-y-5">
                    <div>
                        <p class="text-sm font-bold text-ink leading-snug" x-text="displayName()"></p>
                        <p class="text-[11px] text-muted mt-0.5" x-text="details.model.trim() ? 'Model: ' + details.model.trim() : 'PRD code auto-assigned on save'"></p>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5 rounded-2xl border border-line bg-canvas/40 p-4">
                        <div>
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Buying</span>
                            <span class="block text-base font-extrabold text-ink tabular-nums mt-0.5" x-text="formatMoney(details.purchasePrice)">৳0.00</span>
                        </div>
                        <div class="text-right">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Selling</span>
                            <span class="block text-base font-extrabold text-ink tabular-nums mt-0.5" x-text="formatMoney(details.salePrice)">৳0.00</span>
                        </div>
                    </div>

                    <div class="space-y-2.5">
                        <span class="block text-[11px] font-semibold uppercase tracking-wider text-muted">Units being added</span>

                        <ul class="space-y-2">
                            <template x-for="unit in units" :key="unit.key">
                                <li class="flex items-start gap-3 rounded-xl border border-line bg-canvas/40 px-3.5 py-2.5">
                                    <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full"
                                          :class="unit.issue ? 'bg-danger/10 text-danger' : 'bg-success/10 text-success'">
                                        <x-svg.check x-show="!unit.issue" class="size-3" />
                                        <x-icon x-show="unit.issue" name="alert-triangle" class="size-3" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-xs font-semibold text-ink truncate" x-text="unit.label"></p>
                                        <p class="mt-0.5 font-mono text-[11px] text-muted break-all">
                                            <span>IMEI 1: </span><span x-text="unit.imei_1 || '—'"></span>
                                        </p>
                                        <p class="font-mono text-[11px] text-muted break-all">
                                            <span>IMEI 2: </span><span x-text="unit.imei_2 || '—'"></span>
                                        </p>
                                        <p x-show="unit.issue" x-cloak x-text="unit.issue" class="mt-1 text-[11px] font-medium text-danger"></p>
                                    </div>
                                    <button type="button"
                                            @click="removeVariant(unit.index)"
                                            class="btn-scale -mt-0.5 -mr-1 inline-flex size-7 shrink-0 items-center justify-center rounded-lg text-danger hover:bg-danger/10 transition-colors cursor-pointer"
                                            title="Delete variant"
                                            aria-label="Delete variant">
                                        <x-svg.trash-bin class="size-3.5" />
                                    </button>
                                </li>
                            </template>
                        </ul>

                        <div x-show="units.length === 0" x-cloak class="rounded-2xl border border-dashed border-line px-4 py-8 text-center text-xs text-muted">
                            Start adding variants on the left.
                        </div>
                    </div>
                </div>

                <div class="border-t border-line px-6 py-4 bg-canvas/30">
                    <p class="text-sm text-muted">
                        Total stock: <span class="font-bold text-brand-500 tabular-nums" x-text="okCount + (okCount === 1 ? ' unit' : ' units')">0 units</span>
                    </p>
                </div>
            </div>
