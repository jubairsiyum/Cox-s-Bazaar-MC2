@if (! empty($is_paid))
    <div class="paid-seal {{ ! empty($compact) ? 'paid-seal--compact' : '' }} {{ $class ?? '' }}" data-paid-seal="true" aria-label="Paid">
        <div class="paid-seal-inner">
            <div class="paid-seal-text">PAID</div>
            <div class="paid-seal-sub">
                SETTLED{{ ! empty($date) ? ' · '.$date->format('d M Y') : '' }}
            </div>
        </div>
    </div>
@endif
