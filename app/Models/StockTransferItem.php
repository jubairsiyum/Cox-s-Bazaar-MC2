<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class StockTransferItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_transfer_id',
        'unit_id',
        'quantity',
        'requested_quantity',
        'dispatched_quantity',
        'received_quantity',
        'unit_price',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'requested_quantity' => 'integer',
            'dispatched_quantity' => 'integer',
            'received_quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────

    public function requestedQty(): int
    {
        return (int) ($this->requested_quantity ?? $this->quantity);
    }

    public function dispatchedQty(): int
    {
        return (int) $this->dispatched_quantity;
    }

    public function receivedQty(): int
    {
        return (int) $this->received_quantity;
    }

    public function inTransitQty(): int
    {
        return max(0, $this->dispatchedQty() - $this->receivedQty());
    }

    public function remainingToSendQty(): int
    {
        return max(0, $this->requestedQty() - $this->dispatchedQty());
    }

    // ── Relationships ────────────────────────────────────────────────

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * The exact IMEI-identified units this line carries.
     */
    public function productUnits(): BelongsToMany
    {
        return $this->belongsToMany(ProductUnit::class, 'stock_transfer_product_units', 'stock_transfer_item_id', 'product_unit_id')
            ->withTimestamps();
    }
}
