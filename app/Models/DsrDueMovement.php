<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Signed ledger for money a field representative still owes the office.
 *
 * Positive amounts increase the due balance (for example when a partial cash
 * deposit leaves cash with the representative); negative amounts settle it.
 */
class DsrDueMovement extends Model
{
    protected $fillable = [
        'dsr_profile_id',
        'dsr_cash_deposit_id',
        'type',
        'amount',
        'movement_date',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'movement_date' => 'datetime',
        ];
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(DsrCashDeposit::class, 'dsr_cash_deposit_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
