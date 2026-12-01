<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\DuplicateCheckService;
use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    public function dsrAssignments(): HasManyThrough
    {
        return $this->hasManyThrough(DsrRetailer::class, Retailer::class, 'customer_id', 'retailer_id');
    }

    public function retailer(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Retailer::class);
    }

    protected $fillable = [
        'customer_id',
        'name',
        'mobile',
        'tel_no',
        'email',
        'country',
        'state',
        'city',
        'postcode',
        'address',
        'note',
        'custom_fields',
        'status',
        'is_provisional',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'custom_fields' => 'array',
            'is_provisional' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Customer $customer) {
            if (empty($customer->customer_id)) {
                $customer->customer_id = NumberingService::nextSequential('customer_prefix', 'CU', 4);
            }
        });

        static::created(function (Customer $customer): void {
            Retailer::firstOrCreate(
                ['customer_id' => $customer->id],
                [
                    'retailer_code' => 'RTL-'.str_pad((string) $customer->id, 6, '0', STR_PAD_LEFT),
                    'status' => $customer->status === 'active' ? 'active' : 'inactive',
                ],
            );
        });

        static::updated(function (Customer $customer): void {
            if ($customer->wasChanged('status')) {
                $customer->retailer?->update(['status' => $customer->status === 'active' ? 'active' : 'inactive']);
            }
        });
    }

    // ── Relationships ──────────────────────────────────────

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function setNameAttribute(?string $value): void
    {
        $this->attributes['name'] = DuplicateCheckService::normalize('name', $value) ?? '';
    }

    public function setMobileAttribute(?string $value): void
    {
        $this->attributes['mobile'] = DuplicateCheckService::normalize('mobile', $value);
    }

    public function setTelNoAttribute(?string $value): void
    {
        $this->attributes['tel_no'] = DuplicateCheckService::normalize('tel_no', $value);
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = DuplicateCheckService::normalize('email', $value);
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->tel_no;
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->tel_no = $value;
    }

    // ── Scopes ─────────────────────────────────────────────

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
                ->orWhere('customer_id', 'like', "%{$term}%")
                ->orWhere('mobile', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('tel_no', 'like', "%{$term}%")
                ->orWhere('city', 'like', "%{$term}%");
        });
    }
}
