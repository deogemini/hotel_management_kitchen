<?php

namespace App\Console\Commands;

use App\Support\Tenancy\TenantTables;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only integrity check for the multi-tenant conversion.
 *
 * Reports, per table: row counts per tenant, rows without a tenant, and rows
 * linked to a record of a different tenant (cross-tenant relationships).
 * Exits non-zero when a problem is found, so it can gate deployments.
 */
class VerifyTenancy extends Command
{
    protected $signature = 'tenancy:verify {--counts : Also print row counts per tenant}';

    protected $description = 'Check tenant_id coverage and cross-tenant relationships (read-only)';

    public function handle(): int
    {
        $problems = 0;

        $this->info('Rows without tenant_id');
        foreach (TenantTables::REQUIRED as $table) {
            if (! $this->hasTenantColumn($table)) {
                $this->error("  {$table}: tenant_id column missing");
                $problems++;

                continue;
            }

            $missing = DB::table($table)->whereNull('tenant_id')->count();
            if ($missing > 0) {
                $this->error("  {$table}: {$missing}");
                $problems++;
            }
        }

        $this->info('Cross-tenant relationships');
        foreach (TenantTables::RELATIONS as [$table, $column, $parent]) {
            if (! $this->hasTenantColumn($table) || ! $this->hasTenantColumn($parent) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $count = DB::table($table)
                ->join($parent, "{$parent}.id", '=', "{$table}.{$column}")
                ->whereColumn("{$parent}.tenant_id", '<>', "{$table}.tenant_id")
                ->count();

            if ($count > 0) {
                $this->error("  {$table}.{$column} -> {$parent}: {$count} mismatched rows");
                $problems++;
            }
        }

        if ($this->option('counts')) {
            $this->info('Rows per tenant');
            $rows = [];
            foreach (TenantTables::all() as $table) {
                if (! $this->hasTenantColumn($table)) {
                    continue;
                }
                foreach (DB::table($table)->select('tenant_id', DB::raw('count(*) as total'))->groupBy('tenant_id')->get() as $row) {
                    $rows[] = [$table, $row->tenant_id ?? 'NULL', $row->total];
                }
            }
            $this->table(['Table', 'Tenant', 'Rows'], $rows);
        }

        if ($problems > 0) {
            $this->error("{$problems} problem(s) found.");

            return self::FAILURE;
        }

        $this->info('Tenancy integrity OK.');

        return self::SUCCESS;
    }

    private function hasTenantColumn(string $table): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id');
    }
}
