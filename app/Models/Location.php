<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LocationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use HasFactory, SoftDeletes;

    public const MAIN_WAREHOUSE_NAME = "Cox's Bazar Mobile Center -2 (Main Warehouse)";

    protected $fillable = [
        'name',
        'code',
        'type',
        'branch_id',
        'status',
        'address',
        'phone',
        'note',
        'created_by',
        'logo',
        'primary_color',
        'secondary_color',
        'email',
        'vat_no',
        'invoice_prefix',
        'invoice_template',
        'footer_note',
        'terms',
        'bank_info',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'type' => LocationType::class,
            'settings' => 'array',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(BranchTarget::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'to_location_id');
    }

    public function outgoingTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'from_location_id');
    }

    public function salesInvoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class);
    }

    public function salesReturns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function purchaseReturns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'branch_id');
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /**
     * Name of the invoice template configured for this shop (validated, with fallback).
     */
    public function resolvedInvoiceTemplate(): string
    {
        $template = (string) $this->invoice_template;

        return array_key_exists($template, config('invoice.templates', []))
            ? $template
            : (string) config('invoice.default_template', 'classic');
    }

    /**
     * Immutable copy of the branding needed to render an invoice later.
     *
     * @return array<string, mixed>
     */
    public function invoiceSnapshot(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'logo' => $this->logo,
            'vat_no' => $this->vat_no,
            'template' => $this->resolvedInvoiceTemplate(),
            'primary_color' => $this->primary_color,
            'secondary_color' => $this->secondary_color,
            'footer_note' => $this->footer_note,
            'terms' => $this->terms,
            'bank_info' => $this->bank_info,
            'settings' => $this->settings ?? [],
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * The default branch a product is assigned to: the Main Warehouse.
     *
     * Resolved robustly in order — the primary Main Warehouse by name or WH01
     * code, then legacy "Main Warehouse", then the first warehouse-type
     * location, then the first active location — so a product is never left
     * unassigned when a warehouse is missing.
     */
    public static function mainWarehouse(): ?Location
    {
        return static::query()
            ->where('name', self::MAIN_WAREHOUSE_NAME)
            ->active()
            ->oldest('id')
            ->first()
            ?? static::query()
                ->where('name', 'Main Warehouse')
                ->active()
                ->oldest('id')
                ->first()
            ?? static::query()
                ->where('code', 'WH01')
                ->active()
                ->oldest('id')
                ->first()
            ?? static::query()
                ->where('type', LocationType::Warehouse->value)
                ->active()
                ->oldest('id')
                ->first()
            ?? static::query()
                ->active()
                ->oldest('id')
                ->first();
    }

    // ── Scopes ───────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%")
                ->orWhere('address', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('note', 'like', "%{$term}%");
        });
    }
}
