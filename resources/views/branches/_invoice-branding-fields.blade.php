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
@endphp

<div class="md:col-span-2 mt-2 pt-6 border-t border-line space-y-5">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h2 class="text-sm font-bold text-ink">Invoice Design &amp; Print Branding</h2>
            <p class="text-xs text-muted mt-0.5">
                Every sale printed or exported as PDF from this branch uses a snapshot of this template, logo, prefix, and branding.
            </p>
        </div>
        <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2.5 py-1 text-[11px] font-semibold text-brand-500 ring-1 ring-brand-500/20">
            PDF &amp; Print Ready
        </span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        {{-- Invoice Template --}}
        <div>
            <label for="invoice_template" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Invoice Template
            </label>
            <select id="invoice_template" name="invoice_template"
                    class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('invoice_template') border-danger @enderror">
                @foreach(\App\Services\InvoicePdfService::templateOptions() as $key => $label)
                    <option value="{{ $key }}" @selected($selectedTemplate === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @error('invoice_template')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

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
                    <input type="text" readonly value="{{ $selectedPrimary }}"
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
                    <input type="text" readonly value="{{ $selectedSecondary }}"
                           class="w-full rounded-xl border border-line bg-soft/50 px-2.5 py-2.5 text-xs font-mono text-ink shadow-2xs">
                </div>
            </div>
        </div>

        {{-- Email & VAT / BIN --}}
        <div>
            <label for="email" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Branch Email (Optional)
            </label>
            <input type="email" id="email" name="email" value="{{ $selectedEmail }}"
                   placeholder="e.g. shop@example.com"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('email') border-danger @enderror">
        </div>

        <div>
            <label for="vat_no" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                VAT / BIN Reg. No. (Optional)
            </label>
            <input type="text" id="vat_no" name="vat_no" value="{{ $selectedVatNo }}"
                   placeholder="e.g. BIN-000000001"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('vat_no') border-danger @enderror">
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
