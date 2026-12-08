{{--
    Shared cash-memo sheet for the "Tecno Store" and "Realme Store" books (same grid, different brand colours/header).
    Vars: $theme (see realme.blade.php / tecno.blade.php) + the standard invoice view data.
--}}
@php
    $rowsPerPage = 18;
    $pages = collect($lines)->chunk($rowsPerPage)->values();
    if ($pages->isEmpty()) {
        $pages = collect([collect()]);
    }
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
    $cssVars = collect($theme['vars'])->map(fn ($v, $k) => "--{$k}:{$v}")->implode(';');
@endphp

@foreach ($pages as $pageIndex => $chunk)
    @php $isLast = $loop->last; @endphp
    <div class="sheet" style="{{ $cssVars }}">
        <div class="art"></div>
        <div class="corner"></div>

        <div class="bis">Bismillahir Rahmanir Rahim</div>

        <div class="band">
            <div class="logo">
                @if ($theme['brand'] === 'tecno')
                    <b>TECNO</b><i>Mobile</i>
                @else
                    <b>realme</b><i>{{ $settings['slogan'] ?? 'Make it real' }}</i>
                @endif
            </div>
            <div class="ttl">
                <span class="display">{{ $shop['display_name'] }}</span>
                @if (! empty($settings['tagline']))<em>{{ $settings['tagline'] }}</em>@endif
            </div>
            <div class="blk"><span class="display">CASH<br>MEMO</span></div>
        </div>

        <div class="addr">
            <div class="a">{{ $shop['address'] }} Cell: {{ $shop['phone'] }}</div>
            <div class="m">
                <span class="l">Customer<br>Mobile No:</span>
                @include('invoices.partials._cells', ['value' => $customer['mobile'] ?? '', 'count' => 11, 'style' => '--w:15px;--h:21px;--bd:#1b2a6b;--bw:1.2px;--fs:10px;--bg:#fff'])
            </div>
        </div>

        <div class="mid">
            <div class="r1">
                <span class="no">No.</span><span class="num">{{ $invoice_no }}</span>
                <span class="dt">Date:
                    @include('invoices.partials._date-boxes', ['date' => $date, 'style' => '--w:30px;--h:28px;--bg:var(--field);--bd:var(--fieldbd);--bw:1px;--fs:10.5px;--gap:3px'])
                </span>
            </div>
            <div class="r2"><span class="l">Name:</span><div class="field bn clip">{{ $customer['name'] }}</div></div>
            <div class="r3"><span class="l">Address:</span><div class="field bn clip" style="max-width: {{ $theme['addr_width'] }}">{{ $customer['address'] }}</div></div>
        </div>

        <table class="grid">
            <colgroup><col style="width:9.5%"><col style="width:46.5%"><col style="width:13%"><col style="width:9.5%"><col style="width:21.5%"></colgroup>
            <thead><tr><th>Sl.No.</th><th>Description</th><th>Rate</th><th>Qty.</th><th>Amount</th></tr></thead>
            <tbody>
            @for ($i = 0; $i < $rowsPerPage; $i++)
                @php $line = $chunk->values()->get($i); @endphp
                <tr>
                    <td class="sl">{{ str_pad((string) ($pageIndex * $rowsPerPage + $i + 1), 2, '0', STR_PAD_LEFT) }}.</td>
                    <td><div class="d bn">{{ $line['description'] ?? '' }}@if (! empty($line['imei']))<small>IMEI: {{ $line['imei'] }}</small>@endif</div></td>
                    <td class="r">{{ $line ? $fmt($line['rate']) : '' }}</td>
                    <td class="r q">{{ $line ? $line['qty'] : '' }}</td>
                    <td class="r">{{ $line ? $fmt($line['amount']) : '' }}</td>
                </tr>
            @endfor
                <tr class="tot">
                    <td class="nb"></td><td class="nb"></td><td class="nb"></td>
                    <td class="taka display">TAKA</td>
                    <td class="r totv">{{ $isLast ? $fmt($totals['total']) : '' }}</td>
                </tr>
            </tbody>
        </table>

        <div class="tk"><span class="l">Taka in Word:</span><div class="field clip">{{ $isLast ? $in_words : '' }}</div></div>

        <div class="sign">
            <span>Customer Sign</span>
            <span>For, {{ $shop['display_name'] }}</span>
        </div>
    </div>
@endforeach

@push('styles')
<style>
    .sheet {
        width: 148mm; height: 210mm; overflow: hidden; position: relative;
        background: var(--bg);
        color: #111;
    }
    /* ASSUMPTION: the printed swoosh artwork is approximated with layered gradients and clipped shapes. */
    .art { position: absolute; inset: 0; background: var(--art); }
    .corner { position: absolute; right: 0; bottom: 0; width: 120px; height: 62px; background: var(--corner); clip-path: polygon(100% 0, 100% 100%, 0 100%); }

    .bis { position: absolute; top: 1px; left: 0; right: 0; text-align: center; font: italic 700 8.5px/1 Arial, sans-serif; color: #1a2250; }
    .band { position: absolute; left: 2px; right: 2px; top: 10px; height: 54px; background: var(--band); display: flex; align-items: center; }
    .band .logo {
        margin-left: 24px; width: 56px; height: 38px; border: 1.6px solid var(--logobd); color: var(--logoc);
        display: flex; flex-direction: column; align-items: center; justify-content: center; background: var(--logobg);
    }
    .band .logo b { font: 900 14px/1 Arial, sans-serif; letter-spacing: .3px; }
    .band .logo i { font: 700 7.5px/1.1 Arial, sans-serif; font-style: normal; }
    .band .ttl { flex: 1; text-align: center; padding-left: 8px; }
    .band .ttl .display { display: block; font-size: 36px; font-weight: 700; line-height: 1; letter-spacing: 1px; color: var(--ttl); }
    .band .ttl em { display: block; text-align: right; padding-right: 8px; font: italic 700 11.5px/1.1 Georgia, 'Times New Roman', serif; color: var(--ttl); margin-top: 1px; }
    .band .blk {
        align-self: stretch; width: 128px; background: var(--blk); color: var(--blkc);
        clip-path: polygon(20% 0, 100% 0, 100% 100%, 0 100%);
        display: flex; align-items: center; justify-content: center; padding-left: 14px;
    }
    .band .blk .display { font-size: 24px; font-weight: 700; line-height: .95; letter-spacing: 1px; text-align: center; -webkit-text-stroke: .6px var(--blkst); }

    .addr { position: absolute; left: 4px; right: 4px; top: 68px; height: 30px; display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid var(--ink); padding: 0 4px 2px; }
    .addr .a { font: 700 11.2px/1.15 Arial, sans-serif; width: 300px; color: #111; }
    .addr .m { display: flex; align-items: center; gap: 2px; font: 700 10.5px/1 Arial, sans-serif; }
    .addr .m .l { text-align: left; line-height: 1; }

    .mid { position: absolute; left: 4px; right: 4px; top: 100px; height: 96px; background: var(--mid); padding: 4px 6px 0 12px; }
    .mid .r1 { display: flex; align-items: center; height: 30px; }
    .mid .no { font: italic 13px/1 Georgia, serif; }
    .mid .num { font-size: 17px; margin-left: 8px; letter-spacing: 1px; flex: 1; }
    .mid .dt { font: italic 13px/1 Georgia, serif; display: flex; align-items: center; gap: 5px; }
    .mid .r2, .mid .r3, .tk { display: flex; align-items: center; height: 30px; }
    .mid .l, .tk .l { font: 13.5px/1 Arial, sans-serif; }
    .mid .r2 .l { width: 58px; }
    .mid .r3 .l { width: 66px; }
    .field {
        flex: 1; height: 25px; background: var(--field); border: 1px solid var(--fieldbd);
        padding: 0 6px; display: flex; align-items: center; font-size: 12px; font-weight: 700; color: #111;
    }

    .grid { position: absolute; left: 4px; right: 4px; top: 200px; width: calc(100% - 8px); table-layout: fixed; border-collapse: collapse; border: 1.6px solid var(--ink); }
    .grid th { background: var(--head); color: var(--headc); height: 24px; font: 700 12.5px/1 Arial, sans-serif; border-left: 1px solid rgba(255,255,255,.5); }
    .grid td {
        height: 25.6px; padding: 0 5px; font-size: 10.5px; color: #111;
        border-left: 1px solid #222; border-right: 1px solid #222; border-bottom: 1px dashed #333;
        background: rgba(255,255,255,.7);
    }
    .grid td.sl { background: var(--tint); font-size: 12px; font-weight: 700; color: #222; padding-left: 8px; }
    .grid td.q { background: var(--tint); }
    .grid td.r { text-align: right; }
    .grid .d { max-height: 24px; overflow: hidden; line-height: 1.12; }
    .grid .d small { display: block; font-size: 8px; color: #333; }
    .grid tr.tot td { height: 27px; border-bottom: 0; border-top: 1.6px solid var(--ink); }
    .grid tr.tot td.nb { background: transparent; border-left: 0; border-right: 0; border-top-color: transparent; }
    .grid tr.tot td.taka { background: var(--accent); color: var(--accentc); text-align: center; font-size: 12.5px; font-weight: 600; letter-spacing: .5px; padding: 0; }
    .grid tr.tot td.totv { font-weight: 700; font-size: 12.5px; background: #fff; }

    .tk { position: absolute; left: 10px; right: 10px; top: 724px; }
    .tk .l { width: 86px; }
    .sign { position: absolute; left: 24px; right: 36px; bottom: 16px; display: flex; justify-content: space-between; font: 500 12px/1 Arial, sans-serif; color: #111; }
    .sign span { border-top: 1px dotted #222; padding-top: 4px; }
    .sign span:first-child { width: 130px; margin-left: 4px; }
    .sign span:last-child { width: 150px; text-align: right; }
</style>
@endpush
