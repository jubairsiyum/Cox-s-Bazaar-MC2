<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DsrSettlement extends Model
{
    /** @use HasFactory<\Database\Factories\DsrSettlementFactory> */
    use HasFactory;

    protected $fillable = ['dsr_profile_id', 'period_from', 'period_to', 'status', 'issued_value', 'sold_value', 'collected_value', 'deposited_value', 'cash_held_value', 'approved_by', 'approved_at', 'note'];
    protected function casts(): array { return ['period_from' => 'date', 'period_to' => 'date', 'issued_value' => 'decimal:2', 'sold_value' => 'decimal:2', 'collected_value' => 'decimal:2', 'deposited_value' => 'decimal:2', 'cash_held_value' => 'decimal:2', 'approved_at' => 'datetime']; }
    public function dsr(): BelongsTo { return $this->belongsTo(DsrProfile::class, 'dsr_profile_id'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
}
