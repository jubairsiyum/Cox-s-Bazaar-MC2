@php
    $rowsPerPage = 15;
    $pages = collect($lines ?? [])->chunk($rowsPerPage)->values();
    if ($pages->isEmpty()) {
        $pages = collect([collect()]);
    }
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
    $logoUri = $shop['logo_uri'] ?? ($brand_logos['cmc'] ?? null);
    $waltonLogo = $brand_logos['walton'] ?? null;
    $recipient = $to['name'] ?? 'Destination';
    $recipientAddress = trim(implode(' · ', array_filter([
        $to['address'] ?? null,
        $to['phone'] ?? null,
    ])));
    $shipping = (float) ($totals['shipping'] ?? 0);
@endphp

<style>
@if (! empty($embedded))
@media print {
@page { size: 148mm 210mm; margin: 0; }
@endif
    /* A5 transfer memo matching the latest CMC cash-memo layout. */
    :root { --navy: #1e3a8a; --ink: #111827; --muted: #4b5563; --line: #cbd5e1; }

    .sheet {
        position: relative;
        overflow: hidden;
        width: 148mm; height: 210mm;
        display: flex; flex-direction: column;
        background: #ffffff;
        border: 1.5px solid var(--navy);
        padding: 12px 14px 10px;
        color: var(--ink);
        page-break-after: always;
        break-after: page;
    }
    .sheet:last-child { page-break-after: auto; break-after: auto; }

    .hd {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;
        padding-bottom: 8px; border-bottom: 1.5px solid var(--navy);
    }
    .hd-left { display: flex; align-items: flex-start; gap: 10px; flex: 1; }
    .hd .logo { width: 46px; height: 46px; flex: none; display: flex; align-items: center; justify-content: center; }
    .hd .logo img { width: 100%; height: 100%; object-fit: contain; }
    .hd .title { font: 700 18px/1.1 Georgia, 'Times New Roman', serif; color: var(--navy); }
    .hd .partner { display: flex; align-items: center; gap: 8px; margin-top: 4px; }
    .hd .partner img { height: 18px; width: auto; object-fit: contain; }
    .hd .partner span { font-size: 9.5px; font-weight: 600; color: var(--muted); letter-spacing: .3px; }
    .hd .contact { margin-top: 4px; font-size: 9.5px; color: var(--muted); line-height: 1.35; }
    .hd .cash {
        flex: none; padding: 5px 10px; border: 1.5px solid var(--navy); color: var(--navy);
        font: 700 13px/1.1 'Oswald', Arial, sans-serif; letter-spacing: 1.2px; text-align: center; text-transform: uppercase;
    }

    .meta { padding: 8px 0 6px; font-size: 10.5px; }
    .meta .r1 { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; }
    .meta .sl-no { font-family: 'Courier New', Courier, monospace; font-size: 12.5px; font-weight: 700; color: var(--ink); }
    .meta .dt { display: flex; align-items: center; gap: 5px; font-size: 10px; color: var(--muted); }
    .meta .line-row { display: flex; align-items: baseline; gap: 6px; margin-bottom: 4px; }
    .meta .lbl { width: 54px; flex: none; font-size: 10px; color: var(--muted); }
    .meta .val { flex: 1; border-bottom: 1px solid var(--line); padding: 1px 4px; font-weight: 600; min-height: 17px; }

    .tbl { position: relative; flex: none; margin-top: 4px; }
    .tbl .mark { position: absolute; left: 50%; top: 52%; transform: translate(-50%, -50%); width: 175px; opacity: .07; pointer-events: none; }
    .tbl .mark img { width: 100%; height: auto; }
    .tbl table { position: relative; width: 100%; table-layout: fixed; border-collapse: collapse; border: 1px solid var(--navy); }
    .tbl th {
        background: #f8fafc; color: var(--navy); height: 24px; padding: 0 5px;
        font: 700 9.5px/1 Arial, sans-serif; text-transform: uppercase; letter-spacing: .5px;
        border-bottom: 1.5px solid var(--navy); border-right: 1px solid var(--line); text-align: left;
    }
    .tbl th.r { text-align: right; }
    .tbl th.c { text-align: center; }
    .tbl td {
        height: 27px; padding: 0 5px; font-size: 10px; color: var(--ink);
        border-right: 1px solid var(--line); border-bottom: 1px solid #e5e7eb; vertical-align: middle;
    }
    .tbl td:last-child, .tbl th:last-child { border-right: 0; }
    .tbl td.sl { text-align: center; color: var(--muted); font-size: 9.5px; }
    .tbl td.r { text-align: right; white-space: nowrap; }
    .tbl .d { max-height: 25px; overflow: hidden; line-height: 1.15; }
    .tbl .d small { display: block; font-size: 8px; color: var(--muted); }

    .foot { margin-top: 8px; }
    .foot .tk { display: flex; align-items: center; gap: 8px; }
    .foot .tk .lbl { font-size: 9.5px; color: var(--muted); white-space: nowrap; }
    .foot .tk .words { flex: 1; border-bottom: 1px solid var(--line); font-size: 10px; font-weight: 600; padding-bottom: 2px; min-width: 0; }
    .foot .tk .total-lbl { font-size: 11px; font-weight: 700; color: var(--navy); text-transform: uppercase; }
    .foot .tk .box {
        min-width: 96px; height: 26px; border: 1.5px solid var(--navy);
        display: flex; align-items: center; justify-content: flex-end; padding: 0 7px;
        font-size: 12px; font-weight: 700; color: var(--ink);
    }
    .foot .sr { margin-top: 5px; font-size: 10.5px; color: var(--muted); }
    .foot .sr strong { color: var(--ink); }
    .foot .received-line { margin-top: 5px; font-size: 10px; color: #166534; }
    .foot .received-line strong { color: #14532d; }
    .foot .terms-strip {
        margin-top: 5px; padding-top: 4px; border-top: 1px dashed var(--line);
        font-size: 9.5px; line-height: 1.35; color: #374151;
    }

    .sign {
        margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end;
        padding-top: 10px; font-size: 11px; font-weight: 600; color: #374151;
    }
    .sign span { border-top: 1px solid #9ca3af; padding-top: 4px; min-width: 140px; text-align: center; }
    .cmc-status-seal { position: absolute; right: 24px; bottom: 58px; z-index: 5; }
@if (! empty($embedded))
}
@endif
</style>

@foreach ($pages as $pageIndex => $chunk)
    @php $isLast = $loop->last; @endphp
    <div class="sheet">
        <div class="hd">
            <div class="hd-left">
                @if (! empty($logoUri))
                    <div class="logo"><img src="{{ $logoUri }}" alt="{{ $shop['display_name'] ?? 'Logo' }}"></div>
                @endif
                <div>
                    <div class="title">{{ $shop['display_name'] ?? 'Cox\'s Bazar Mobile Center-2' }}</div>
                    @if (! empty($settings['partner']) || ! empty($settings['tagline']))
                        <div class="partner">
                            @if (! empty($settings['partner']) && ! empty($waltonLogo))
                                <img src="{{ $waltonLogo }}" alt="Walton">
                            @endif
                            @if (! empty($settings['tagline']))
                                <span>{{ $settings['tagline'] }}</span>
                            @endif
                        </div>
                    @endif
                    <div class="contact">
                        {{ $shop['address'] ?? '' }}<br>
                        @if (! empty($shop['phone']))Cell: {{ $shop['phone'] }}@endif
                    </div>
                </div>
            </div>
            <div class="cash">Transfer<br>Memo</div>
        </div>

        <div class="meta">
            <div class="r1">
                <div><span style="color:var(--muted)">Sl. No:</span> <span class="sl-no">{{ $invoice_no }}</span></div>
                <div class="dt">Date:
                    @include('invoices.partials._date-boxes', ['date' => $date, 'style' => '--w:28px;--h:20px;--bg:#fff;--bd:#94a3b8;--bw:1px;--fs:9.5px;--gap:2px'])
                </div>
            </div>
            <div class="line-row"><span class="lbl">Name</span><span class="val bn clip">{{ $recipient }}</span></div>
            <div class="line-row"><span class="lbl">Address</span><span class="val bn clip">{{ $recipientAddress }}</span></div>
        </div>

        <div class="tbl">
            @if (! empty($logoUri))
                <div class="mark"><img src="{{ $logoUri }}" alt=""></div>
            @endif
            <table>
                <colgroup><col style="width:9%"><col style="width:45%"><col style="width:11%"><col style="width:15%"><col style="width:20%"></colgroup>
                <thead><tr><th class="c">Sl</th><th>Description</th><th class="r">{{ ($is_received ?? false) ? 'Received' : 'Qty' }}</th><th class="r">Rate</th><th class="r">Taka</th></tr></thead>
                <tbody>
                @for ($i = 0; $i < $rowsPerPage; $i++)
                    @php $line = $chunk->values()->get($i); @endphp
                    <tr>
                        <td class="sl">{{ str_pad((string) ($pageIndex * $rowsPerPage + $i + 1), 2, '0', STR_PAD_LEFT) }}</td>
                        <td>
                            <div class="d bn">
                                {{ $line['description'] ?? '' }}
                                @if (! empty($line['specs']))
                                    <small>{{ implode(' · ', array_slice($line['specs'], 0, 3)) }}</small>
                                @endif
                                @if (! empty($line['imeis']))
                                    <small>IMEI: {{ implode(', ', $line['imeis']) }}</small>
                                @elseif (! empty($line['imei']))
                                    <small>IMEI: {{ $line['imei'] }}</small>
                                @endif
                            </div>
                        </td>
                        <td class="r">{{ $line ? $line['qty'] : '' }}</td>
                        <td class="r">{{ $line ? $fmt($line['rate']) : '' }}</td>
                        <td class="r">{{ $line ? $fmt($line['amount']) : '' }}</td>
                    </tr>
                @endfor
                </tbody>
            </table>
        </div>

        <div class="foot">
            <div class="tk">
                <span class="lbl">In Words:</span>
                <span class="words clip">{{ $isLast ? $in_words : '' }}</span>
                <span class="total-lbl">Total</span>
                <span class="box">{{ $isLast ? $fmt($totals['total'] ?? 0) : '' }}</span>
            </div>
            @if ($isLast && $shipping > 0)
                <div class="sr"><strong>Shipping:</strong> {{ $fmt($shipping) }}</div>
            @endif
            @if ($isLast && ! empty($note))
                <div class="sr"><strong>Note:</strong> {{ $note }}</div>
            @endif
            @if (! empty($settings['sr_mobiles']))
                <div class="sr"><strong>SR Mobile:</strong> {{ $settings['sr_mobiles'] }}</div>
            @endif
            @if ($isLast && ($is_received ?? false))
                <div class="received-line">
                    Received by <strong>{{ $approved_by ?: $recipient }}</strong>
                    @if (! empty($approved_at))
                        on {{ $approved_at->format('d M Y, h:i A') }}
                    @endif
                </div>
            @endif
            @if ($isLast)
                <div class="terms-strip">
                    <strong>Terms:</strong> This is a stock transfer document, not a tax invoice. Verify quantities and IMEIs on receipt.
                    <span class="bn"> · পণ্য বুঝে নেওয়ার সময় গণনা করে দেখুন।</span>
                </div>
            @endif
        </div>

        @if ($isLast && ($is_received ?? false))
            @include('invoices.partials._paid-seal', [
                'is_paid' => true,
                'text' => 'RECEIVED',
                'sub' => 'VERIFIED'.(! empty($approved_at) ? ' · '.$approved_at->format('d M Y') : ''),
                'ariaLabel' => 'Received',
                'compact' => true,
                'class' => 'cmc-status-seal',
            ])
        @endif

        <div class="sign">
            <span>Dispatched By</span>
            <span>Received By</span>
        </div>
    </div>
@endforeach
