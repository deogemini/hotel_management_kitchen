<?php

namespace App\Support\Tenancy;

use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * Makes every `exists` and `unique` validation rule tenant-aware.
 *
 * Without this, a rule such as `exists:rooms,id` would accept the id of a
 * room that belongs to another hotel organization, and `unique:rooms,...`
 * would block a room number that is only used by another organization.
 */
class TenantAwarePresenceVerifier extends DatabasePresenceVerifier
{
    /**
     * Tables whose rules stay global. users.email / users.phone are login
     * identifiers and must be unique across the whole platform. Controllers
     * that look up users always go through the tenant-scoped User model.
     */
    private const GLOBAL_TABLES = ['users'];

    protected function table($table)
    {
        $query = parent::table($table);

        $context = app(TenantContext::class);
        $tableName = $this->baseTableName($table);

        if ($context->isBypassed()
            || ! TenantTables::isTenantTable($tableName)
            || in_array($tableName, self::GLOBAL_TABLES, true)) {
            return $query;
        }

        if ($context->hasTenant()) {
            return $query->where($tableName.'.tenant_id', $context->id());
        }

        // Fail closed: nothing "exists" and nothing conflicts without a tenant.
        return $query->whereRaw('1 = 0');
    }

    private function baseTableName(string $table): string
    {
        $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

        return trim(preg_split('/\s+as\s+/i', $table)[0]);
    }
}
