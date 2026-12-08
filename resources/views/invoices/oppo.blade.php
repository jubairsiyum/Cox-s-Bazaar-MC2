@extends('invoices._base')

@php
    $rowsPerPage = 12;
    $pages = collect($lines)->chunk($rowsPerPage)->values();
    if ($pages->isEmpty()) {
        $pages = collect([collect()]);
    }
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
    $wordmark = trim((string) ($settings['wordmark'] ?? ''));
    $primaryImei = collect($lines)->pluck('imei')->filter()->first();
    $stubDescription = collect($lines)->pluck('description')->implode(', ');
@endphp

@section('title', 'Cash Memo '.$invoice_no)
@section('page', '200mm 222mm')

@push('styles')
<style>
    /* Design: green OPPO Brandshop memo with tear-off stub, ~200 x 222 mm. */
    :root { --g: #0b8a47; --gd: #0b6e3a; --gl: #e4efe8; --gi: #dcebe1; --serif: 'Times New Roman', Times, 'Liberation Serif', serif; }

    .sheet { width: 200mm; height: 222mm; background: radial-gradient(ellipse at 20% 40%, #f3f9f5, #ffffff 70%); }

    .lab { position: absolute; background: var(--gd); color: #fff; font: 700 13px/1 var(--serif); letter-spacing: .3px; display: flex; align-items: center; padding-left: 8px; height: 22px; }
    .inp { position: absolute; background: var(--gi); border: 1px solid #8fb09b; height: 22px; padding: 0 8px; display: flex; align-items: center; font-size: 12px; font-weight: 700; color: #111; }

    /* Stub */
    .stub .lab { left: 62px; width: 84px; }
    .stub .inp { left: 148px; right: 52px; }
    .stub .desc { position: absolute; left: 62px; right: 52px; top: 62px; height: 68px; border: 1px solid #333; background: #fff; padding: 4px 8px; font-size: 11.5px; }
    .stub .desc b { font: 700 13px/1 var(--serif); }
    .stub .imei { position: absolute; right: 56px; top: 104px; display: flex; align-items: center; gap: 4px; font: 700 11px/1 Arial, sans-serif; }
    .perf { position: absolute; left: 0; right: 0; top: 146px; border-top: 2px dotted #b9b9b9; }

    /* Memo header */
    .brand { position: absolute; left: 82px; top: 150px; display: flex; align-items: baseline; gap: 10px; white-space: nowrap; }
    .brand .wm { font: 700 54px/1 Arial, Helvetica, sans-serif; letter-spacing: -2.5px; color: var(--g); -webkit-text-stroke: 1.6px var(--g); }
    .brand .bs { font: 700 31px/1 var(--serif); letter-spacing: 2.6px; color: #17382a; }
    .contact { position: absolute; left: 290px; top: 205px; font: 13px/1.1 Arial, sans-serif; display: flex; align-items: center; gap: 6px; }
    .contact.tel { top: 224px; font: 700 18px/1 Arial, sans-serif; left: 290px; letter-spacing: .3px; }
    .contact svg { width: 16px; height: 16px; flex: none; }
    .cm { position: absolute; right: 52px; top: 172px; width: 156px; height: 28px; background: var(--gd); color: #fff; text-align: center; font: italic 700 20px/28px Georgia, 'Times New Roman', serif; }
    .no { position: absolute; left: 62px; top: 224px; font: 11px/1 Arial, sans-serif; }
    .no-v { position: absolute; left: 90px; top: 218px; max-width: 190px; white-space: nowrap; font: 700 18px/1 Georgia, 'Times New Roman', serif; letter-spacing: .5px; }
    .dt { position: absolute; right: 52px; top: 208px; display: flex; align-items: center; gap: 6px; font: 700 14px/1 var(--serif); }

    .m .lab { left: 62px; width: 100px; height: 24px; font-size: 14px; }
    .m .inp { left: 164px; right: 52px; height: 24px; }

    /* Table */
    .grid { position: absolute; left: 0; right: 0; top: 314px; width: 100%; table-layout: fixed; border-collapse: collapse; }
    .grid th { background: var(--g); color: #fff; height: 25px; font: 700 13.5px/1 var(--serif); letter-spacing: .6px; }
    .grid td { height: 26px; padding: 0 8px; font-size: 11.5px; border: 0; vertical-align: middle; }
    .grid td.t { background: var(--gl); border-left: 1px solid #7da790; border-right: 1px solid #7da790; }
    .grid td.d { background: #fff; border-left: 1px solid #7da790; padding-left: 12px; }
    .grid td.r { text-align: right; }
    .grid .dd { max-height: 24px; overflow: hidden; line-height: 1.12; }
    .grid .dd small { display: block; font-size: 8.5px; color: #333; }
    .grid tr.imei td { height: 68px; }
    .grid tr.imei td.d { vertical-align: bottom; padding-bottom: 6px; border-bottom: 1px solid #7da790; }
    .grid tr.imei td.t { border-bottom: 1px solid #7da790; }
    .grid .iml { font: 700 12px/1 Arial, sans-serif; display: block; margin-bottom: 5px; }

    /* Footer bar */
    .fbar { position: absolute; left: 0; right: 0; top: 726px; height: 26px; background: var(--g); display: flex; align-items: stretch; padding: 0 0 0 8px; }
    .fbar .l { display: flex; align-items: center; padding: 0 8px; color: #fff; font: 700 12px/1 var(--serif); letter-spacing: .8px; }
    .fbar .box { background: #fff; border: 1px solid var(--gd); margin: 1px 0; display: flex; align-items: center; padding: 0 8px; font-size: 11px; font-weight: 700; color: #111; min-width: 0; }
    .fbar .box.w { flex: 1; }
    .fbar .box.v { width: 124px; justify-content: flex-end; margin-right: 52px; font-size: 13px; }

    .sig { position: absolute; left: 16px; top: 782px; font: 10px/1 Arial, sans-serif; }
    .for { position: absolute; right: 60px; top: 776px; display: flex; align-items: baseline; gap: 4px; font: 700 11px/1 var(--serif); color: var(--gd); }
    .for .wm { font: 700 22px/1 Arial, sans-serif; letter-spacing: -1px; -webkit-text-stroke: .7px var(--gd); }
    .for .bs { font: 700 12px/1 var(--serif); letter-spacing: .8px; color: #17382a; }
</style>
@endpush

@section('body')
@foreach ($pages as $pageIndex => $chunk)
    @php $isLast = $loop->last; @endphp
    <div class="sheet">
        {{-- Tear-off stub --}}
        <div class="stub">
            <div class="lab" style="top:8px">Name:</div>
            <div class="inp bn clip" style="top:8px">{{ $customer['name'] }}</div>
            <div class="lab" style="top:34px">Address:</div>
            <div class="inp bn clip" style="top:34px">{{ $customer['address'] }}</div>
            <div class="desc bn"><b>Description:</b> {{ $stubDescription }}</div>
            <div class="imei">IMEI No. @include('invoices.partials._cells', ['value' => $primaryImei, 'count' => 15, 'style' => '--w:21px;--h:22px;--bd:#555;--bw:1px;--fs:10px;--bg:#fff'])</div>
        </div>
        <div class="perf"></div>

        {{-- Memo header --}}
        <div class="brand">@if ($wordmark !== '')<span class="wm">{{ $wordmark }}</span>@endif<span class="bs">{{ strtoupper($shop['display_name']) }}</span></div>
        <div class="contact">
            <svg viewBox="0 0 16 16"><circle cx="8" cy="8" r="8" fill="#0b6e3a"/><path d="M8 3.2a3.2 3.2 0 0 0-3.2 3.2c0 2.4 3.2 6.2 3.2 6.2s3.2-3.8 3.2-6.2A3.2 3.2 0 0 0 8 3.2z" fill="#fff"/><circle cx="8" cy="6.4" r="1.2" fill="#0b6e3a"/></svg>
            {{ $shop['address'] }}
        </div>
        <div class="contact tel">
            <svg viewBox="0 0 16 16"><path d="M8 .8l6.2 3.6v7.2L8 15.2 1.8 11.6V4.4z" fill="none" stroke="#0b6e3a" stroke-width="1.6"/><rect x="5.4" y="4.4" width="5.2" height="7.2" rx="1" fill="none" stroke="#0b6e3a" stroke-width="1.2"/></svg>
            {{ $shop['phone'] }}
        </div>
        <div class="cm">Cash Memo</div>
        <div class="no">No.</div><div class="no-v">{{ $invoice_no }}</div>
        <div class="dt">Date:
            @include('invoices.partials._date-boxes', ['date' => $date, 'style' => '--w:38px;--h:30px;--bg:#dcebe1;--bd:#0b6e3a;--bw:1px;--fs:12px;--gap:5px'])
        </div>

        <div class="m">
            <div class="lab" style="top:262px">Name:</div>
            <div class="inp bn clip" style="top:262px">{{ $customer['name'] }}</div>
            <div class="lab" style="top:289px">Address:</div>
            <div class="inp bn clip" style="top:289px">{{ $customer['address'] }}</div>
        </div>

        <table class="grid">
            <colgroup><col style="width:7.6%"><col style="width:46.4%"><col style="width:11.1%"><col style="width:12%"><col style="width:16.4%"><col style="width:6.5%"></colgroup>
            <thead><tr><th></th><th>Description</th><th>Qty.</th><th>Rate</th><th>Amount</th><th></th></tr></thead>
            <tbody>
            @for ($i = 0; $i < $rowsPerPage; $i++)
                @php
                    $line = $chunk->values()->get($i);
                    $showLineImei = $line && ! empty($line['imei']) && $line['imei'] !== $primaryImei;
                @endphp
                <tr>
                    <td></td>
                    <td class="d"><div class="dd bn">{{ $line['description'] ?? '' }}@if ($showLineImei)<small>IMEI: {{ $line['imei'] }}</small>@endif</div></td>
                    <td class="t r">{{ $line ? $line['qty'] : '' }}</td>
                    <td class="t r">{{ $line ? $fmt($line['rate']) : '' }}</td>
                    <td class="t r">{{ $line ? $fmt($line['amount']) : '' }}</td>
                    <td></td>
                </tr>
            @endfor
                <tr class="imei">
                    <td></td>
                    <td class="d"><span class="iml">IMEI No.</span>@include('invoices.partials._cells', ['value' => $primaryImei, 'count' => 15, 'style' => '--w:21px;--h:24px;--bd:#555;--bw:1px;--fs:11px;--bg:#fff'])</td>
                    <td class="t"></td><td class="t"></td><td class="t"></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="fbar">
            <span class="l">In Words:</span>
            <span class="box w bn clip">{{ $isLast ? $in_words : '' }}</span>
            <span class="l" style="margin-left:6px;font-size:13px">Total:</span>
            <span class="box v">{{ $isLast ? $fmt($totals['total']) : '' }}</span>
        </div>

        <div class="sig">Customer Signature</div>
        <div class="for">For- @if ($wordmark !== '')<span class="wm">{{ $wordmark }}</span>@endif<span class="bs">{{ strtoupper($shop['display_name']) }}</span></div>
    </div>
@endforeach
@endsection
