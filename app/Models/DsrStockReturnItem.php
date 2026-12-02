<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class DsrStockReturnItem extends Model
{
    protected $fillable = ['dsr_stock_return_id', 'unit_id', 'quantity', 'approved_quantity', 'note'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'approved_quantity' => 'integer'];
    }

    public function stockReturn(): BelongsTo
    {
        return $this->belongsTo(DsrStockReturn::class, 'dsr_stock_return_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
