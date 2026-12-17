<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductUnitStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesPaymentStatus;
use App\Enums\StockTransferStatus;
use App\Helpers\Money;
use App\Models\Location;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\SalesInvoice;
use App\Models\StockTransfer;
use App\Models\User;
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
        $invoice->loadMissing([
            'items.unit.product.brand',
            'items.unit.product.category',
            'customer',
            'location',
            'salesOrder',
        ]);

        $orderReference = null;
        $rawNote = trim((string) ($invoice->note ?? ''));
        $cleanNote = '';

        if ($invoice->salesOrder !== null) {
            $orderReference = 'Generated from Sales Order '.$invoice->salesOrder->order_no;
        }

        // Extract any IMEIs recorded on the invoice note (e.g. POS scanned IMEIs)
        // and resolve full ProductUnit records so both IMEI 1 & IMEI 2 appear on the matching line.
        $extractedImeis = $this->extractImeisFromNote($rawNote);
        $matchedProductUnits = $extractedImeis === []
            ? collect()
            : ProductUnit::query()
                ->whereIn('imei_1', $extractedImeis)
                ->orWhereIn('imei_2', $extractedImeis)
                ->get(['id', 'product_id', 'imei_1', 'imei_2']);

        $unitsByProduct = $matchedProductUnits->groupBy('product_id');
        $matchedImeiValues = $matchedProductUnits
            ->flatMap(static fn (ProductUnit $pu): array => array_filter([$pu->imei_1, $pu->imei_2]))
            ->map(static fn (string $val): string => strtolower($val))
            ->flip();

        $unmatchedImeis = array_values(array_filter(
            $extractedImeis,
            static fn (string $code): bool => ! $matchedImeiValues->has(strtolower($code))
        ));

        $lines = [];
        $usedFallbackImeis = false;
        foreach ($invoice->items as $index => $item) {
            $product = $item->unit?->product;
            $productId = $product?->id;

            $lineImeis = [];
            if ($productId !== null && $unitsByProduct->has($productId)) {
                foreach ($unitsByProduct->get($productId) as $pu) {
                    $lineImeis[] = [
                        'imei_1' => $pu->imei_1,
                        'imei_2' => $pu->imei_2,
                    ];
                }
            } elseif (! $usedFallbackImeis && $unmatchedImeis !== []) {
                foreach ($unmatchedImeis as $code) {
                    $lineImeis[] = [
                        'imei_1' => $code,
                        'imei_2' => null,
                    ];
                }
                $usedFallbackImeis = true;
            } elseif ($productId !== null) {
                // Fallback for historical or non-POS invoices where IMEI wasn't stamped in note:
                // prefer Sold units at this location, then InStock units at this location, then any unit with IMEI.
                $fallbackUnits = ProductUnit::query()
                    ->where('product_id', $productId)
                    ->where(static function ($q): void {
                        $q->whereNotNull('imei_1')->orWhereNotNull('imei_2');
                    })
                    ->orderByRaw(
                        'CASE WHEN location_id = ? AND status = ? THEN 0 WHEN location_id = ? AND status = ? THEN 1 WHEN status = ? THEN 2 ELSE 3 END',
                        [
                            $invoice->location_id,
                            ProductUnitStatus::Sold->value,
                            $invoice->location_id,
                            ProductUnitStatus::InStock->value,
                            ProductUnitStatus::Sold->value,
                        ]
                    )
                    ->latest('updated_at')
                    ->take(max(1, (int) $item->quantity))
                    ->get(['imei_1', 'imei_2']);

                foreach ($fallbackUnits as $pu) {
                    $lineImeis[] = [
                        'imei_1' => $pu->imei_1,
                        'imei_2' => $pu->imei_2,
                    ];
                }
            }

            $imeiLabels = [];
            foreach ($lineImeis as $pair) {
                if (filled($pair['imei_1']) && filled($pair['imei_2'])) {
                    $imeiLabels[] = $pair['imei_1'].' / '.$pair['imei_2'];
                } elseif (filled($pair['imei_1'])) {
                    $imeiLabels[] = (string) $pair['imei_1'];
                } elseif (filled($pair['imei_2'])) {
                    $imeiLabels[] = (string) $pair['imei_2'];
                }
            }

            $primaryImei = $lineImeis[0]['imei_1'] ?? $lineImeis[0]['imei_2'] ?? null;

            $specs = array_values(array_filter([
                filled($product?->brand?->name) ? 'Brand: '.$product->brand->name : null,
                filled($product?->model) ? 'Model: '.$product->model : null,
                filled($product?->storage) ? 'Storage: '.$product->storage : null,
                filled($product?->color) ? 'Color: '.$product->color : null,
                filled($product?->category?->name) ? 'Category: '.$product->category->name : null,
                filled($product?->product_id) ? 'SKU: '.$product->product_id : null,
                filled($product?->barcode) ? 'Barcode: '.$product->barcode : null,
            ]));

            $lines[] = [
                'sl' => $index + 1,
                'description' => $product?->name ?: ($item->unit?->displayName() ?? 'Item'),
                'brand' => $product?->brand?->name,
                'category' => $product?->category?->name,
                'model' => $product?->model,
                'storage' => $product?->storage,
                'color' => $product?->color,
                'sku' => $product?->product_id,
                'barcode' => $product?->barcode,
                'specs' => $specs,
                'imei' => $primaryImei,
                'imeis' => $imeiLabels,
                'qty' => (int) $item->quantity,
                'rate' => (float) $item->unit_price,
                'amount' => (float) $item->subtotal,
            ];
        }

        if ($rawNote !== '') {
            $filtered = [];
            foreach (preg_split('/\R/', $rawNote) ?: [] as $line) {
                $trimmed = trim($line);
                if ($trimmed === ''
                    || preg_match('/^Generated from Sales Order\s+\S+$/i', $trimmed) === 1
                    || preg_match('/^POS sale$/i', $trimmed) === 1) {
                    continue;
                }

                // Strip inline IMEI summary already displayed on line items.
                if ($extractedImeis !== []) {
                    $trimmed = trim((string) preg_replace('/(?:\s*\|\s*)?IMEI:\s*[0-9A-Za-z,\s\-]+/i', '', $trimmed));
                    $trimmed = trim($trimmed, " |\t");
                    if ($trimmed === '') {
                        continue;
                    }
                }

                $filtered[] = $trimmed;
            }
            $cleanNote = implode("\n", $filtered);
        }

        $isPaid = $invoice->status === SalesInvoiceStatus::Posted
            && $invoice->payment_status === SalesPaymentStatus::Paid
            && round((float) $invoice->due_amount, 2) <= 0.0;

        $previousDue = SalesInvoiceService::previousDueBeforeInvoice($invoice);
        $currentDue = round((float) $invoice->due_amount, 2);
        $totalDue = round($currentDue + $previousDue, 2);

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
                'due' => $currentDue,
                'previous_due' => $previousDue,
                'total_due' => $totalDue,
            ],
            note: $cleanNote !== '' ? $cleanNote : null,
            expectedDate: $invoice->salesOrder?->expected_date,
            orderReference: $orderReference,
            paymentStatus: $invoice->payment_status?->value,
            invoiceStatus: $invoice->status?->value,
            isPaid: $isPaid,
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
            [
                'sl' => 1,
                'description' => 'Realme C67 4G',
                'specs' => ['Brand: realme', 'Model: C67 4G', 'Storage: 8GB/128GB', 'Color: Sunny Oasis', 'SKU: PRD-0101'],
                'imei' => '867530912345678',
                'imeis' => ['867530912345678 / 867530912345686'],
                'qty' => 1,
                'rate' => 17990.0,
                'amount' => 17990.0,
            ],
            [
                'sl' => 2,
                'description' => 'Tempered Glass Protector',
                'specs' => ['Category: Accessories', 'SKU: PRD-0204'],
                'imei' => null,
                'imeis' => [],
                'qty' => 2,
                'rate' => 250.0,
                'amount' => 500.0,
            ],
            [
                'sl' => 3,
                'description' => '20W Fast Charger with Type-C Cable',
                'specs' => ['Brand: realme', 'Category: Accessories', 'Color: White'],
                'imei' => null,
                'imeis' => [],
                'qty' => 1,
                'rate' => 850.0,
                'amount' => 850.0,
            ],
            [
                'sl' => 4,
                'description' => 'Back Cover (স্বচ্ছ সিলিকন)',
                'specs' => ['Category: Accessories', 'Color: Transparent'],
                'imei' => null,
                'imeis' => [],
                'qty' => 1,
                'rate' => 300.0,
                'amount' => 300.0,
            ],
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

    // ── Purchase invoice (supplier -> warehouse/branch) ─────────────────────

    public function purchaseInvoiceHtml(PurchaseOrder $order): string
    {
        return view('invoices.purchase-invoice', $this->purchaseInvoiceData($order))->render();
    }

    public function purchaseInvoicePrintHtml(PurchaseOrder $order, ?string $backUrl = null, ?string $pdfUrl = null): string
    {
        return view('invoices.purchase-invoice', array_merge(
            $this->purchaseInvoiceData($order),
            [
                'printBar' => [
                    'title' => 'Purchase Invoice',
                    'invoice_no' => (string) $order->reference_no,
                    'template_label' => 'Main Warehouse A4',
                    'back_url' => $backUrl ?? route('purchase-invoices.show', $order),
                    'pdf_url' => $pdfUrl ?? route('purchase-invoices.pdf', $order),
                ],
            ]
        ))->render();
    }

    public function renderPurchaseInvoice(PurchaseOrder $order): string
    {
        return $this->toPdf($this->purchaseInvoiceHtml($order), $this->paperFor('classic'));
    }

    /**
     * @return array<string, mixed>
     */
    public function purchaseInvoiceData(PurchaseOrder $order): array
    {
        $order->loadMissing([
            'items.brand',
            'items.product.brand',
            'items.product.category',
            'items.unit.product.brand',
            'items.productUnits',
            'supplier',
            'location',
            'creator',
            'invoiceItems.supplierInvoice',
        ]);

        // Always use the Main Warehouse branding (fallback to receiving location or CMC preview snapshot).
        $warehouse = Location::mainWarehouse() ?? $order->location;
        $snapshot = $warehouse?->invoiceSnapshot() ?? ShopBranding::previewSnapshot('cmc');

        $lines = [];
        foreach ($order->items as $index => $item) {
            $product = $item->product ?? $item->unit?->product;
            $brandName = $item->brand?->name ?? $item->brand_name ?? $product?->brand?->name;
            $model = $item->model ?? $product?->model;
            $storage = $item->storage ?? $product?->storage;
            $color = $item->color ?? $product?->color;

            $specs = array_values(array_filter([
                filled($brandName) ? 'Brand: '.$brandName : null,
                filled($model) ? 'Model: '.$model : null,
                filled($storage) ? 'Storage: '.$storage : null,
                filled($color) ? 'Color: '.$color : null,
                filled($product?->product_id) ? 'SKU: '.$product->product_id : null,
            ]));

            $imeis = $item->productUnits
                ->map(static fn (ProductUnit $pu): ?string => $pu->imei_1 ?: $pu->imei_2)
                ->filter()
                ->values()
                ->all();

            $title = trim(implode(' ', array_filter([$brandName, $model])));
            if ($title === '') {
                $title = $product?->name ?? $item->unit?->displayName() ?? 'Product';
            }

            $lines[] = [
                'sl' => $index + 1,
                'description' => $title,
                'specs' => $specs,
                'imeis' => $imeis,
                'qty' => (int) $item->quantity,
                'rate' => (float) $item->unit_price,
                'amount' => (float) $item->subtotal,
            ];
        }

        $supplierInvoices = $order->invoiceItems
            ->map(static fn ($ii) => $ii->supplierInvoice)
            ->filter()
            ->unique('id')
            ->values();

        $hasBilling = $supplierInvoices->isNotEmpty();
        $paid = $hasBilling ? (float) $supplierInvoices->sum('paid_amount') : (float) $order->paid_amount;
        $due = $hasBilling ? (float) $supplierInvoices->sum('due_amount') : max(0.0, (float) $order->grand_total - $paid);
        $isCancelled = $order->purchase_status->value === 'cancelled';
        $isPaid = ! $isCancelled && $hasBilling && round($due, 2) <= 0.0;

        $docStatus = match (true) {
            $isCancelled => 'CANCELLED',
            $isPaid => 'PAID',
            $hasBilling && $paid > 0 => 'PARTIAL',
            $hasBilling => 'DUE',
            default => strtoupper($order->purchase_status->label()),
        };

        return [
            'fonts' => $this->fonts(),
            'brand_logos' => $this->brandLogos(),
            'shop' => $this->shopForView($snapshot),
            'invoice_no' => (string) $order->reference_no,
            'date' => $order->order_date ?? now(),
            'receiving_branch' => $order->location?->name ?? ($warehouse?->name ?? 'Main Warehouse'),
            'recorded_by' => $order->creator?->name,
            'supplier' => [
                'name' => $order->supplier?->name ?? 'Unknown Supplier',
                'phone' => $order->supplier?->mobile ?? $order->supplier?->phone ?? null,
                'email' => $order->supplier?->email ?? null,
                'address' => $order->supplier?->address ?? null,
            ],
            'lines' => $lines,
            'totals' => [
                'subtotal' => (float) $order->subtotal,
                'tax_rate' => (float) $order->tax_rate,
                'tax' => (float) $order->tax_amount,
                'total' => (float) $order->grand_total,
                'paid' => $paid,
                'due' => $due,
            ],
            'has_billing' => $hasBilling,
            'is_paid' => $isPaid,
            'doc_status' => $docStatus,
            'in_words' => Money::toWords((float) $order->grand_total),
        ];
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

    // ── Stock transfer invoice (latest classic layout) ──────────────────────

    /**
     * Render the stock transfer invoice to PDF bytes.
     */
    public function renderTransfer(StockTransfer $transfer, ?User $viewer = null): string
    {
        return $this->toPdf($this->transferHtml($transfer, $viewer), [148.0, 210.0]);
    }

    public function transferHtml(StockTransfer $transfer, ?User $viewer = null): string
    {
        return view('invoices.stock-transfer', $this->transferViewData($transfer, $viewer))->render();
    }

    /**
     * Render the stock transfer invoice with a non-printing browser toolbar (Print / Download PDF / Back).
     */
    public function printTransferHtml(StockTransfer $transfer, ?User $viewer = null, ?string $backUrl = null, ?string $pdfUrl = null): string
    {
        return view('invoices.stock-transfer', array_merge(
            $this->transferViewData($transfer, $viewer),
            [
                'printBar' => [
                    'title' => 'Stock Transfer Invoice',
                    'invoice_no' => (string) $transfer->reference_no,
                    'template_label' => 'Stock Transfer',
                    'back_url' => $backUrl ?? route('stock-transfers.show', $transfer),
                    'pdf_url' => $pdfUrl ?? route('stock-transfers.pdf', $transfer),
                ],
            ]
        ))->render();
    }

    /**
     * View data for a stock transfer document, in the same shape as a sales invoice.
     *
     * @return array<string, mixed>
     */
    public function transferViewData(StockTransfer $transfer, ?User $viewer = null): array
    {
        $transfer->loadMissing([
            'items.unit.product.brand',
            'items.unit.product.category',
            'items.productUnits',
            'fromLocation',
            'toLocation',
            'toDsrProfile.user',
            'creator',
            'approver',
        ]);

        $viewer ??= auth()->user();
        $status = $transfer->displayStatusFor($viewer);
        $isReceived = $transfer->status === StockTransferStatus::Received;

        $lines = [];
        foreach ($transfer->items as $index => $item) {
            $product = $item->unit?->product;

            $qty = $item->receivedQty() > 0 && $isReceived
                ? $item->receivedQty()
                : ($item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity);

            $rate = round((float) $item->unit_price, 2);
            $amount = round($qty * $rate, 2);

            $imeiLabels = [];
            foreach ($item->productUnits as $productUnit) {
                if (filled($productUnit->imei_1) && filled($productUnit->imei_2)) {
                    $imeiLabels[] = $productUnit->imei_1.' / '.$productUnit->imei_2;
                } elseif (filled($productUnit->imei_1)) {
                    $imeiLabels[] = (string) $productUnit->imei_1;
                } elseif (filled($productUnit->imei_2)) {
                    $imeiLabels[] = (string) $productUnit->imei_2;
                }
            }

            $specs = array_values(array_filter([
                filled($product?->brand?->name) ? 'Brand: '.$product->brand->name : null,
                filled($product?->model) ? 'Model: '.$product->model : null,
                filled($product?->storage) ? 'Storage: '.$product->storage : null,
                filled($product?->color) ? 'Color: '.$product->color : null,
                filled($product?->category?->name) ? 'Category: '.$product->category->name : null,
                filled($product?->product_id) ? 'SKU: '.$product->product_id : null,
                filled($product?->barcode) ? 'Barcode: '.$product->barcode : null,
            ]));

            $lines[] = [
                'sl' => $index + 1,
                'description' => $item->unit?->displayName() ?? 'Item',
                'brand' => $product?->brand?->name,
                'category' => $product?->category?->name,
                'model' => $product?->model,
                'storage' => $product?->storage,
                'color' => $product?->color,
                'sku' => $product?->product_id,
                'barcode' => $product?->barcode,
                'specs' => $specs,
                'imei' => $imeiLabels[0] ?? null,
                'imeis' => $imeiLabels,
                'qty' => $qty,
                'rate' => $rate,
                'amount' => $amount,
            ];
        }

        $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
        $shipping = round((float) $transfer->shipping_charges, 2);
        $total = round($subtotal + $shipping, 2);

        $snapshot = $transfer->fromLocation?->invoiceSnapshot() ?? ShopBranding::previewSnapshot('cmc');
        $shop = $this->shopForView($snapshot);

        $dsrProfile = $transfer->toDsrProfile;
        $dsrUser = $dsrProfile?->user;
        $isRepresentative = $transfer->isRepresentativeTransfer();

        $to = [
            'name' => $transfer->recipientName(),
            'address' => $isRepresentative ? $dsrProfile?->address : $transfer->toLocation?->address,
            'phone' => $isRepresentative
                ? ($dsrUser?->getAttribute('mobile') ?? $dsrUser?->getAttribute('phone'))
                : $transfer->toLocation?->phone,
            'type' => $isRepresentative
                ? ($dsrProfile?->isSr() ? 'SR' : 'DSR')
                : 'Branch',
            'reference' => $dsrProfile?->dsr_no,
        ];

        $from = [
            'name' => $transfer->fromLocation?->name ?? ($shop['display_name'] ?? 'Source'),
            'address' => $transfer->fromLocation?->address ?? ($snapshot['address'] ?? null),
            'phone' => $transfer->fromLocation?->phone ?? ($snapshot['phone'] ?? null),
            'type' => 'Branch',
        ];

        return [
            'fonts' => $this->fonts(),
            'brand_logos' => $this->brandLogos(),
            'shop' => $shop,
            'invoice_no' => (string) $transfer->reference_no,
            'date' => $transfer->transfer_date ?? now(),
            'expected_date' => null,
            'order_reference' => null,
            'customer' => $to,
            'to' => $to,
            'from' => $from,
            'lines' => $lines,
            'totals' => [
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'total' => $total,
            ],
            'in_words' => Money::toWords($total),
            'note' => $transfer->additional_notes,
            'status_value' => $status['value'],
            'status_label' => $status['label'],
            'prepared_by' => $transfer->creator?->name,
            'approved_by' => $transfer->approver?->name,
            'approved_at' => $transfer->approved_at,
            'is_received' => $isReceived,
            'is_request' => (bool) $transfer->is_request,
            'unit_count' => (int) array_sum(array_column($lines, 'qty')),
            'line_count' => count($lines),
        ];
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
     * Extract normalized IMEI strings from an invoice note (e.g. "IMEI: 351234..., 359876...").
     *
     * @return list<string>
     */
    private function extractImeisFromNote(string $rawNote): array
    {
        if ($rawNote === '' || preg_match_all('/IMEI:\s*([0-9A-Za-z,\s\-]+)/i', $rawNote, $matches) < 1) {
            return [];
        }

        $codes = [];
        foreach ($matches[1] as $segment) {
            foreach (explode(',', $segment) as $part) {
                $normalized = ProductUnit::normalizeImei($part);
                if ($normalized !== null) {
                    $codes[] = $normalized;
                }
            }
        }

        return array_values(array_unique($codes));
    }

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
    private function compose(
        array $snapshot,
        string $number,
        ?CarbonInterface $date,
        array $customer,
        array $lines,
        array $totals,
        ?string $note,
        ?CarbonInterface $expectedDate = null,
        ?string $orderReference = null,
        ?string $paymentStatus = null,
        ?string $invoiceStatus = null,
        ?bool $isPaid = null,
    ): array {
        $due = round((float) ($totals['due'] ?? 0), 2);
        $paid = round((float) ($totals['paid'] ?? 0), 2);

        $resolvedPaymentStatus = $paymentStatus ?? ($due <= 0.0 ? SalesPaymentStatus::Paid->value : ($paid > 0.0 ? SalesPaymentStatus::Partial->value : SalesPaymentStatus::Due->value));
        $resolvedIsPaid = $isPaid ?? (
            $invoiceStatus !== SalesInvoiceStatus::Voided->value
            && $invoiceStatus !== SalesInvoiceStatus::Draft->value
            && $resolvedPaymentStatus === SalesPaymentStatus::Paid->value
            && $due <= 0.0
        );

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
            'payment_status' => $resolvedPaymentStatus,
            'invoice_status' => $invoiceStatus,
            'is_paid' => $resolvedIsPaid,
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
