<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DsrSettlementItem extends Model
{
    protected $fillable = ['dsr_settlement_id', 'unit_id', 'opening_quantity', 'received_quantity', 'sold_quantity', 'returned_quantity', 'customer_returned_quantity', 'damaged_quantity', 'adjusted_quantity', 'expected_closing_quantity', 'physical_quantity', 'note'];

    protected function casts(): array
    {
        return ['opening_quantity' => 'integer', 'received_quantity' => 'integer', 'sold_quantity' => 'integer', 'returned_quantity' => 'integer', 'customer_returned_quantity' => 'integer', 'damaged_quantity' => 'integer', 'adjusted_quantity' => 'integer', 'expected_closing_quantity' => 'integer', 'physical_quantity' => 'integer'];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DsrSettlement::class, 'dsr_settlement_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
