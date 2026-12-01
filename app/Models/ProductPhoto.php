<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProductPhoto extends Model
{
    protected $fillable = [
        'product_id',
        'path',
        'url',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Public URL of the photo: the external URL when one was given, otherwise the stored file.
     */
    protected function displayUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->url ?: ($this->path ? Storage::disk('public')->url($this->path) : null),
        );
    }
}
