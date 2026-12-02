<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DsrBrandAssignment extends Model
{
    protected $fillable = ['dsr_profile_id', 'brand_id', 'assigned_from', 'assigned_until', 'active'];

    protected function casts(): array
    {
        return ['assigned_from' => 'date', 'assigned_until' => 'date', 'active' => 'boolean'];
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
