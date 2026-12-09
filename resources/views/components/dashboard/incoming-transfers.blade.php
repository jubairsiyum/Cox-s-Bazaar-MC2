{{--
  Incoming Stock Transfers Section (Branch Manager Dashboard)
  Usage: <x-dashboard.incoming-transfers :transfers="$incomingStockTransfers" ... />
--}}
@props([
  'title' => 'Incoming Stock Transfers',
  'branchName' => null,
  'transfers' => [],
  'totalCount' => 0,
  'totalUnits' => 0,
  'canApprove' => false,
])

@php
  $hasIncoming = $totalCount > 0 && count($transfers) > 0;
@endphp

@if ($hasIncoming)
  <section {{ $attributes->merge(['class' => 'overflow-hidden rounded-3xl bg-surface p-6 shadow-card ring-1 ring-warning/30']) }}>
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3 pb-5 border-b border-line">
      <div class="flex items-center gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-warning/15 text-warning ring-1 ring-warning/25">
          <x-icon name="truck" class="size-5" />
        </span>
        <div>
          <div class="flex items-center gap-2.5 flex-wrap">
            <h3 class="text-base sm:text-lg font-semibold text-ink">{{ $title }}</h3>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-warning/15 px-2.5 py-0.5 text-xs font-bold text-warning tabular-nums">
              <span class="relative flex size-2">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-warning opacity-75"></span>
                <span class="relative inline-flex size-2 rounded-full bg-warning"></span>
              </span>
              {{ number_format($totalCount) }} Incoming
              @if ($totalUnits > 0)
                · {{ number_format($totalUnits) }} pcs
              @endif
            </span>
          </div>
          <p class="text-xs text-muted mt-0.5">
            Shipments heading to <strong class="text-ink">{{ $branchName ?? 'your branch' }}</strong> awaiting receipt verification
          </p>
        </div>
      </div>

      <div class="flex items-center gap-2.5 shrink-0">
        <a href="{{ route('stock-transfers.index') }}"
           class="btn-scale inline-flex items-center gap-1.5 rounded-full border border-line bg-surface px-3.5 py-1.5 text-xs font-semibold text-ink transition-colors hover:bg-soft hover:text-brand-500 shadow-2xs">
          <span>All Transfers</span>
          <x-icon name="arrow-up-right" class="size-3.5" />
        </a>
      </div>
    </div>

    {{-- Responsive Table --}}
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead>
          <tr class="border-b border-line text-xs font-semibold uppercase tracking-wider text-muted">
            <th class="py-3.5 pr-4">Transfer #</th>
            <th class="py-3.5 px-4">From Location</th>
            <th class="py-3.5 px-4 hidden md:table-cell">Items</th>
            <th class="py-3.5 px-4 text-center">Qty</th>
            <th class="py-3.5 px-4 text-right hidden sm:table-cell">Value (৳)</th>
            <th class="py-3.5 px-4 text-center">Status</th>
            <th class="py-3.5 pl-4 text-right">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          @foreach ($transfers as $transfer)
            <tr style="--row-i: {{ $loop->index }}" class="transition-colors hover:bg-soft/25">
              {{-- Reference & Date --}}
              <td class="py-3.5 pr-4 whitespace-nowrap">
                <a href="{{ $transfer['url'] }}" class="font-bold text-ink hover:text-brand-500 transition-colors">
                  {{ $transfer['reference_no'] }}
                </a>
                <span class="block text-[11px] text-muted">
                  {{ $transfer['date'] }}
                  @if (!empty($transfer['date_iso']))
                    <span class="text-brand-500 font-medium"> · {{ \Illuminate\Support\Carbon::parse($transfer['date_iso'])->diffForHumans() }}</span>
                  @endif
                </span>
              </td>

              {{-- Source Location --}}
              <td class="py-3.5 px-4">
                <div class="font-semibold text-ink">{{ $transfer['from_location'] }}</div>
                <div class="text-xs text-muted">Sent by {{ $transfer['sent_by'] }}</div>
              </td>

              {{-- Items Summary --}}
              <td class="py-3.5 px-4 hidden md:table-cell max-w-xs truncate text-xs text-ink/80" title="{{ $transfer['items_summary'] }}">
                {{ $transfer['items_summary'] }}
              </td>

              {{-- Units --}}
              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <span class="inline-flex items-center rounded-lg bg-soft px-2.5 py-1 text-xs font-bold text-ink tabular-nums">
                  {{ number_format($transfer['total_units']) }} pcs
                </span>
              </td>

              {{-- Value --}}
              <td class="py-3.5 px-4 text-right whitespace-nowrap hidden sm:table-cell">
                <span class="font-bold text-ink tabular-nums">৳ {{ number_format($transfer['total_amount']) }}</span>
              </td>

              {{-- Status Badge --}}
              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-warning/15 px-2.5 py-0.5 text-xs font-semibold text-warning">
                  <span class="size-1.5 rounded-full bg-warning"></span>
                  {{ $transfer['status_label'] }}
                </span>
              </td>

              {{-- Action --}}
              <td class="py-3.5 pl-4 text-right whitespace-nowrap">
                <a href="{{ $transfer['url'] }}"
                   class="btn-scale inline-flex items-center gap-1.5 rounded-xl {{ $canApprove ? 'bg-brand-500 text-on-brand hover:bg-brand-600' : 'border border-line bg-surface text-ink hover:bg-soft hover:text-brand-500' }} px-3 py-1.5 text-xs font-semibold shadow-2xs transition-colors">
                  <span>{{ $canApprove ? 'Review & Receive' : 'View Transfer' }}</span>
                  <x-icon name="arrow-up-right" class="size-3.5" />
                </a>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    @if ($totalCount > count($transfers))
      <div class="mt-4 flex items-center justify-between border-t border-line pt-3.5 text-xs">
        <span class="text-muted">
          Showing latest {{ count($transfers) }} of {{ number_format($totalCount) }} incoming transfers
        </span>
        <a href="{{ route('stock-transfers.index') }}" class="font-semibold text-brand-500 hover:underline">
          View All Incoming Transfers &rarr;
        </a>
      </div>
    @endif
  </section>
@else
  <section {{ $attributes->merge(['class' => 'rounded-3xl bg-surface px-6 py-4 shadow-card flex flex-wrap items-center justify-between gap-3']) }}>
    <div class="flex items-center gap-3">
      <span class="grid size-9 shrink-0 place-items-center rounded-2xl bg-success/10 text-success">
        <x-icon name="truck" class="size-4.5" />
      </span>
      <div>
        <h3 class="text-sm sm:text-base font-semibold text-ink">{{ $title }}</h3>
        <p class="text-xs text-muted">No incoming stock transfers awaiting receipt at {{ $branchName ?? 'your branch' }}.</p>
      </div>
    </div>
    <a href="{{ route('stock-transfers.index') }}"
       class="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface px-3.5 py-1.5 text-xs font-semibold text-ink transition-colors hover:bg-soft hover:text-brand-500 shadow-2xs">
      <span>View Transfers</span>
      <x-icon name="arrow-up-right" class="size-3.5" />
    </a>
  </section>
@endif
