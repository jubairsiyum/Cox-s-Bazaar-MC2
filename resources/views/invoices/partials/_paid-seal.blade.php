@if (! empty($is_paid))
    @php
        $sealText = $text ?? 'PAID';
        $sealSub = $sub ?? ('SETTLED'.(! empty($date) ? ' · '.$date->format('d M Y') : ''));
    @endphp
    <div class="paid-seal {{ ! empty($compact) ? 'paid-seal--compact' : '' }} {{ $class ?? '' }}" data-paid-seal="true" aria-label="{{ $ariaLabel ?? 'Paid' }}">
        <div class="paid-seal-inner">
            <div class="paid-seal-text">{{ $sealText }}</div>
            <div class="paid-seal-sub">{{ $sealSub }}</div>
        </div>
    </div>
@endif
