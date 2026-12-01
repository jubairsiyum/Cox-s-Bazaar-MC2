<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DsrStockMovement extends Model
{
    /** @use HasFactory<\Database\Factories\DsrStockMovementFactory> */
    use HasFactory;

    protected $fillable = ['dsr_profile_id', 'unit_id', 'type', 'quantity', 'unit_value', 'reference_type', 'reference_id', 'movement_date', 'note', 'created_by'];
    protected function casts(): array { return ['quantity' => 'integer', 'unit_value' => 'decimal:2', 'movement_date' => 'datetime']; }
    public function dsr(): BelongsTo { return $this->belongsTo(DsrProfile::class, 'dsr_profile_id'); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function reference(): MorphTo { return $this->morphTo(); }
}
