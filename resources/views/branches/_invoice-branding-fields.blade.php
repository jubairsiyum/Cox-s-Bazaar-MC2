@php
    $locationRecord = $location ?? null;
    $invoiceSettings = is_array($locationRecord?->invoice_settings) ? $locationRecord->invoice_settings : [];
    $selectedTemplate = old('invoice_template', $locationRecord?->invoice_template ?? 'custom');
    $selectedPaper = old('invoice_paper_size', $invoiceSettings['paper_size'] ?? 'a4');
    $selectedAccent = old('invoice_accent_color', $invoiceSettings['accent_color'] ?? '#0f766e');
    $selectedTagline = old('invoice_tagline', $invoiceSettings['tagline'] ?? '');
    $selectedSignatureFor = old('invoice_signature_for', $invoiceSettings['signature_for'] ?? '');
    $selectedSrMobiles = old('invoice_sr_mobiles', $invoiceSettings['sr_mobiles'] ?? '');
    $selectedFooterNote = old('invoice_footer_note', $invoiceSettings['footer_note'] ?? '');
    $selectedBismillah = old('invoice_header_bismillah', ($invoiceSettings['header_bismillah'] ?? true) ? '1' : '0');
@endphp

<div class="md:col-span-2 mt-2 pt-6 border-t border-line space-y-5">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h2 class="text-sm font-bold text-ink">Invoice Design &amp; Print Branding</h2>
            <p class="text-xs text-muted mt-0.5">
                Every sale printed from this branch (POS, Sales Invoices, Collections, or DSR) automatically uses this template, logo, and paper size.
            </p>
        </div>
        <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2.5 py-1 text-[11px] font-semibold text-brand-500 ring-1 ring-brand-500/20">
            A4 / A5 Ready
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
                @foreach(\App\Services\InvoicePrintService::templateOptions() as $key => $label)
                    <option value="{{ $key }}" @selected($selectedTemplate === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @error('invoice_template')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- Default Paper Size --}}
        <div>
            <label for="invoice_paper_size" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Default Paper Size
            </label>
            <select id="invoice_paper_size" name="invoice_paper_size"
                    class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('invoice_paper_size') border-danger @enderror">
                @foreach(\App\Services\InvoicePrintService::paperOptions() as $key => $label)
                    <option value="{{ $key }}" @selected($selectedPaper === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @error('invoice_paper_size')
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
            @if($locationRecord?->invoice_logo)
                <div class="mt-2.5 flex items-center gap-3 rounded-xl border border-line bg-soft/60 px-3 py-2">
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($locationRecord->invoice_logo) }}"
                         alt="{{ $locationRecord->name }}"
                         class="size-10 rounded-lg object-contain bg-surface border border-line p-0.5">
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-danger cursor-pointer">
                        <input type="checkbox" name="remove_invoice_logo" value="1" class="rounded border-line text-danger focus:ring-danger">
                        <span>Remove uploaded logo</span>
                    </label>
                </div>
            @endif
        </div>

        {{-- Brand Accent Color --}}
        <div>
            <label for="invoice_accent_color" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Brand Accent Color
            </label>
            <div class="flex items-center gap-2.5">
                <input type="color" id="invoice_accent_color" name="invoice_accent_color" value="{{ $selectedAccent }}"
                       class="h-10 w-14 shrink-0 rounded-xl border border-line bg-surface p-1 cursor-pointer">
                <input type="text" readonly value="{{ $selectedAccent }}"
                       oninput="document.getElementById('invoice_accent_color').value = this.value"
                       class="w-full rounded-xl border border-line bg-soft/50 px-3.5 py-2.5 text-sm font-mono text-ink shadow-2xs">
            </div>
            <p class="mt-1 text-[11px] text-muted">Used automatically by the Customizable Brand Shop template for headers, tables &amp; borders.</p>
            @error('invoice_accent_color')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- Tagline / Subtitle --}}
        <div>
            <label for="invoice_tagline" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Header Tagline / Subtitle
            </label>
            <input type="text" id="invoice_tagline" name="invoice_tagline" value="{{ $selectedTagline }}"
                   placeholder="e.g. Sales &amp; Service Center"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_tagline') border-danger @enderror">
            @error('invoice_tagline')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- Signature Label --}}
        <div>
            <label for="invoice_signature_for" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Authorized Signature Caption
            </label>
            <input type="text" id="invoice_signature_for" name="invoice_signature_for" value="{{ $selectedSignatureFor }}"
                   placeholder="e.g. For, S.A Mobile World"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_signature_for') border-danger @enderror">
            @error('invoice_signature_for')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- SR / Extra Contact Numbers --}}
        <div>
            <label for="invoice_sr_mobiles" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Extra Contact / SR Mobile Line (Optional)
            </label>
            <input type="text" id="invoice_sr_mobiles" name="invoice_sr_mobiles" value="{{ $selectedSrMobiles }}"
                   placeholder="e.g. 01812-403169, 01812-403170"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_sr_mobiles') border-danger @enderror">
            @error('invoice_sr_mobiles')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- Top Bismillah Header --}}
        <div class="flex items-center pt-5">
            <label class="inline-flex items-center gap-2.5 text-xs font-semibold text-ink cursor-pointer">
                <input type="hidden" name="invoice_header_bismillah" value="0">
                <input type="checkbox" name="invoice_header_bismillah" value="1" @checked($selectedBismillah === '1')
                       class="size-4 rounded border-line text-brand-500 focus:ring-brand-500">
                <span>Show "Bismillahir Rahmanir Rahim" on top of memo header</span>
            </label>
        </div>

        {{-- Footer / Warranty Note --}}
        <div class="md:col-span-2">
            <label for="invoice_footer_note" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Warranty / Footer Note (Optional)
            </label>
            <input type="text" id="invoice_footer_note" name="invoice_footer_note" value="{{ $selectedFooterNote }}"
                   placeholder="e.g. Official brand warranty applies as per manufacturer policy."
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_footer_note') border-danger @enderror">
            @error('invoice_footer_note')
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @enderror
        </div>
    </div>
</div>
