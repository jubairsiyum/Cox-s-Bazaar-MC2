<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\PaymentMethod as PaymentMethodEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationRule;

/**
 * A payment made to a supplier from a cash/bank account.
 *
 * One payment can clear several supplier invoices at once: each invoice it
 * touches gets a {@see SupplierPaymentAllocation} holding the exact amount
 * applied to that invoice. The payment amount is the sum of its allocations.
 * Payments are always applied when recorded; there is no approval step.
 *
 * Legacy rows recorded against a single purchase order keep that link in
 * purchase_order_id for history. Their approved amounts were migrated onto
 * supplier invoices as allocations.
 *
 * Method mapping (the clean split between history and new saves):
 *  - legacy rows store App\Enums\PaymentMethod values ('cash', 'bkash', …);
 *    they display through the enum label ('Cash', 'bKash', …) via
 *    methodLabel() and stay accepted by methodRules();
 *  - new saves store the chosen payment_methods reference NAME (the column
 *    is varchar(20)) exactly as displayed in the dropdown, and pass through
 *    methodLabel() unchanged.
 */
class PurchasePayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id',
        'purchase_order_id',
        'account_id',
        'amount',
        'payment_date',
        'method',
        'note',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
            'amount' => 'decimal:2',
            'payment_date' => 'date',
            'status' => ApprovalStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    // ─── Relationships ─────────────────────────────────────────────

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * The purchase a legacy single-invoice payment was recorded against.
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * The cash/bank account the money was paid from.
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class)->orderBy('id');
    }

    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(SupplierInvoice::class, 'supplier_payment_allocations')
            ->withPivot('amount')
            ->withTimestamps();
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * The branch (location) this payment belongs to: the branch of the
     * invoices it clears, or the purchase's branch for legacy rows.
     */
    public function locationId(): ?int
    {
        $this->loadMissing('allocations.supplierInvoice');

        $invoiceLocation = $this->allocations->first()?->supplierInvoice?->location_id;

        if ($invoiceLocation !== null) {
            return (int) $invoiceLocation;
        }

        return $this->purchaseOrder?->location_id !== null
            ? (int) $this->purchaseOrder->location_id
            : null;
    }

    /**
     * Display label for the stored method: legacy enum values ('cash',
     * 'bkash', …) map to their enum label, stored method names show as-is.
     */
    public function methodLabel(): ?string
    {
        if (blank($this->method)) {
            return null;
        }

        return PaymentMethodEnum::tryFrom(mb_strtolower((string) $this->method))?->label()
            ?? (string) $this->method;
    }

    /**
     * Validation rules for the method field: active payment-method reference
     * names (free-text fallback when nothing is configured, like the transfers
     * form) plus the legacy enum values so historical flows keep working.
     *
     * @return list<ValidationRule>
     */
    public static function methodRules(?string $currentValue = null): array
    {
        $names = array_keys(PaymentMethod::options());

        if ($names === []) {
            return [];
        }

        $allowed = array_merge(
            $names,
            array_map(fn (PaymentMethodEnum $case): string => $case->value, PaymentMethodEnum::cases()),
        );

        if (filled($currentValue) && ! in_array($currentValue, $allowed, true)) {
            $allowed[] = $currentValue;
        }

        return [new In($allowed)];
    }

    // ─── Scopes ────────────────────────────────────────────────────

    /**
     * Strict branch isolation: only payments clearing invoices (or legacy
     * purchases) of the given location.
     */
    public function scopeForLocation(Builder $query, int $locationId): Builder
    {
        return $query->where(function (Builder $inner) use ($locationId): void {
            $inner->whereHas('allocations.supplierInvoice', fn (Builder $invoices) => $invoices->where('location_id', $locationId))
                ->orWhereHas('purchaseOrder', fn (Builder $orders) => $orders->where('location_id', $locationId));
        });
    }
}
