{{-- CMC monogram mark (monitor "C" + "M" + base). Vars: $fill (CSS color), optional $class. --}}
<svg class="{{ $class ?? '' }}" viewBox="0 0 260 230" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <path d="M214 24H48a14 14 0 0 0-14 14v118a14 14 0 0 0 14 14h166" fill="none" stroke="{{ $fill }}" stroke-width="24" stroke-linejoin="round"/>
    <rect x="62" y="48" width="92" height="94" fill="none"/>
    <text x="148" y="132" text-anchor="middle" font-family="Georgia, 'Times New Roman', serif" font-weight="700" font-size="92" fill="{{ $fill }}">M</text>
    <path d="M176 70h64a6 6 0 0 1 6 6v10M176 130h64a6 6 0 0 0 6-6v-10" fill="none" stroke="{{ $fill }}" stroke-width="16" stroke-linecap="round"/>
    <path d="M6 224c4-30 24-46 62-48h124c38 2 58 18 62 48z" fill="{{ $fill }}"/>
</svg>
