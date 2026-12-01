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

    protected $fillable = ['user_id', 'dsr_no', 'status', 'settlement_frequency', 'note'];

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
}
