<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProductUnitStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProductUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'location_id',
        'purchase_order_item_id',
        'status',
        'imei_1',
        'imei_2',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'location_id' => 'integer',
            'purchase_order_item_id' => 'integer',
            'status' => ProductUnitStatus::class,
        ];
    }

    // Relationships

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transferItems(): BelongsToMany
    {
        return $this->belongsToMany(StockTransferItem::class, 'stock_transfer_product_units', 'product_unit_id', 'stock_transfer_item_id');
    }

    // Helpers

    /**
     * Normalise an IMEI typed or scanned in: surrounding whitespace, spaces
     * and dashes are dropped so the same device always compares equal.
     */
    public static function normalizeImei(?string $value): ?string
    {
        $imei = preg_replace('/[\s\-]+/', '', (string) $value);

        return $imei === '' ? null : $imei;
    }

    /**
     * Every IMEI recorded on this unit (IMEI 1 first).
     *
     * @return array<int, string>
     */
    public function imeis(): array
    {
        return array_values(array_filter([$this->imei_1, $this->imei_2]));
    }

    public function hasImei(): bool
    {
        return $this->imei_1 !== null || $this->imei_2 !== null;
    }

    // Scopes

    public function scopeAtLocation(Builder $query, ?int $locationId): Builder
    {
        return $locationId === null
            ? $query->whereNull('location_id')
            : $query->where('location_id', $locationId);
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('status', ProductUnitStatus::InStock->value);
    }

    public function scopePendingImei(Builder $query): Builder
    {
        return $query->where('status', ProductUnitStatus::PendingImei->value);
    }

    /**
     * Units that can be transferred: identified (an IMEI is required to reach
     * InStock) and on the shelf.
     */
    public function scopeTransferable(Builder $query): Builder
    {
        return $query->where('status', ProductUnitStatus::InStock->value);
    }

    /**
     * Match any IMEI (IMEI 1 or IMEI 2) against a typed or scanned value.
     */
    public function scopeWhereImei(Builder $query, string $imei): Builder
    {
        return $query->where(fn (Builder $inner) => $inner->where('imei_1', $imei)->orWhere('imei_2', $imei));
    }
}
