<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\DuplicateCheckService;
use App\Services\NumberingService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'name',
        'photo',
        'brand_id',
        'category_id',
        'location_id',
        'model',
        'barcode',
        'storage',
        'color',
        'purchase_price',
        'sale_price',
        'status',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'location_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->product_id)) {
                $product->product_id = NumberingService::nextSequential('product_prefix', 'PRD', 4);
            }

            if (blank($product->name)) {
                $product->name = trim(($product->brand?->name ?? '').' '.($product->model ?? ''));
            }
        });
    }

    // ── Relationships ────────────────────────────────────────────────

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The single stock row holding this product variant's quantity.
     */
    public function stockRow(): HasOne
    {
        return $this->hasOne(Unit::class);
    }

    /**
     * The IMEI-identified physical units of this product.
     */
    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    /**
     * The photo gallery of this product, in display order.
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ProductPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    // ── Accessors ────────────────────────────────────────────

    /**
     * Public URL of the stored product photo, or null when none is set.
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->photo ? Storage::disk('public')->url($this->photo) : null,
        );
    }

    // ── Mutators ─────────────────────────────────────────────────────

    /**
     * Normalise identity values so validation, storage and the variant
     * uniqueness rule always agree on what "the same variant" means.
     */
    public function setNameAttribute(?string $value): void
    {
        $this->attributes['name'] = DuplicateCheckService::normalize('name', $value) ?? '';
    }

    public function setStorageAttribute(?string $value): void
    {
        $this->attributes['storage'] = DuplicateCheckService::normalize('storage', $value);
    }

    public function setColorAttribute(?string $value): void
    {
        $this->attributes['color'] = DuplicateCheckService::normalize('color', $value);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /**
     * Human-readable name including the variant (storage / color).
     */
    public function displayName(): string
    {
        $variant = collect([$this->storage, $this->color])
            ->filter()
            ->implode(' / ');

        return $variant === '' ? $this->name : "{$this->name} ({$variant})";
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Display URLs of every photo. Products without gallery photos fall back to the legacy single photo.
     *
     * @return array<int, string>
     */
    public function galleryUrls(): array
    {
        if ($this->photos->isEmpty()) {
            return $this->photo_url ? [$this->photo_url] : [];
        }

        return $this->photos
            ->map(fn (ProductPhoto $photo): ?string => $photo->display_url)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Validation rule (attached to the "model" field): a product identity
     * (brand, model, storage, color) may exist only once, so its stock always
     * stays on a single stock row. Stock is then added through IMEIs.
     *
     * Matching ignores case and surrounding whitespace, always excludes the
     * record being updated ($ignoreId) and soft-deleted records.
     */
    public static function uniqueIdentityRule(?int $brandId, ?string $storage, ?string $color, ?int $ignoreId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($brandId, $storage, $color, $ignoreId) {
            $exists = Product::query()
                ->matchingIdentity($brandId, (string) $value, $storage, $color)
                ->whereNull('deleted_at')
                ->when($ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if ($exists) {
                $fail('This product already exists (same brand, model, storage and color). Add its IMEIs to the existing product instead.');
            }
        };
    }

    // ── Scopes ───────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Validation rule for the legacy Units module, which keys a quantity entry
     * by product name + storage + color. Matching ignores case and whitespace,
     * excludes the record being updated ($ignoreId) and soft-deleted records.
     */
    public static function uniqueVariantRule(?string $storage, ?string $color, ?int $ignoreId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($storage, $color, $ignoreId) {
            $exists = Product::query()
                ->matchingVariant((string) $value, $storage, $color)
                ->whereNull('deleted_at')
                ->when($ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if ($exists) {
                $fail('This product variant already exists (same name, storage and color). Update its quantity instead of adding a duplicate row.');
            }
        };
    }

    /**
     * Match a product by name + storage + color (legacy Units module). Comparison
     * is case- and whitespace-insensitive and treats NULL and an empty variant as the same.
     */
    public function scopeMatchingVariant(Builder $query, string $name, ?string $storage, ?string $color): Builder
    {
        return $query
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->whereRaw("LOWER(TRIM(COALESCE(storage, ''))) = ?", [mb_strtolower(trim((string) $storage))])
            ->whereRaw("LOWER(TRIM(COALESCE(color, ''))) = ?", [mb_strtolower(trim((string) $color))]);
    }

    /**
     * Match the single product that represents a brand + model + variant
     * (storage / color). Comparison is case- and whitespace-insensitive and
     * treats NULL and an empty value as the same.
     */
    public function scopeMatchingIdentity(Builder $query, ?int $brandId, string $model, ?string $storage, ?string $color): Builder
    {
        return $query
            ->when(
                $brandId === null,
                fn (Builder $q) => $q->whereNull('brand_id'),
                fn (Builder $q) => $q->where('brand_id', $brandId),
            )
            ->whereRaw("LOWER(TRIM(COALESCE(model, ''))) = ?", [mb_strtolower(trim($model))])
            ->whereRaw("LOWER(TRIM(COALESCE(storage, ''))) = ?", [mb_strtolower(trim((string) $storage))])
            ->whereRaw("LOWER(TRIM(COALESCE(color, ''))) = ?", [mb_strtolower(trim((string) $color))]);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('product_id', 'like', "%{$term}%")
                ->orWhere('model', 'like', "%{$term}%")
                ->orWhere('barcode', 'like', "%{$term}%")
                ->orWhere('color', 'like', "%{$term}%")
                ->orWhereHas('brand', fn (Builder $b) => $b->where('name', 'like', "%{$term}%"))
                ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', "%{$term}%"));
        });
    }
}
