<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A hotel organization's payment to the platform for its plan.
 * Platform-level model: always query it through an explicit tenant.
 */
class SubscriptionPayment extends Model
{
    public const PENDING = 'pending';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const VOIDED = 'voided';

    protected $fillable = [
        'tenant_id', 'user_id', 'plan', 'months', 'amount', 'currency', 'phone', 'provider',
        'provider_reference', 'receipt', 'channel', 'status', 'failure_reason',
        'period_start', 'period_end', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'amount' => 'integer',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $payment) => $payment->uuid ??= (string) Str::uuid());
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function planName(): string
    {
        return config("saas.plans.{$this->plan}.name", ucfirst($this->plan));
    }

    /** At most 30 characters, as Snippe requires; the same payment always reuses its key. */
    public function idempotencyKey(): string
    {
        return 'sub-'.substr(str_replace('-', '', $this->uuid), 0, 26);
    }
}
