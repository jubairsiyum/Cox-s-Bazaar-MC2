{{-- Row of single-character boxes. Vars: $value, $count, optional $style (CSS custom properties). --}}
@php
    $chars = str_split(substr(preg_replace('/\D+/', '', (string) ($value ?? '')), 0, $count));
@endphp
<span class="cells" style="{{ $style ?? '' }}">@for ($i = 0; $i < $count; $i++)<span>{{ $chars[$i] ?? '' }}</span>@endfor</span>
