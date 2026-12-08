@php
    $locationRecord = $location ?? null;
    $settings = is_array($locationRecord?->settings) ? $locationRecord->settings : [];
    $selectedTemplate = old('invoice_template', $locationRecord?->invoice_template ?? config('invoice.default_template', 'classic'));
    $selectedPrefix = old('invoice_prefix', $locationRecord?->invoice_prefix ?? '');
    $selectedPrimary = old('primary_color', $locationRecord?->primary_color ?? '#1e3a8a');
    $selectedSecondary = old('secondary_color', $locationRecord?->secondary_color ?? '#b45309');
    $selectedEmail = old('email', $locationRecord?->email ?? '');
    $selectedVatNo = old('vat_no', $locationRecord?->vat_no ?? '');
    $selectedTagline = old('invoice_tagline', $settings['tagline'] ?? '');
    $selectedSrMobiles = old('invoice_sr_mobiles', $settings['sr_mobiles'] ?? '');
    $selectedFooterNote = old('footer_note', $locationRecord?->footer_note ?? '');
    $selectedTerms = old('terms', $locationRecord?->terms ?? '');
    $selectedBankInfo = old('bank_info', $locationRecord?->bank_info ?? '');
    $logoUrl = null;
    if ($locationRecord?->logo) {
        $logoUrl = \Illuminate\Support\Facades\Storage::disk('public')->exists($locationRecord->logo)
            ? \Illuminate\Support\Facades\Storage::disk('public')->url($locationRecord->logo)
            : asset($locationRecord->logo);
    }

    $templateCards = [
        'classic' => [
            'label' => 'Classic (BD Standard)',
            'paper' => 'A4',
            'desc' => 'Minimalist bilingual A4 invoice with full shop branding',
            'accent' => '#111827',
            'logo' => null,
        ],
        'cmc' => [
            'label' => 'CMC-2 Cash Memo',
            'paper' => 'A5',
            'desc' => 'Clean A5 navy cash memo with CMC-2 & Walton distributor mark',
            'accent' => '#1e3a8a',
            'logo' => asset('cmc2-logo.jpeg'),
        ],
        'walton' => [
            'label' => 'Walton Store',
            'paper' => 'A4',
            'desc' => 'Minimalist A4 invoice with official Walton logo & navy/red rule',
            'accent' => '#253289',
            'logo' => asset('images/brands/walton.svg'),
        ],
        'realme' => [
            'label' => 'Realme Store',
            'paper' => 'A4',
            'desc' => 'Minimalist A4 cash memo with official Realme logo',
            'accent' => '#FFC915',
            'logo' => asset('images/brands/realme.svg'),
        ],
        'tecno' => [
            'label' => 'Tecno Store',
            'paper' => 'A4',
            'desc' => 'Minimalist A4 cash memo with official Tecno logo',
            'accent' => '#0064FE',
            'logo' => asset('images/brands/tecno.svg'),
        ],
        'oppo' => [
            'label' => 'OPPO Brandshop',
            'paper' => 'A4',
            'desc' => 'Minimalist A4 cash memo with official OPPO logo & IMEI boxes',
            'accent' => '#008853',
            'logo' => asset('images/brands/oppo.svg'),
        ],
    ];
    $previewBaseUrl = '/admin/invoices/preview';
@endphp

<div class="md:col-span-2 mt-2 pt-6 border-t border-line space-y-6"
     data-invoice-branding
     data-preview-base="{{ $previewBaseUrl }}"
     data-location-id="{{ $locationRecord?->id ?? '' }}">

    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h2 class="text-sm font-bold text-ink">Invoice Template &amp; Print Branding</h2>
            <p class="text-xs text-muted mt-0.5">
                Choose a template for this branch. Your Branch Name, Address, Phone, and branding below automatically populate the invoice.
            </p>
        </div>
        <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2.5 py-1 text-[11px] font-semibold text-brand-500 ring-1 ring-brand-500/20">
            Live Auto-Preview · PDF Ready
        </span>
    </div>

    {{-- Visual Invoice Template Picker --}}
    <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2.5">
            Select Invoice Template
        </label>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3" role="radiogroup" aria-label="Invoice Template">
            @foreach($templateCards as $key => $card)
                @php $isSelected = $selectedTemplate === $key; @endphp
                <label class="group relative flex flex-col rounded-2xl border-2 p-2.5 cursor-pointer transition-all bg-surface hover:border-brand-500/60 {{ $isSelected ? 'border-brand-500 ring-2 ring-brand-500/20 shadow-sm' : 'border-line' }}"
                       data-template-card="{{ $key }}">
                    <input type="radio"
                           name="invoice_template"
                           value="{{ $key }}"
                           class="sr-only"
                           @checked($isSelected)
                           data-template-radio>

                    {{-- Minimalist Paper Thumbnail with Actual Brand Logo --}}
                    <div class="relative w-full aspect-[3/4] rounded-xl border border-line/80 overflow-hidden mb-2.5 flex flex-col bg-white">
                        <div class="h-1.5 w-full" style="background: {{ $card['accent'] }};"></div>
                        <div class="p-2 flex-1 flex flex-col">
                            <div class="h-6 flex items-center justify-between gap-1 pb-1.5 border-b border-slate-200">
                                @if(! empty($card['logo']))
                                    <img src="{{ $card['logo'] }}" alt="{{ $card['label'] }}" class="max-h-4 max-w-[70%] object-contain">
                                @else
                                    <span class="text-[8px] font-bold tracking-wider uppercase text-slate-700">INVOICE</span>
                                @endif
                                <span class="h-1.5 w-4 rounded bg-slate-300"></span>
                            </div>
                            <div class="mt-2 space-y-1">
                                <div class="h-1 w-2/3 rounded bg-slate-200"></div>
                                <div class="h-1 w-1/2 rounded bg-slate-200"></div>
                            </div>
                            <div class="mt-2.5 pt-1.5 border-t" style="border-color: {{ $card['accent'] }};">
                                <div class="space-y-1">
                                    <div class="h-1 w-full rounded bg-slate-200"></div>
                                    <div class="h-1 w-full rounded bg-slate-200"></div>
                                    <div class="h-1 w-4/5 rounded bg-slate-200"></div>
                                </div>
                            </div>
                            <div class="mt-auto pt-2 flex justify-between items-center border-t border-slate-200">
                                <span class="h-1 w-6 rounded bg-slate-300"></span>
                                <span class="h-1.5 w-8 rounded bg-slate-700"></span>
                            </div>
                        </div>

                        {{-- Selected checkmark pill --}}
                        <span data-selected-badge
                              class="absolute top-2 right-1.5 inline-flex items-center justify-center size-5 rounded-full bg-brand-500 text-white text-[10px] font-bold shadow-xs {{ $isSelected ? '' : 'hidden' }}">
                            ✓
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-1">
                        <span class="text-xs font-bold text-ink leading-tight truncate">{{ $card['label'] }}</span>
                        <span class="shrink-0 rounded-md bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted border border-line">
                            {{ $card['paper'] }}
                        </span>
                    </div>
                    <p class="mt-1 text-[10.5px] leading-snug text-muted line-clamp-2">{{ $card['desc'] }}</p>
                </label>
            @endforeach
        </div>
        @error('invoice_template')
            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
        @enderror
    </div>

    {{-- Live Interactive Invoice Preview --}}
    <div class="rounded-2xl border border-line bg-soft/40 overflow-hidden">
        <div class="flex items-center justify-between gap-3 flex-wrap px-4 py-2.5 bg-surface border-b border-line">
            <div class="flex items-center gap-2">
                <span class="inline-block size-2 rounded-full bg-emerald-500"></span>
                <span class="text-xs font-bold text-ink">Live Template Preview</span>
                <span class="text-[11px] text-muted" data-preview-label>
                    — {{ \App\Services\InvoicePdfService::templateLabel($selectedTemplate) }}
                </span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button"
                        data-preview-refresh
                        class="rounded-lg border border-line bg-surface px-2.5 py-1 text-[11px] font-semibold text-ink hover:bg-soft transition-colors cursor-pointer">
                    Refresh
                </button>
                <a href="{{ $previewBaseUrl }}/{{ $selectedTemplate }}"
                   target="_blank"
                   data-preview-open
                   class="rounded-lg border border-line bg-surface px-2.5 py-1 text-[11px] font-semibold text-ink hover:text-brand-500 hover:border-brand-500/40 transition-colors">
                    Open Full Preview
                </a>
                <a href="{{ $previewBaseUrl }}/{{ $selectedTemplate }}?format=pdf"
                   target="_blank"
                   data-preview-pdf
                   class="rounded-lg bg-brand-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-brand-600 transition-colors">
                    Preview PDF
                </a>
            </div>
        </div>
        <div class="p-3 sm:p-4 flex justify-center bg-slate-100/80 dark:bg-slate-900/40 overflow-x-auto">
            <div class="w-full max-w-[820px] rounded-xl border border-line bg-white shadow-sm overflow-hidden">
                <iframe title="Live Invoice Template Preview"
                        data-preview-frame
                        src="{{ $previewBaseUrl }}/{{ $selectedTemplate }}"
                        class="w-full h-[540px] border-0 bg-white"></iframe>
            </div>
        </div>
    </div>

    {{-- Branding & Contact Details --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        {{-- Invoice Prefix --}}
        <div>
            <label for="invoice_prefix" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Invoice Number Prefix
            </label>
            <input type="text" id="invoice_prefix" name="invoice_prefix" value="{{ $selectedPrefix }}"
                   placeholder="e.g. RLM, TCN, OPP, SAM"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-mono uppercase text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_prefix') border-danger @enderror">
            @error('invoice_prefix')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- Shop Invoice Logo --}}
        <div>
            <label for="invoice_logo" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Branch Invoice Logo (Optional)
            </label>
            <input type="file" id="invoice_logo" name="invoice_logo" accept="image/png,image/jpeg,image/webp,image/svg+xml"
                   class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-xs text-ink file:mr-3 file:rounded-lg file:border-0 file:bg-brand-500/10 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-500 hover:file:bg-brand-500/20 @error('invoice_logo') border-danger @enderror">
            @error('invoice_logo')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
            @if($logoUrl)
                <div class="mt-2.5 flex items-center gap-3 rounded-xl border border-line bg-soft/60 px-3 py-2">
                    <img src="{{ $logoUrl }}"
                         alt="{{ $locationRecord->name }}"
                         class="size-10 rounded-lg object-contain bg-surface border border-line p-0.5">
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-danger cursor-pointer">
                        <input type="checkbox" name="remove_invoice_logo" value="1" class="rounded border-line text-danger focus:ring-danger">
                        <span>Remove logo</span>
                    </label>
                </div>
            @endif
        </div>

        {{-- Brand Colors --}}
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label for="primary_color" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Primary Color
                </label>
                <div class="flex items-center gap-2">
                    <input type="color" id="primary_color" name="primary_color" value="{{ $selectedPrimary }}"
                           class="h-10 w-12 shrink-0 rounded-xl border border-line bg-surface p-1 cursor-pointer">
                    <input type="text" value="{{ $selectedPrimary }}" data-color-mirror="primary_color"
                           class="w-full rounded-xl border border-line bg-soft/50 px-2.5 py-2.5 text-xs font-mono text-ink shadow-2xs">
                </div>
            </div>
            <div>
                <label for="secondary_color" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Secondary Color
                </label>
                <div class="flex items-center gap-2">
                    <input type="color" id="secondary_color" name="secondary_color" value="{{ $selectedSecondary }}"
                           class="h-10 w-12 shrink-0 rounded-xl border border-line bg-surface p-1 cursor-pointer">
                    <input type="text" value="{{ $selectedSecondary }}" data-color-mirror="secondary_color"
                           class="w-full rounded-xl border border-line bg-soft/50 px-2.5 py-2.5 text-xs font-mono text-ink shadow-2xs">
                </div>
            </div>
        </div>

        {{-- Email & VAT / BIN --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label for="email" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Branch Email
                </label>
                <input type="email" id="email" name="email" value="{{ $selectedEmail }}"
                       placeholder="shop@example.com"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('email') border-danger @enderror">
            </div>

            <div>
                <label for="vat_no" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    VAT / BIN Reg. No.
                </label>
                <input type="text" id="vat_no" name="vat_no" value="{{ $selectedVatNo }}"
                       placeholder="BIN-000000001"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('vat_no') border-danger @enderror">
            </div>
        </div>

        {{-- Tagline & SR Mobiles --}}
        <div>
            <label for="invoice_tagline" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Header Tagline / Subtitle
            </label>
            <input type="text" id="invoice_tagline" name="invoice_tagline" value="{{ $selectedTagline }}"
                   placeholder="e.g. Sales &amp; Service Center"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_tagline') border-danger @enderror">
        </div>

        <div>
            <label for="invoice_sr_mobiles" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Extra Contact / SR Mobile Line (Optional)
            </label>
            <input type="text" id="invoice_sr_mobiles" name="invoice_sr_mobiles" value="{{ $selectedSrMobiles }}"
                   placeholder="e.g. 01812-403169, 01812-403170"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_sr_mobiles') border-danger @enderror">
        </div>

        {{-- Footer Note --}}
        <div>
            <label for="footer_note" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Footer Note (Optional)
            </label>
            <input type="text" id="footer_note" name="footer_note" value="{{ $selectedFooterNote }}"
                   placeholder="e.g. Thank you for your business."
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
        </div>

        {{-- Bank Info --}}
        <div>
            <label for="bank_info" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Bank / Payment Info (Optional)
            </label>
            <input type="text" id="bank_info" name="bank_info" value="{{ $selectedBankInfo }}"
                   placeholder="e.g. Dutch-Bangla Bank Ltd. | A/C: 0000-000000-001"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
        </div>

        {{-- Warranty / Terms --}}
        <div class="md:col-span-2">
            <label for="terms" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Terms &amp; Warranty Conditions (Optional)
            </label>
            <input type="text" id="terms" name="terms" value="{{ $selectedTerms }}"
                   placeholder="e.g. Goods once sold are not returnable. Warranty as per brand policy."
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-invoice-branding]');
    if (!root) return;

    const form = root.closest('form');
    const previewBase = root.dataset.previewBase;
    const locationId = root.dataset.locationId;
    const frame = root.querySelector('[data-preview-frame]');
    const openLink = root.querySelector('[data-preview-open]');
    const pdfLink = root.querySelector('[data-preview-pdf]');
    const labelEl = root.querySelector('[data-preview-label]');
    const refreshBtn = root.querySelector('[data-preview-refresh]');
    const cards = Array.from(root.querySelectorAll('[data-template-card]'));
    const labels = @json(\App\Services\InvoicePdfService::templateOptions());

    const fieldMap = {
        name: '#name',
        address: '#address',
        phone: '#phone',
        email: '#email',
        vat_no: '#vat_no',
        invoice_prefix: '#invoice_prefix',
        primary_color: '#primary_color',
        secondary_color: '#secondary_color',
        tagline: '#invoice_tagline',
        sr_mobiles: '#invoice_sr_mobiles',
        footer_note: '#footer_note',
        terms: '#terms',
        bank_info: '#bank_info',
    };

    const selectedTemplate = () => {
        const checked = root.querySelector('[data-template-radio]:checked');
        return checked ? checked.value : 'classic';
    };

    const syncCardStyles = () => {
        const current = selectedTemplate();
        cards.forEach((card) => {
            const active = card.dataset.templateCard === current;
            card.classList.toggle('border-brand-500', active);
            card.classList.toggle('ring-2', active);
            card.classList.toggle('ring-brand-500/20', active);
            card.classList.toggle('shadow-sm', active);
            card.classList.toggle('border-line', !active);
            const badge = card.querySelector('[data-selected-badge]');
            if (badge) badge.classList.toggle('hidden', !active);
        });
        if (labelEl) {
            labelEl.textContent = '— ' + (labels[current] || current);
        }
    };

    const buildPreviewUrl = (asPdf = false) => {
        const tpl = selectedTemplate();
        const params = new URLSearchParams();
        if (locationId) params.set('location_id', locationId);

        Object.entries(fieldMap).forEach(([param, selector]) => {
            const el = form ? form.querySelector(selector) : document.querySelector(selector);
            if (el && el.value.trim() !== '') {
                params.set(param, el.value.trim());
            }
        });

        if (asPdf) params.set('format', 'pdf');
        const qs = params.toString();
        return `${previewBase}/${encodeURIComponent(tpl)}${qs ? '?' + qs : ''}`;
    };

    let timer = null;
    const updatePreview = (immediate = false) => {
        syncCardStyles();
        const htmlUrl = buildPreviewUrl(false);
        const pdfUrl = buildPreviewUrl(true);
        if (openLink) openLink.href = htmlUrl;
        if (pdfLink) pdfLink.href = pdfUrl;

        clearTimeout(timer);
        timer = setTimeout(() => {
            if (frame && frame.src !== htmlUrl) {
                frame.src = htmlUrl;
            }
        }, immediate ? 0 : 320);
    };

    // Template card radios
    root.querySelectorAll('[data-template-radio]').forEach((radio) => {
        radio.addEventListener('change', () => updatePreview(true));
    });

    // Color picker <-> hex input sync
    root.querySelectorAll('[data-color-mirror]').forEach((mirror) => {
        const picker = document.getElementById(mirror.dataset.colorMirror);
        if (!picker) return;
        picker.addEventListener('input', () => {
            mirror.value = picker.value;
            updatePreview(false);
        });
        mirror.addEventListener('input', () => {
            if (/^#[0-9a-fA-F]{6}$/.test(mirror.value.trim())) {
                picker.value = mirror.value.trim();
                updatePreview(false);
            }
        });
    });

    // Listen to branch profile + branding fields
    Object.values(fieldMap).forEach((selector) => {
        const el = form ? form.querySelector(selector) : document.querySelector(selector);
        if (el) {
            el.addEventListener('input', () => updatePreview(false));
            el.addEventListener('change', () => updatePreview(false));
        }
    });

    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => {
            if (frame) frame.src = buildPreviewUrl(false);
        });
    }

    // Initial render with current form values
    updatePreview(true);
});
</script>
