{{-- Three boxes: day / month / year. Vars: $date, optional $style (CSS custom properties). --}}
<span class="datebox" style="{{ $style ?? '' }}"><span>{{ $date->format('d') }}</span><span>{{ $date->format('m') }}</span><span>{{ $date->format('Y') }}</span></span>
