<?php

namespace App\Models;

use Database\Factories\DsrCashDepositFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DsrCashDeposit extends Model
{
    /** @use HasFactory<DsrCashDepositFactory> */
    use HasFactory;

    protected $fillable = ['dsr_profile_id', 'account_id', 'account_transfer_id', 'amount', 'cash_portion', 'due_portion', 'deposit_date', 'reference_no', 'status', 'created_by', 'approved_by', 'approved_at', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'cash_portion' => 'decimal:2', 'due_portion' => 'decimal:2', 'deposit_date' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function dsr(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(DsrCashMovement::class);
    }

    public function accountTransfer(): BelongsTo
    {
        return $this->belongsTo(AccountTransfer::class);
    }

    public function dueMovements(): HasMany
    {
        return $this->hasMany(DsrDueMovement::class);
    }
}
