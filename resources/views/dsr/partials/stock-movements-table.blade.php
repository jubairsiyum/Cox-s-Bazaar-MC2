@php $embedded = $embedded ?? false; @endphp
<section class="{{ $embedded ? 'overflow-hidden' : 'overflow-hidden rounded-3xl border border-line bg-surface shadow-card' }}">
    @unless($embedded)
        <div class="flex flex-col gap-2 border-b border-line p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">{{ $title ?? 'Recent stock movements' }}</h2>
                <p class="text-xs text-muted">{{ $subtitle ?? 'Live movement tracking from source to destination across incoming transfers, warehouse issues, field sales, returns, and adjustments.' }}</p>
            </div>
            @if(($movementTimeline ?? collect())->isNotEmpty())
                <span class="inline-flex items-center self-start sm:self-auto rounded-full bg-soft px-3 py-1 text-xs font-semibold text-ink border border-line tabular-nums">
                    {{ $movementTimeline->count() }} {{ Str::plural('entry', $movementTimeline->count()) }}
                </span>
            @endif
        </div>
    @endunless
    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                <tr>
                    <th class="px-5 py-3">Date</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Movement</th>
                    <th class="px-4 py-3">From &rarr; To</th>
                    <th class="px-4 py-3 text-right">Quantity</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Reference / Note</th>
                    <th class="px-5 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse(($movementTimeline ?? collect()) as $row)
                    @php
                        $typeClass = match ($row['movement_tone'] ?? 'neutral') {
                            'brand' => 'bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20',
                            'success' => 'bg-success/10 text-success ring-1 ring-success/20',
                            'info' => 'bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20',
                            'warning' => 'bg-warning/10 text-warning ring-1 ring-warning/25',
                            'danger' => 'bg-danger/10 text-danger ring-1 ring-danger/20',
                            default => 'bg-soft text-ink ring-1 ring-line',
                        };
                    @endphp
                    <tr class="hover:bg-soft/40 transition-colors">
                        <td class="whitespace-nowrap px-5 py-3.5 text-xs text-muted tabular-nums">
                            {{ $row['date']?->format('d/m/Y H:i') ?? '—' }}
                        </td>
                        <td class="px-4 py-3.5 font-medium text-ink">
                            <span>{{ $row['product_name'] }}</span>
                            @if(!empty($row['imeis']))
                                <span class="mt-0.5 block text-[11px] font-normal text-muted tabular-nums">
                                    IMEI: {{ collect($row['imeis'])->map(fn ($imei) => collect([$imei['imei_1'] ?? null, $imei['imei_2'] ?? null])->filter()->implode(' / '))->filter()->implode(', ') }}
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5">
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $typeClass }}">
                                {{ $row['movement_label'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3.5 text-xs">
                            <div class="flex flex-wrap items-center gap-1.5 text-ink">
                                <span class="font-medium text-muted">{{ $row['from_location'] }}</span>
                                <span class="text-brand-500 font-bold" aria-hidden="true">&rarr;</span>
                                <span class="font-semibold text-ink">{{ $row['to_location'] }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3.5 text-right font-bold tabular-nums {{ ($row['quantity'] ?? 0) > 0 ? 'text-success' : 'text-danger' }}">
                            {{ ($row['quantity'] ?? 0) > 0 ? '+' : '' }}{{ $row['quantity'] }}
                        </td>
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            <x-status-badge :status="$row['status_value']" :label="$row['status_label']" />
                        </td>
                        <td class="px-4 py-3.5 text-xs text-muted">
                            @if(!empty($row['reference_url']))
                                <a href="{{ $row['reference_url'] }}" class="font-semibold text-brand-500 hover:underline tabular-nums">
                                    {{ $row['reference'] }}
                                </a>
                            @else
                                <span class="font-medium text-ink tabular-nums">{{ $row['reference'] ?: '—' }}</span>
                            @endif
                            @if(!empty($row['note']) && $row['note'] !== $row['reference'])
                                <span class="mt-0.5 block text-[11px] text-muted">{{ Str::limit($row['note'], 60) }}</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                            @if(!empty($row['print_url']))
                                <a href="{{ $row['print_url'] }}" target="_blank"
                                   class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors"
                                   title="Print product slip for {{ $row['product_name'] }}">
                                    <svg class="size-3.5 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                    </svg>
                                    <span>Print</span>
                                </a>
                            @else
                                <span class="text-xs text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-5 py-10 text-center">
                            <x-empty-state message="No stock movements recorded." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
