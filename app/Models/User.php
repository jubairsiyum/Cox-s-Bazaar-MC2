<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserStatus;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    private ?bool $isFieldRepresentativeCache = null;

    protected $attributes = [
        'status' => UserStatus::Active->value,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'status',
        'branch_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every account here is provisioned by an administrator, seeder or test
        // factory (there is no self-registration), so new accounts are trusted
        // and must never be blocked by the email verification wall.
        static::creating(function (User $user) {
            $user->email_verified_at ??= now();
        });
    }

    // ── Relationships ──────────────────────────────────────

    /**
     * The branch (outlet / business location) this user is assigned to.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'branch_id');
    }

    public function dsrProfile(): HasOne
    {
        return $this->hasOne(DsrProfile::class);
    }

    // ── Scopes ────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('status', UserStatus::Active->value);
    }

    // ── Helpers ───────────────────────────────────────────

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function activate(): void
    {
        $this->update(['status' => UserStatus::Active]);
    }

    public function deactivate(): void
    {
        $this->update(['status' => UserStatus::Inactive]);
        $this->revokeSessions();
    }

    /**
     * Invalidate persisted database sessions and rotate the remember token
     * so deactivated, deleted, or password-changed accounts cannot reuse old sessions.
     */
    public function revokeSessions(?string $exceptSessionId = null): void
    {
        $this->forceFill([
            'remember_token' => Str::random(60),
        ])->saveQuietly();

        $sessionTable = (string) config('session.table', 'sessions');

        if ($sessionTable !== '' && Schema::hasTable($sessionTable)) {
            DB::table($sessionTable)
                ->where('user_id', $this->getKey())
                ->when($exceptSessionId !== null && $exceptSessionId !== '', fn ($q) => $q->where('id', '!=', $exceptSessionId))
                ->delete();
        }
    }

    public function getInitialsAttribute(): string
    {
        return strtoupper(substr($this->name, 0, 2));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin');
    }

    public function isFieldRepresentative(): bool
    {
        if ($this->isFieldRepresentativeCache !== null) {
            return $this->isFieldRepresentativeCache;
        }

        if ($this->isSuperAdmin()) {
            return $this->isFieldRepresentativeCache = false;
        }

        if ($this->hasRole(['DSR', 'SR'])) {
            return $this->isFieldRepresentativeCache = true;
        }

        $exists = $this->relationLoaded('dsrProfile')
            ? $this->dsrProfile !== null
            : $this->dsrProfile()->exists();

        return $this->isFieldRepresentativeCache = $exists;
    }
}
