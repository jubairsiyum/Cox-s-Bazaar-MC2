<?php

namespace App\Models;

use Database\Factories\DsrRetailerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DsrRetailer extends Model
{
    /** @use HasFactory<DsrRetailerFactory> */
    use HasFactory;

    protected $fillable = ['dsr_profile_id', 'retailer_id', 'assigned_from', 'assigned_until', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['assigned_from' => 'date', 'assigned_until' => 'date', 'active' => 'boolean'];
    }

    public function dsr(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }
}
