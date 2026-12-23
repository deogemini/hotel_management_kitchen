<?php

namespace App\Models;

use App\Services\Billing\SnippeClient;
use App\Support\Branding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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
        'logo_path', 'timezone', 'currency', 'status', 'trial_ends_at', 'subscription_ends_at', 'is_demo',
        'plan', 'approved_at', 'rejected_at', 'review_note', 'suspended_at', 'suspension_reason',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'is_demo' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'suspended_at' => 'datetime',
            'website_visitors' => 'integer',
            'website_visitors_today' => 'integer',
            'website_visitors_today_date' => 'date',
            'website_visitors_this_week' => 'integer',
            'website_visitors_week_start' => 'date',
            'website_visitors_this_month' => 'integer',
            'website_visitors_month_start' => 'date',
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

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /**
     * When the free or paid time runs out. Null means the hotel isn't billed:
     * hotels from before the SaaS conversion, until a super admin sets a date.
     */
    public function accessEndsAt(): ?Carbon
    {
        return collect([$this->trial_ends_at, $this->subscription_ends_at])->filter()->sort()->last();
    }

    public function hasPaidTime(): bool
    {
        return $this->subscription_ends_at?->isFuture() ?? false;
    }

    public function periodEnded(): bool
    {
        return ! $this->is_demo && ($this->accessEndsAt()?->isPast() ?? false);
    }

    /**
     * Staff must pay before using the application. Not enforced until the
     * payment gateway is set up, so no hotel is locked out with no way to pay.
     */
    public function mustPay(): bool
    {
        return $this->periodEnded() && SnippeClient::configured();
    }

    /** Whole days left, or null when not billed. */
    public function daysLeft(): ?int
    {
        $end = $this->accessEndsAt();

        return $end ? max(0, (int) ceil(now()->diffInDays($end, false))) : null;
    }

    public function localDate(?Carbon $date): string
    {
        return $date ? $date->copy()->setTimezone($this->timezone ?: 'Africa/Dar_es_Salaam')->format('j M Y') : '';
    }

    /** Why the public website can't take bookings or messages for this hotel, or null. */
    public function onlineRequestsClosed(): ?string
    {
        return match (true) {
            (bool) $this->is_demo => 'This is a demo listing on '.Branding::platformName().'. It does not accept booking requests or messages.',
            $this->mustPay() => 'This hotel is not taking online requests at the moment. Please contact the hotel directly.',
            default => null,
        };
    }
}
