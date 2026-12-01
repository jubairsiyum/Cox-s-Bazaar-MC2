<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Services\NumberingService;

class DsrProfile extends Model
{
    /** @use HasFactory<\Database\Factories\DsrProfileFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'representative_type', 'dsr_no', 'status', 'settlement_frequency', 'custom_settlement_frequency', 'note'];

    public function getSettlementFrequencyLabelAttribute(): string
    {
        return $this->settlement_frequency === 'custom'
            ? ($this->custom_settlement_frequency ?: 'Custom schedule')
            : ucfirst($this->settlement_frequency);
    }

    protected static function booted(): void
    {
        static::creating(function (DsrProfile $profile): void {
            $profile->dsr_no ??= NumberingService::nextSequential('dsr_prefix', 'DSR', 4);
        });
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function retailers(): HasMany { return $this->hasMany(DsrRetailer::class); }
    public function stockMovements(): HasMany { return $this->hasMany(DsrStockMovement::class); }
    public function settlements(): HasMany { return $this->hasMany(DsrSettlement::class); }
    public function cashDeposits(): HasMany { return $this->hasMany(DsrCashDeposit::class); }
    public function salesInvoices(): HasMany { return $this->hasMany(SalesInvoice::class); }
    public function collections(): HasMany { return $this->hasMany(CustomerCollection::class); }

    public function isDsr(): bool { return $this->representative_type === 'dsr'; }
    public function isSr(): bool { return $this->representative_type === 'sr'; }
}
