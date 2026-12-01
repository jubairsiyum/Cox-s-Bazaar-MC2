<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_order_id',
        'unit_id',
        'product_id',
        'brand_id',
        'brand_name',
        'model',
        'storage',
        'color',
        'quantity',
        'unit_price',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    /**
     * The supplier invoice line this receipt line was invoiced on, if any.
     */
    public function supplierInvoiceItem(): HasOne
    {
        return $this->hasOne(SupplierInvoiceItem::class);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /**
     * Human-readable product line, e.g. "Samsung Galaxy S24 (256GB / Black)".
     * Legacy rows without a typed model fall back to the linked product or stock row.
     */
    public function displayName(): string
    {
        $model = trim((string) $this->model);

        if ($model === '') {
            return $this->product?->displayName() ?? $this->unit?->displayName() ?? 'Unknown product';
        }

        $name = trim(implode(' ', array_filter([$this->brand?->name ?? $this->brand_name, $model])));
        $variant = collect([$this->storage, $this->color])->filter()->implode(' / ');

        return $variant === '' ? $name : "{$name} ({$variant})";
    }
}
