<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Money;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

/**
 * Resolves the branch-specific invoice print template, paper size (A4/A5),
 * branding metadata, and formatted helper values for any SalesInvoice.
 */
class InvoicePrintService
{
    /**
     * Selectable invoice layout presets (assigned per branch/location).
     *
     * @var array<string, string>
     */
    public const TEMPLATES = [
        'custom' => 'Brand Shop Cash Memo (Customizable)',
        'realme_store' => 'Realme Store (Amber Gold Cash Memo)',
        'tecno_store' => 'Tecno Store (Royal Blue Cash Memo)',
        'oppo_brandshop' => 'OPPO Brandshop (Emerald Green Cash Memo)',
        'cmc2_warehouse' => "Cox's Bazar Mobile Center -2 (Navy Cash Memo)",
        'default' => 'Classic ERP Invoice (General)',
    ];

    /**
     * Supported print paper sizes.
     *
     * @var array<string, string>
     */
    public const PAPER_SIZES = [
        'a4' => 'A4 Portrait',
        'a5' => 'A5 Portrait',
    ];

    /**
     * @return array<string, string>
     */
    public static function templateOptions(): array
    {
        return self::TEMPLATES;
    }

    /**
     * @return array<string, string>
     */
    public static function paperOptions(): array
    {
        return self::PAPER_SIZES;
    }

    public static function templateLabel(?string $templateKey): string
    {
        $key = $templateKey ?: 'custom';

        return self::TEMPLATES[$key] ?? self::TEMPLATES['custom'];
    }

    /**
     * Resolve the Blade view name and data payload for printing a SalesInvoice.
     *
     * @return array{view: string, data: array<string, mixed>}
     */
    public static function resolve(SalesInvoice $invoice, ?string $requestedPaper = null, ?string $backUrl = null): array
    {
        $location = $invoice->location ?? Location::mainWarehouse();
        $template = self::resolveTemplateKey($location);
        $settings = is_array($location?->invoice_settings) ? $location->invoice_settings : [];

        $paper = strtolower(trim((string) ($requestedPaper ?? '')));
        if (! array_key_exists($paper, self::PAPER_SIZES)) {
            $configuredPaper = strtolower((string) ($settings['paper_size'] ?? 'a4'));
            $paper = array_key_exists($configuredPaper, self::PAPER_SIZES) ? $configuredPaper : 'a4';
        }

        $companyName = (string) Setting::get('company_name', config('app.name', "Cox's Bazaar Mobile Center"));
        $companyAddress = (string) Setting::get('company_address', "Cox's Bazaar, Chittagong, Bangladesh");
        $companyPhone = (string) Setting::get('company_phone', '+880 1800-000000');

        $shopName = trim((string) ($location?->name ?: $companyName));
        $shopAddress = trim((string) ($location?->address ?: $companyAddress));
        $shopPhone = trim((string) ($location?->phone ?: $companyPhone));

        $logoUrl = ($location?->invoice_logo && Storage::disk('public')->exists($location->invoice_logo))
            ? Storage::disk('public')->url($location->invoice_logo)
            : null;

        $accentColor = self::sanitizeHexColor($settings['accent_color'] ?? null, self::defaultAccentFor($template));
        $tagline = trim((string) ($settings['tagline'] ?? self::defaultTaglineFor($template)));
        $srMobiles = trim((string) ($settings['sr_mobiles'] ?? ($template === 'cmc2_warehouse' ? '01812-403169, 01812-403170, 01812-403171' : '')));
        $headerBismillah = (bool) ($settings['header_bismillah'] ?? in_array($template, ['realme_store', 'tecno_store', 'custom'], true));
        $signatureFor = trim((string) ($settings['signature_for'] ?? 'For, '.$shopName));
        $footerNote = trim((string) ($settings['footer_note'] ?? ''));

        $invoiceDate = $invoice->invoice_date;
        $dateParts = [
            'day' => $invoiceDate?->format('d') ?? '',
            'month' => $invoiceDate?->format('m') ?? '',
            'year' => $invoiceDate?->format('Y') ?? '',
        ];

        $viewName = "sales-invoices.templates.{$template}";
        if (! View::exists($viewName)) {
            $viewName = View::exists('sales-invoices.templates.default')
                ? 'sales-invoices.templates.default'
                : 'sales-invoices.print';
        }

        $displayLines = self::extractDisplayNoteLines($invoice);

        return [
            'view' => $viewName,
            'data' => [
                'invoice' => $invoice,
                'location' => $location,
                'backUrl' => $backUrl ?? route('sales-invoices.show', $invoice),
                'templateKey' => $template,
                'templateLabel' => self::templateLabel($template),
                'paperSize' => $paper,
                'branding' => [
                    'shopName' => $shopName,
                    'address' => $shopAddress,
                    'phone' => $shopPhone,
                    'logoUrl' => $logoUrl,
                    'accentColor' => $accentColor,
                    'tagline' => $tagline,
                    'srMobiles' => $srMobiles,
                    'headerBismillah' => $headerBismillah,
                    'signatureFor' => $signatureFor,
                    'footerNote' => $footerNote,
                    'companyName' => $companyName,
                ],
                'dateParts' => $dateParts,
                'amountInWords' => Money::toWords((float) $invoice->grand_total),
                'customerPhoneDigits' => self::digitBoxes($invoice->customer?->mobile, 11),
                'imeiDigits' => self::extractImeiDigits($invoice->note, 15),
                'imeiList' => $displayLines['imeis'],
                'cleanNote' => $displayLines['note'],
            ],
        ];
    }

    private static function resolveTemplateKey(?Location $location): string
    {
        $configured = trim((string) ($location?->invoice_template ?? ''));
        if ($configured !== '' && $configured !== 'default' && array_key_exists($configured, self::TEMPLATES) && View::exists("sales-invoices.templates.{$configured}")) {
            return $configured;
        }

        $code = strtoupper((string) ($location?->code ?? ''));

        $inferred = match ($code) {
            'WH01' => 'cmc2_warehouse',
            'BS01' => 'realme_store',
            'BS02' => 'tecno_store',
            'BS03' => 'oppo_brandshop',
            default => 'default',
        };

        if (View::exists("sales-invoices.templates.{$inferred}")) {
            return $inferred;
        }

        return 'default';
    }

    private static function defaultAccentFor(string $template): string
    {
        return match ($template) {
            'cmc2_warehouse' => '#1e3a8a',
            'oppo_brandshop' => '#046a38',
            'tecno_store' => '#0f3b8c',
            'realme_store' => '#eab308',
            default => '#0f766e',
        };
    }

    private static function defaultTaglineFor(string $template): string
    {
        return match ($template) {
            'cmc2_warehouse' => 'Distributor of Smart Mobile',
            'oppo_brandshop' => 'BRANDSHOP',
            'tecno_store' => 'Mobile Sales Center',
            'realme_store' => 'Sales & Service Center',
            default => 'Distribution & Brand Shop',
        };
    }

    private static function sanitizeHexColor(mixed $value, string $fallback): string
    {
        $hex = is_string($value) ? trim($value) : '';

        return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1 ? strtolower($hex) : $fallback;
    }

    /**
     * Split a phone string into fixed-length single-character boxes.
     *
     * @return array<int, string>
     */
    private static function digitBoxes(?string $value, int $length): array
    {
        $digits = preg_replace('/\D+/', '', (string) ($value ?? '')) ?? '';
        if (strlen($digits) > $length) {
            $digits = substr($digits, -$length);
        }

        $chars = $digits === '' ? [] : str_split($digits);

        return array_pad($chars, $length, '');
    }

    /**
     * Extract the first 15-digit IMEI found in invoice notes as single-digit boxes.
     *
     * @return array<int, string>
     */
    private static function extractImeiDigits(?string $note, int $length): array
    {
        if (preg_match('/\b(\d{15})\b/', (string) ($note ?? ''), $matches) === 1) {
            return array_pad(str_split($matches[1]), $length, '');
        }

        return array_fill(0, $length, '');
    }

    /**
     * Separate IMEI summary tokens from general invoice notes.
     *
     * @return array{imeis: array<int, string>, note: string}
     */
    private static function extractDisplayNoteLines(SalesInvoice $invoice): array
    {
        $rawNote = trim((string) ($invoice->note ?? ''));
        $imeis = [];

        if ($rawNote !== '' && preg_match_all('/\b\d{14,16}\b/', $rawNote, $matches) > 0) {
            $imeis = array_values(array_unique($matches[0]));
        }

        // The order link is printed as its own header line (see the
        // _order-reference partial); it is never a product description row.
        // Invoices recorded before the link moved to the header still carry the
        // "Generated from Sales Order SO-…" marker at the top of their note.
        $lines = array_values(array_filter(
            preg_split('/\R/', $rawNote) ?: [],
            fn (string $line): bool => preg_match('/^\s*Generated from Sales Order\s+\S+\s*$/i', $line) !== 1
        ));

        return [
            'imeis' => $imeis,
            'note' => trim(implode("\n", $lines)),
        ];
    }
}
