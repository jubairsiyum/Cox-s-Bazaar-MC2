<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesPaymentStatus;
use App\Services\InvoiceSequenceService;
use App\Services\NumberingService;
use App\Services\SalesScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesInvoice extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'invoice_no',
        'submission_key',
        'invoice_date',
        'customer_id',
        'dsr_profile_id',
        'sale_channel',
        'sales_order_id',
        'location_id',
        'shop_snapshot',
        'branch_id',
        'status',
        'payment_status',
        'subtotal',
        'discount_amount',
        'cart_discount',
        'tax_rate',
        'tax_amount',
        'grand_total',
        'credit_amount',
        'paid_amount',
        'due_amount',
        'note',
        'void_reason',
        'posted_at',
        'voided_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'datetime',
            'shop_snapshot' => 'array',
            'status' => SalesInvoiceStatus::class,
            'payment_status' => SalesPaymentStatus::class,
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'cart_discount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'credit_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'dsr_profile_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SalesInvoice $invoice) {
            $shop = $invoice->location_id !== null ? Location::find($invoice->location_id) : null;

            if ($shop !== null && blank($invoice->shop_snapshot)) {
                $invoice->shop_snapshot = $shop->invoiceSnapshot();
            }

            if (blank($invoice->invoice_no)) {
                $invoice->invoice_no = $shop !== null && filled($shop->invoice_prefix)
                    ? app(InvoiceSequenceService::class)->next($shop)
                    : NumberingService::next('sales_invoice_prefix', 'INV');
            }
        });

        static::updating(function (SalesInvoice $invoice) {
            if (! $invoice->isDirty('shop_snapshot') && ! $invoice->isDirty('location_id')) {
                return;
            }

            // A draft that is moved to another shop is re-stamped; anything else is frozen.
            if (! $invoice->isDirty('shop_snapshot')
                && $invoice->getOriginal('status') === SalesInvoiceStatus::Draft
                && ($shop = Location::find($invoice->location_id)) !== null) {
                $invoice->shop_snapshot = $shop->invoiceSnapshot();

                return;
            }

            if ($invoice->isDirty('shop_snapshot') && $invoice->getOriginal('shop_snapshot') !== null) {
                throw new \LogicException('Invoice shop snapshot is immutable.');
            }
        });

        static::saving(function (SalesInvoice $invoice) {
            // due = grand total − return credits − payments, floored at zero;
            // payments beyond that stay as a customer advance (paid_amount).
            // A voided invoice is settled and never collects anything.
            $invoice->due_amount = $invoice->status === SalesInvoiceStatus::Voided
                ? 0.0
                : round(
                    max(0, (float) $invoice->grand_total - (float) $invoice->credit_amount - (float) $invoice->paid_amount),
                    2
                );

            $invoice->payment_status = SalesPaymentStatus::derive(
                $invoice->status,
                $invoice->paid_amount,
                $invoice->due_amount
            );
        });
    }

    // ── Relationships ────────────────────────────────────────────────

    public function items(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CustomerCollectionAllocation::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function dsr(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(DsrProfile::class, 'dsr_profile_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Accessors ────────────────────────────────────────────────────

    /**
     * Outstanding amount the customer still owes for this invoice.
     */
    protected function paymentDue(): Attribute
    {
        return Attribute::make(
            get: fn (): float => round(max(0, (float) $this->due_amount), 2),
        );
    }

    /**
     * Net invoice value after approved return credits.
     */
    protected function netTotal(): Attribute
    {
        return Attribute::make(
            get: fn (): float => round((float) $this->grand_total - (float) $this->credit_amount, 2),
        );
    }

    // ── Scopes ───────────────────────────────────────────────────────

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        $needle = trim($term);

        return $query->where(function (Builder $q) use ($needle) {
            $q->where('invoice_no', 'like', "%{$needle}%")
                ->orWhere('note', 'like', "%{$needle}%")
                ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', "%{$needle}%"))
                ->orWhereHas('location', fn (Builder $l) => $l->where('name', 'like', "%{$needle}%"))
                ->orWhereHas('items.unit.product', fn (Builder $p) => $p->where('name', 'like', "%{$needle}%"));

            if (str_contains(strtolower($needle), 'walk')) {
                $q->orWhereNull('customer_id');
            }
        });
    }

    /**
     * Apply the shared sales list/report filters (source, search, customer/walk-in,
     * document status, payment status, date range, and branch scope).
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters, ?User $user = null): Builder
    {
        $source = trim((string) ($filters['source'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));
        $customer = trim((string) ($filters['customer_id'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $paymentStatus = trim((string) ($filters['payment_status'] ?? ''));
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        $location = trim((string) ($filters['location_id'] ?? ''));

        $query
            ->when($source === 'pos', fn (Builder $q) => $q->whereNull('sales_order_id'))
            ->when($source === 'order', fn (Builder $q) => $q->whereNotNull('sales_order_id'))
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->when($customer === 'walkin', fn (Builder $q) => $q->whereNull('customer_id'))
            ->when($customer !== '' && $customer !== 'walkin' && (int) $customer > 0, fn (Builder $q) => $q->where('customer_id', (int) $customer))
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($paymentStatus !== '', fn (Builder $q) => $q->where('payment_status', $paymentStatus))
            ->when($dateFrom !== '', fn (Builder $q) => $q->where('invoice_date', '>=', $dateFrom.' 00:00:00'))
            ->when($dateTo !== '', fn (Builder $q) => $q->where('invoice_date', '<=', $dateTo.' 23:59:59'));

        if ($user !== null) {
            $query = SalesScope::scopeQuery($query, $user);
        }

        return $query->when(
            $location !== '' && (int) $location > 0 && ($user === null || ! SalesScope::isRestricted($user)),
            fn (Builder $q) => $q->where('location_id', (int) $location)
        );
    }
}
