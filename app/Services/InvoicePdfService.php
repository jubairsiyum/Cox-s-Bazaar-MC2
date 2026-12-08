<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Money;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\StockTransfer;
use App\Support\ShopBranding;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Browsershot\Browsershot;

class InvoicePdfService
{
    /** @var array<string, string> */
    private static array $fontCache = [];

    /**
     * Selectable invoice templates as key => label pairs (from config/invoice.php).
     *
     * @return array<string, string>
     */
    public static function templateOptions(): array
    {
        $options = [];

        foreach (config('invoice.templates', []) as $key => $meta) {
            $options[$key] = (string) ($meta['label'] ?? ucfirst($key));
        }

        return $options;
    }

    public static function templateLabel(?string $template): string
    {
        $options = self::templateOptions();
        $default = (string) config('invoice.default_template', 'classic');
        $key = (string) ($template ?: $default);

        return $options[$key] ?? ($options[$default] ?? ucfirst($default));
    }

    /**
     * Render an invoice to PDF bytes from its stored shop snapshot.
     */
    public function render(SalesInvoice $invoice): string
    {
        return $this->toPdf($this->html($invoice), $this->paperFor($this->snapshotOf($invoice)['template'] ?? null));
    }

    public function html(SalesInvoice $invoice): string
    {
        $snapshot = $this->snapshotOf($invoice);

        return view($this->viewName($snapshot['template'] ?? null), $this->viewData($invoice))->render();
    }

    /**
     * Render the invoice HTML with a non-printing browser toolbar (Print / Download PDF / Back).
     */
    public function printHtml(SalesInvoice $invoice, ?string $backUrl = null, ?string $pdfUrl = null): string
    {
        $snapshot = $this->snapshotOf($invoice);
        $template = (string) ($snapshot['template'] ?? config('invoice.default_template', 'classic'));

        return view($this->viewName($template), array_merge(
            $this->viewData($invoice),
            [
                'printBar' => [
                    'title' => 'Sales Invoice',
                    'invoice_no' => (string) $invoice->invoice_no,
                    'template_label' => config("invoice.templates.{$template}.label") ?? ucfirst($template),
                    'back_url' => $backUrl ?? route('sales-invoices.show', $invoice),
                    'pdf_url' => $pdfUrl ?? route('sales-invoices.pdf', $invoice),
                ],
            ]
        ))->render();
    }

    /**
     * View for a snapshot template name; unknown or missing names fall back to "classic".
     */
    public function viewName(?string $template): string
    {
        $template = (string) $template;

        if ($template !== '' && preg_match('/^[a-z0-9_-]+$/', $template) === 1 && view()->exists("invoices.{$template}")
            && array_key_exists($template, config('invoice.templates', []))) {
            return "invoices.{$template}";
        }

        return 'invoices.'.config('invoice.default_template', 'classic');
    }

    /**
     * @return array{0: float, 1: float}
     */
    public function paperFor(?string $template): array
    {
        $templates = config('invoice.templates', []);
        $paper = $templates[$template] ?? $templates[config('invoice.default_template', 'classic')];

        return [(float) $paper['paper'][0], (float) $paper['paper'][1]];
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(SalesInvoice $invoice): array
    {
        $invoice->loadMissing(['items.unit.product', 'customer', 'location', 'salesOrder']);

        $lines = [];
        foreach ($invoice->items as $index => $item) {
            $lines[] = [
                'sl' => $index + 1,
                'description' => $item->unit?->displayName() ?? 'Item',
                'imei' => null,
                'qty' => (int) $item->quantity,
                'rate' => (float) $item->unit_price,
                'amount' => (float) $item->subtotal,
            ];
        }

        $orderReference = null;
        $rawNote = trim((string) ($invoice->note ?? ''));
        $cleanNote = $rawNote;

        if ($invoice->salesOrder !== null) {
            $orderNo = (string) $invoice->salesOrder->order_no;
            $autoLine = 'Generated from Sales Order '.$orderNo;
            $orderReference = $autoLine;

            if ($rawNote !== '') {
                $filtered = array_filter(
                    array_map('trim', preg_split('/\r\n|\r|\n/', $rawNote) ?: []),
                    static fn (string $line): bool => $line !== '' && strcasecmp($line, $autoLine) !== 0
                );
                $cleanNote = implode("\n", $filtered);
            }
        }

        return $this->compose(
            snapshot: $this->snapshotOf($invoice),
            number: (string) $invoice->invoice_no,
            date: $invoice->invoice_date,
            customer: [
                'name' => $invoice->customer?->name ?: 'Walk-in Customer',
                'mobile' => $invoice->customer?->mobile,
                'address' => $invoice->customer?->address,
            ],
            lines: $lines,
            totals: [
                'subtotal' => (float) $invoice->subtotal,
                'discount' => (float) $invoice->cart_discount,
                'tax_rate' => (float) $invoice->tax_rate,
                'tax' => (float) $invoice->tax_amount,
                'total' => (float) $invoice->grand_total,
                'paid' => (float) $invoice->paid_amount,
                'due' => (float) $invoice->due_amount,
            ],
            note: $cleanNote !== '' ? $cleanNote : null,
            expectedDate: $invoice->salesOrder?->expected_date,
            orderReference: $orderReference,
        );
    }

    // ── Preview (dummy data) ────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function previewHtml(string $template, array $overrides = []): string
    {
        if ($template === 'delivery-challan') {
            return view(config('invoice.challan.view'), $this->dummyChallanData())->render();
        }

        return view($this->viewName($template), $this->dummyInvoiceData($template, $overrides))->render();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function previewPdf(string $template, array $overrides = []): string
    {
        return $template === 'delivery-challan'
            ? $this->toPdf($this->previewHtml($template, $overrides), $this->challanPaper())
            : $this->toPdf($this->previewHtml($template, $overrides), $this->paperFor($template));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function dummyInvoiceData(string $template, array $overrides = []): array
    {
        $lines = [
            ['sl' => 1, 'description' => 'Realme C67 4G (8GB/128GB) Sunny Oasis', 'imei' => '867530912345678', 'qty' => 1, 'rate' => 17990.0, 'amount' => 17990.0],
            ['sl' => 2, 'description' => 'Tempered Glass Protector', 'imei' => null, 'qty' => 2, 'rate' => 250.0, 'amount' => 500.0],
            ['sl' => 3, 'description' => '20W Fast Charger with Type-C Cable', 'imei' => null, 'qty' => 1, 'rate' => 850.0, 'amount' => 850.0],
            ['sl' => 4, 'description' => 'Back Cover (স্বচ্ছ সিলিকন)', 'imei' => null, 'qty' => 1, 'rate' => 300.0, 'amount' => 300.0],
        ];

        $subtotal = 19640.0;
        $discount = 140.0;
        $defaultPrefix = match ($template) {
            'walton' => 'WLT',
            default => collect(ShopBranding::definitions())->firstWhere('invoice_template', $template)['invoice_prefix'] ?? 'INV',
        };
        $prefix = filled($overrides['invoice_prefix'] ?? null)
            ? strtoupper(trim((string) $overrides['invoice_prefix']))
            : $defaultPrefix;

        $snapshot = $this->applyPreviewOverrides(ShopBranding::previewSnapshot($template), $overrides);

        return $this->compose(
            snapshot: $snapshot,
            number: $prefix.'-000001',
            date: now(),
            customer: [
                'name' => 'মোহাম্মদ রফিকুল ইসলাম',
                'mobile' => '01712-345678',
                'address' => 'লালদিঘীর পাড়, মেইন রোড, কক্সবাজার',
            ],
            lines: $lines,
            totals: [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax_rate' => 0.0,
                'tax' => 0.0,
                'total' => $subtotal - $discount,
                'paid' => 15000.0,
                'due' => $subtotal - $discount - 15000.0,
            ],
            note: 'Preview document generated with dummy data.',
        );
    }

    /**
     * Merge live branch form values onto a preview snapshot so users see
     * their exact shop name, address, phone, colors, and terms immediately.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function applyPreviewOverrides(array $snapshot, array $overrides): array
    {
        $settings = is_array($snapshot['settings'] ?? null) ? $snapshot['settings'] : [];

        if (! empty($overrides['location_id'])) {
            $location = Location::query()->find((int) $overrides['location_id']);
            if ($location !== null && filled($location->logo)) {
                $snapshot['logo'] = $location->logo;
            }
        }

        foreach (['name', 'address', 'phone', 'email', 'vat_no', 'footer_note', 'terms', 'bank_info'] as $field) {
            if (filled($overrides[$field] ?? null)) {
                $snapshot[$field] = trim((string) $overrides[$field]);
            }
        }

        foreach (['primary_color', 'secondary_color'] as $colorField) {
            $color = trim((string) ($overrides[$colorField] ?? ''));
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1) {
                $snapshot[$colorField] = $color;
            }
        }

        if (filled($overrides['name'] ?? null)) {
            $settings['display_name'] = trim((string) $overrides['name']);
            unset($settings['wordmark'], $settings['partner']);
        }

        foreach (['tagline', 'sr_mobiles'] as $settingKey) {
            if (array_key_exists($settingKey, $overrides) && trim((string) $overrides[$settingKey]) !== '') {
                $settings[$settingKey] = trim((string) $overrides[$settingKey]);
            }
        }

        $snapshot['settings'] = $settings;

        return $snapshot;
    }

    // ── Delivery challan (warehouse -> shop) ────────────────────────────────

    public function challanHtml(StockTransfer $transfer): string
    {
        return view(config('invoice.challan.view'), $this->challanData($transfer))->render();
    }

    public function renderChallan(StockTransfer $transfer): string
    {
        return $this->toPdf($this->challanHtml($transfer), $this->challanPaper());
    }

    /**
     * @return array<string, mixed>
     */
    public function challanData(StockTransfer $transfer): array
    {
        $transfer->loadMissing([
            'items.unit.product',
            'items.productUnits',
            'fromLocation',
            'toLocation',
            'toDsrProfile.user',
            'creator',
        ]);

        $lines = [];
        foreach ($transfer->items as $index => $item) {
            $qty = $item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity;

            $lines[] = [
                'sl' => $index + 1,
                'description' => $item->unit?->displayName() ?? 'Item',
                'imeis' => $item->productUnits
                    ->flatMap(fn ($unit) => array_filter([$unit->imei_1, $unit->imei_2]))
                    ->values()
                    ->all(),
                'qty' => $qty,
            ];
        }

        $from = $transfer->fromLocation?->invoiceSnapshot() ?? ShopBranding::previewSnapshot('cmc');

        return $this->challanCompose(
            from: $from,
            to: [
                'name' => $transfer->recipientName(),
                'address' => $transfer->toLocation?->address,
                'phone' => $transfer->toLocation?->phone,
            ],
            number: (string) $transfer->reference_no,
            date: $transfer->transfer_date,
            lines: $lines,
            note: $transfer->additional_notes,
            preparedBy: $transfer->creator?->name,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function dummyChallanData(): array
    {
        return $this->challanCompose(
            from: ShopBranding::previewSnapshot('cmc'),
            to: [
                'name' => 'Realme Store',
                'address' => "M. Rahman City Center (Under One Bank), Main Road, Cox's Bazar.",
                'phone' => '01861-66 55 66',
            ],
            number: 'TRF-PREVIEW-000001',
            date: now(),
            lines: [
                ['sl' => 1, 'description' => 'Realme C67 4G (8GB/128GB)', 'imeis' => ['867530912345678', '867530912345686'], 'qty' => 2],
                ['sl' => 2, 'description' => 'Realme Narzo N65 (6GB/128GB)', 'imeis' => ['867530912399990'], 'qty' => 1],
                ['sl' => 3, 'description' => 'Realme 20W Charger', 'imeis' => [], 'qty' => 10],
            ],
            note: 'Handle with care. পণ্য বুঝে নেওয়ার সময় গণনা করে দেখুন।',
            preparedBy: 'Warehouse Officer',
        );
    }

    // ── PDF engine ──────────────────────────────────────────────────────────

    /**
     * @param  array{0: float, 1: float}  $paper  width, height in mm
     */
    public function toPdf(string $html, array $paper): string
    {
        $config = config('invoice.pdf');

        $browsershot = Browsershot::html($html)
            ->setNodeModulePath((string) $config['node_modules_path'].DIRECTORY_SEPARATOR.'node_modules')
            ->setChromePath($this->chromePath())
            ->paperSize($paper[0], $paper[1], 'mm')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->setOption('preferCSSPageSize', true)
            ->timeout((int) $config['timeout']);

        if (filled($config['node_binary'])) {
            $browsershot->setNodeBinary((string) $config['node_binary']);
        }

        if (filled($config['npm_binary'])) {
            $browsershot->setNpmBinary((string) $config['npm_binary']);
        }

        if ($config['no_sandbox']) {
            $browsershot->noSandbox();
        }

        return $browsershot->pdf();
    }

    private function chromePath(): string
    {
        $configured = config('invoice.pdf.chrome_path');

        if (filled($configured)) {
            return (string) $configured;
        }

        $candidates = [
            'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
            'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
            'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
            'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
            '/usr/bin/google-chrome',
            '/usr/bin/google-chrome-stable',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
            '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Chrome/Chromium not found. Set INVOICE_CHROME_PATH in .env.');
    }

    // ── Internals ───────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function snapshotOf(SalesInvoice $invoice): array
    {
        return $invoice->shop_snapshot
            ?? $invoice->location?->invoiceSnapshot()
            ?? [];
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function challanPaper(): array
    {
        $paper = config('invoice.challan.paper');

        return [(float) $paper[0], (float) $paper[1]];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $customer
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, float>  $totals
     * @return array<string, mixed>
     */
    private function compose(array $snapshot, string $number, ?CarbonInterface $date, array $customer, array $lines, array $totals, ?string $note, ?CarbonInterface $expectedDate = null, ?string $orderReference = null): array
    {
        return [
            'fonts' => $this->fonts(),
            'brand_logos' => $this->brandLogos(),
            'shop' => $this->shopForView($snapshot),
            'invoice_no' => $number,
            'date' => $date ?? now(),
            'expected_date' => $expectedDate,
            'order_reference' => $orderReference,
            'customer' => $customer,
            'lines' => $lines,
            'totals' => $totals,
            'in_words' => Money::toWords($totals['total'] ?? 0),
            'note' => $note,
        ];
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function challanCompose(array $from, array $to, string $number, ?CarbonInterface $date, array $lines, ?string $note, ?string $preparedBy): array
    {
        return [
            'fonts' => $this->fonts(),
            'from' => $this->shopForView($from),
            'to' => $to,
            'challan_no' => $number,
            'date' => $date ?? now(),
            'lines' => $lines,
            'total_qty' => array_sum(array_column($lines, 'qty')),
            'note' => $note,
            'prepared_by' => $preparedBy,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function shopForView(array $snapshot): array
    {
        $settings = $snapshot['settings'] ?? [];

        return $snapshot + ['settings' => []] + [
            'display_name' => $settings['display_name'] ?? ($snapshot['name'] ?? ''),
            'logo_uri' => $this->logoUri($snapshot['logo'] ?? null),
        ];
    }

    /**
     * Embedded data URIs for actual brand SVG/JPEG logos stored in public/.
     *
     * @return array<string, ?string>
     */
    private function brandLogos(): array
    {
        return [
            'realme' => $this->logoUri('images/brands/realme.svg'),
            'tecno' => $this->logoUri('images/brands/tecno.svg'),
            'walton' => $this->logoUri('images/brands/walton.svg'),
            'oppo' => $this->logoUri('images/brands/oppo.svg'),
            'cmc' => $this->logoUri('cmc2-logo.jpeg'),
        ];
    }

    private function logoUri(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $candidates = [public_path($path)];

        if (Storage::disk('public')->exists($path)) {
            $candidates[] = Storage::disk('public')->path($path);
        }

        foreach ($candidates as $file) {
            if (is_file($file)) {
                $mime = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg'
                    ? 'image/svg+xml'
                    : (mime_content_type($file) ?: 'image/png');

                return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($file));
            }
        }

        return null;
    }

    /**
     * Embedded font data URIs so PDFs never depend on server-installed fonts.
     *
     * @return array<string, string>
     */
    private function fonts(): array
    {
        foreach (config('invoice.fonts') as $key => $file) {
            if (! isset(self::$fontCache[$key])) {
                self::$fontCache[$key] = 'data:font/ttf;base64,'.base64_encode((string) file_get_contents($file));
            }
        }

        return self::$fontCache;
    }
}
