<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AuditTrail extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'user_id',
        'action',
        'auditable_type',
        'auditable_id',
        'changes',
        'ip_address',
        'user_agent',
        'route',
        'method',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    /**
     * Platform-level events (e.g. a failed login for an unknown email) are
     * recorded without a tenant.
     */
    public function tenantIsRequired(): bool
    {
        return false;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
