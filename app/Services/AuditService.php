<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

class AuditService
{
    public static function log(string $action, ?Model $model = null, ?array $changes = null): void
    {
        $request = request();
        $user = auth()->user();
        $filtered = [];
        if ($changes) {
            foreach ($changes as $k => $v) {
                if (in_array($k, self::REDACTED_KEYS, true)) {
                    continue;
                }
                $filtered[$k] = $v;
            }
        }

        $trail = new AuditTrail([
            'user_id' => $user?->id,
            'action' => $action,
            'auditable_type' => $model ? $model->getMorphClass() : null,
            'auditable_id' => $model?->getKey(),
            'changes' => $filtered ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'route' => optional($request->route())->getName(),
            'method' => $request->getMethod(),
        ]);

        // Attribute the event to the active tenant; before a tenant context
        // exists (e.g. during login) fall back to the acting user's tenant.
        $trail->tenant_id = app(TenantContext::class)->id()
            ?? $user?->tenant_id
            ?? ($model instanceof User ? $model->tenant_id : null);
        $trail->save();
    }

    private const REDACTED_KEYS = [
        'password', 'remember_token', 'client_secret', 'smtp_password',
        'api_key', 'secret', 'token', 'verification_token',
    ];
}
