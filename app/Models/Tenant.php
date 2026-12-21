<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A hotel organization (SaaS customer). Owns one or more hotels (lodges).
 * Platform-level model: never tenant-scoped.
 */
class Tenant extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_TRIAL = 'trial';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAST_DUE = 'past_due';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CANCELLED = 'cancelled';

    /** Statuses that may use the operational application. */
    public const OPERATIONAL_STATUSES = [self::STATUS_TRIAL, self::STATUS_ACTIVE, self::STATUS_PAST_DUE];

    protected $fillable = [
        'name', 'slug', 'email', 'phone', 'country', 'region', 'address',
        'logo_path', 'timezone', 'currency', 'status', 'trial_ends_at', 'is_demo',
        'plan', 'approved_at', 'rejected_at', 'review_note', 'suspended_at', 'suspension_reason',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'is_demo' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant): void {
            $tenant->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function lodges(): HasMany
    {
        return $this->hasMany(Lodge::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    public function isOperational(): bool
    {
        return in_array($this->status, self::OPERATIONAL_STATUSES, true);
    }
}
