<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DsrCashMovement extends Model
{
    protected $fillable = ['dsr_profile_id', 'customer_collection_id', 'dsr_cash_deposit_id', 'type', 'amount', 'movement_date', 'created_by', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'movement_date' => 'datetime'];
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(CustomerCollection::class, 'customer_collection_id');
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
