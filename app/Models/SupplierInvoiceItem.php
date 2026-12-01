<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product line of a supplier invoice. The brand, model and variant are
 * copied onto the line when the invoice is generated, so the record of what
 * was bought stays the same even if the catalog product is later edited.
 */
class SupplierInvoiceItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_invoice_id',
        'purchase_order_id',
        'purchase_order_item_id',
        'product_id',
        'brand_name',
        'model',
        'storage',
        'color',
        'quantity',
        'unit_price',
        'subtotal',
        'tax_amount',
        'line_total',
        'received_on',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'received_on' => 'date',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────

    public function supplierInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /**
     * Human-readable product line, e.g. "Samsung Galaxy S24 (256GB / Black)".
     */
    public function displayName(): string
    {
        $name = trim(implode(' ', array_filter([$this->brand_name, $this->model])));
        $variant = collect([$this->storage, $this->color])->filter()->implode(' / ');

        if ($name === '') {
            $name = $this->product?->displayName() ?? 'Unknown product';
        }

        return $variant === '' ? $name : "{$name} ({$variant})";
    }
}
