<?php

namespace App\Models;

use App\Services\NumberingService;
use Database\Factories\DsrStockReturnFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DsrStockReturn extends Model
{
    /** @use HasFactory<DsrStockReturnFactory> */
    use HasFactory;

    protected $fillable = ['return_no', 'submission_key', 'dsr_profile_id', 'location_id', 'status', 'requested_by', 'requested_at', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason', 'note'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'approved_at' => 'datetime', 'rejected_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (DsrStockReturn $stockReturn): void {
            $stockReturn->return_no ??= NumberingService::next('dsr_stock_return_prefix', 'DSR-RET');
        });
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DsrStockReturnItem::class);
    }
}
