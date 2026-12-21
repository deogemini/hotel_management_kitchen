<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A custom domain mapped to a tenant (sub-domains use tenants.slug).
 * Only verified domains are used for tenant resolution.
 */
class TenantDomain extends Model
{
    protected $fillable = ['domain', 'is_primary'];

    protected $hidden = ['verification_token'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
