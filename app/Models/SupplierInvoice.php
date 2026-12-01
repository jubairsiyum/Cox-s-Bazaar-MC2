<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier payable generated from the products received on one day.
 *
 * The invoice is the single record that tracks what is owed for those
 * products: its total, the amount paid so far and the remaining due. Every
 * payment to a supplier is cleared against one or more of these invoices
 * through {@see SupplierPaymentAllocation}. The invoice keeps a snapshot of each
 * product line, so the history of what was bought and paid for stays intact.
 */
class SupplierInvoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_no',
        'supplier_id',
        'location_id',
        'invoice_date',
        'total_amount',
        'paid_amount',
        'due_amount',
        'payment_status',
        'notes',
        'legacy_purchase_order_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SupplierInvoice $invoice) {
            if (blank($invoice->invoice_no)) {
                $invoice->invoice_no = NumberingService::next('supplier_invoice_prefix', 'SI');
            }
        });

        static::saving(function (SupplierInvoice $invoice) {
            $total = round((float) $invoice->total_amount, 2);
            $paid = round(min((float) $invoice->paid_amount, $total), 2);

            $invoice->paid_amount = max(0, $paid);
            $invoice->due_amount = round(max(0, $total - (float) $invoice->paid_amount), 2);
            $invoice->payment_status = PaymentStatus::fromAmount($invoice->paid_amount, $total);
        });
    }

    // ── Relationships ────────────────────────────────────────────────

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierInvoiceItem::class)->orderBy('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(PurchasePayment::class, 'supplier_payment_allocations')
            ->withPivot('amount')
            ->withTimestamps();
    }

    // ── Scopes ───────────────────────────────────────────────────────

    /**
     * Invoices that still carry an amount due.
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('due_amount', '>', 0);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('invoice_no', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', "%{$term}%"))
                ->orWhereHas('items', fn (Builder $i) => $i->where('model', 'like', "%{$term}%"));
        });
    }
}
