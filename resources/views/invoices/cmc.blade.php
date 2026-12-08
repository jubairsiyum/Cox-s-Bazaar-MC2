@extends('invoices._base')

@php
    $rowsPerPage = 15;
    $pages = collect($lines)->chunk($rowsPerPage)->values();
    if ($pages->isEmpty()) {
        $pages = collect([collect()]);
    }
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
@endphp

@section('title', 'Cash Memo '.$invoice_no)
@section('page', '148mm 210mm')

@push('styles')
<style>
    /* Design: blue/white cash-memo book, A5 portrait. */
    :root { --navy: #2b3a93; --ink: #1b2663; --dash: #4a5aa8; }

    .sheet {
        width: 148mm; height: 210mm; overflow: visible;
        display: flex; flex-direction: column;
        background: linear-gradient(#dfe4f5, #f1f3fb 24%, #fafbfe);
        border: solid var(--navy); border-width: 0 12px 12px 12px;
        padding: 0 6px 6px;
        color: var(--ink);
    }
    /* ASSUMPTION: edge hatching of the printed frame is approximated with two stripe bands. */
    .stripe { position: absolute; width: 12px; background: repeating-linear-gradient(135deg, var(--navy) 0 2px, transparent 2px 5px); }
    .stripe.l { left: -12px; top: 230px; height: 150px; }
    .stripe.r { right: -12px; top: 395px; height: 80px; }

    .hd { position: relative; height: 122px; flex: none; }
    .hd .logo { position: absolute; left: 6px; top: 4px; width: 66px; height: 64px; display: flex; align-items: center; justify-content: center; }
    .hd .logo img, .hd .logo svg { width: 100%; height: 100%; object-fit: contain; mix-blend-mode: multiply; }
    /* ASSUMPTION: calligraphic title approximated with Georgia bold italic. */
    .hd .title {
        position: absolute; left: 78px; top: 6px; white-space: nowrap;
        font: italic 700 25px/1 Georgia, 'Times New Roman', serif; color: var(--ink);
        text-shadow: 1px 1px 0 rgba(255,255,255,.7);
    }
    .hd .cash {
        position: absolute; right: -6px; top: 0; width: 76px; height: 82px; padding-top: 4px;
        background: var(--navy); color: #fff; text-align: center;
        font: 700 25px/0.98 'Oswald', 'Arial Narrow', sans-serif; letter-spacing: 1px;
        border-left: 2px solid var(--ink); border-bottom: 2px solid var(--ink);
        -webkit-text-stroke: .6px #0e1648;
    }
    .hd .partner { position: absolute; left: 140px; top: 46px; display: flex; align-items: center; gap: 8px; }
    .hd .partner .mark { font: 800 12px/1 Arial, sans-serif; color: var(--navy); letter-spacing: .5px; text-align: center; }
    .hd .partner .mark b { display: block; font: italic 900 17px/0.8 Arial, sans-serif; }
    .hd .pill {
        background: #fff; border-radius: 12px; padding: 3px 12px;
        font: italic 700 12.5px/1.2 Arial, sans-serif; color: var(--ink);
    }
    .hd .addr { position: absolute; left: 0; right: 0; top: 72px; text-align: center; font-size: 12.5px; color: var(--ink); }
    .hd .cell { position: absolute; left: 0; right: 0; top: 92px; text-align: center; font: italic 14px/1.2 Arial, sans-serif; color: var(--ink); }

    .meta { flex: none; padding: 0 2px; }
    .meta .row { display: flex; align-items: center; height: 32px; }
    .meta .lbl { font: italic 13.5px/1 Arial, sans-serif; width: 62px; }
    .meta .sl { flex: 1; display: flex; align-items: center; gap: 6px; }
    .meta .sl .num { font-size: 16px; color: #111; letter-spacing: 1px; }
    .meta .dt { display: flex; align-items: center; gap: 4px; font: italic 13.5px/1 Arial, sans-serif; }
    .field {
        flex: 1; height: 28px; background: #fff; border: 1.5px solid var(--ink); border-radius: 3px;
        padding: 0 8px; display: flex; align-items: center; font-size: 13px; color: #111; font-weight: 700;
    }

    .tbl { position: relative; flex: none; margin-top: 4px; }
    .tbl .mark { position: absolute; left: 26%; top: 160px; width: 220px; opacity: .18; pointer-events: none; }
    .tbl .mark img, .tbl .mark svg { width: 100%; height: auto; mix-blend-mode: multiply; }
    .tbl table { position: relative; width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 4px 0; }
    .tbl th {
        background: var(--navy); color: #fff; height: 24px; padding: 0 4px;
        font: 700 12px/1 Arial, sans-serif; text-align: center; border-radius: 2px 2px 0 0;
    }
    .tbl td {
        height: 28px; padding: 0 5px; background: transparent;
        border-left: 1.5px solid var(--ink); border-right: 1.5px solid var(--ink);
        border-bottom: 1px dashed var(--dash); font-size: 11px; color: #111; vertical-align: middle;
    }
    .tbl tr.first td { border-top: 1.5px solid var(--ink); }
    .tbl tr.last td { border-bottom: 1.5px solid var(--ink); }
    .tbl td.sl { font-size: 13.5px; font-weight: 500; padding-left: 8px; color: var(--ink); }
    .tbl td.r { text-align: right; }
    .tbl .d { max-height: 26px; overflow: hidden; line-height: 1.15; }
    .tbl .d small { display: block; font-size: 8.5px; color: #333; }

    .foot { flex: none; padding: 0 4px; }
    .foot .tk { display: flex; align-items: flex-end; gap: 4px; height: 32px; margin-top: 4px; }
    .foot .tk .lbl { font: 13.5px/1 Arial, sans-serif; white-space: nowrap; padding-bottom: 3px; }
    .foot .tk .words { flex: 1; border-bottom: 1.5px dotted #111; font-size: 10.5px; padding: 0 2px 2px; min-width: 0; }
    .foot .tk .total { font: italic 900 17px/1 Arial, sans-serif; padding-bottom: 5px; }
    .foot .tk .box {
        width: 112px; height: 28px; background: #fff; border: 1.5px solid var(--ink);
        display: flex; align-items: center; justify-content: flex-end; padding: 0 8px; font-size: 13px; font-weight: 700; color: #111;
    }
    .foot .sr { margin-top: 6px; font: italic 700 13px/1.2 Arial, sans-serif; }
    .sign { flex: none; margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end; padding: 0 6px 4px; font: italic 13px/1.2 Arial, sans-serif; }
    .sign .for { font-size: 12px; }
</style>
@endpush

@section('body')
@foreach ($pages as $pageIndex => $chunk)
    @php $isLast = $loop->last; @endphp
    <div class="sheet">
        <div class="stripe l"></div>
        <div class="stripe r"></div>

        <div class="hd">
            <div class="logo">
                @if (! empty($shop['logo_uri']))
                    <img src="{{ $shop['logo_uri'] }}" alt="{{ $shop['display_name'] }}">
                @else
                    @include('invoices.partials._cmc-mark', ['fill' => '#2b3a93'])
                @endif
            </div>
            <div class="title">{{ $shop['display_name'] }}</div>
            <div class="cash">CASH<br>MEMO</div>
            @if (! empty($settings['partner']) || ! empty($settings['tagline']))
                <div class="partner">
                    @if (! empty($settings['partner']))
                        <div class="mark"><b>W</b>{{ $settings['partner'] }}</div>
                    @endif
                    @if (! empty($settings['tagline']))
                        <div class="pill">{{ $settings['tagline'] }}</div>
                    @endif
                </div>
            @endif
            <div class="addr">{{ $shop['address'] }}</div>
            <div class="cell">Cell: {{ $shop['phone'] }}</div>
        </div>

        <div class="meta">
            <div class="row">
                <div class="sl"><span class="lbl" style="width:auto">Sl.No. :</span><span class="num">{{ $invoice_no }}</span></div>
                <div class="dt">Date:
                    @include('invoices.partials._date-boxes', ['date' => $date, 'style' => '--w:36px;--h:26px;--bg:#d3d9ef;--bd:#2b3a93;--bw:1.5px;--fs:11px;--gap:3px'])
                </div>
            </div>
            <div class="row"><span class="lbl">Name</span><div class="field bn clip">{{ $customer['name'] }}</div></div>
            <div class="row"><span class="lbl">Address :</span><div class="field bn clip">{{ $customer['address'] }}</div></div>
        </div>

        <div class="tbl">
            <div class="mark">
                @if (! empty($shop['logo_uri']))
                    <img src="{{ $shop['logo_uri'] }}" alt="">
                @else
                    @include('invoices.partials._cmc-mark', ['fill' => '#1c2f6e'])
                @endif
            </div>
            <table>
                <colgroup><col style="width:9%"><col style="width:43%"><col style="width:12%"><col style="width:14%"><col style="width:22%"></colgroup>
                <thead><tr><th>Sl No:</th><th>Description</th><th>Qnty</th><th>Rate</th><th>Taka</th></tr></thead>
                <tbody>
                @for ($i = 0; $i < $rowsPerPage; $i++)
                    @php $line = $chunk->values()->get($i); @endphp
                    <tr class="{{ $i === 0 ? 'first' : '' }} {{ $i === $rowsPerPage - 1 ? 'last' : '' }}">
                        <td class="sl">{{ str_pad((string) ($pageIndex * $rowsPerPage + $i + 1), 2, '0', STR_PAD_LEFT) }}</td>
                        <td><div class="d bn">{{ $line['description'] ?? '' }}@if (! empty($line['imei']))<small>IMEI: {{ $line['imei'] }}</small>@endif</div></td>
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
                <span class="lbl">Tk. Inword:</span>
                <span class="words">{{ $isLast ? $in_words : '' }}</span>
                <span class="total">Total</span>
                <span class="box">{{ $isLast ? $fmt($totals['total']) : '' }}</span>
            </div>
            @if (! empty($settings['sr_mobiles']))
                <div class="sr">SR Mobile: {{ $settings['sr_mobiles'] }}</div>
            @endif
        </div>

        <div class="sign">
            <span>Customer Signature</span>
            <span class="for">For {{ $shop['display_name'] }}</span>
        </div>
    </div>
@endforeach
@endsection
