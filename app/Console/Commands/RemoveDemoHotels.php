<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Removes the sample hotels created by DemoHotelsSeeder (tenants.is_demo).
 *
 * Deletes only demo organizations and only the catalogue data the seeder
 * creates (rooms, website content, lodges). If a demo organization holds any
 * operational record (bookings, guests, payments, ...), nothing is deleted.
 */
class RemoveDemoHotels extends Command
{
    protected $signature = 'hotels:remove-demo {--force : Skip the confirmation prompt}';

    protected $description = 'Delete the demo hotels created by DemoHotelsSeeder';

    /** Data the seeder creates, deleted children first. */
    private const SEEDED_TABLES = ['website_entries', 'website_settings', 'room_images', 'rooms', 'lodges', 'roles'];

    /** Any row here means real activity: refuse to delete. */
    private const ACTIVITY_TABLES = [
        'bookings', 'guests', 'companies', 'invoices', 'payments', 'restaurant_orders',
        'other_charges', 'purchases', 'stock_movements', 'expenses', 'website_enquiries', 'users', 'subscription_payments',
    ];

    public function handle(TenantContext $context): int
    {
        $tenants = Tenant::where('is_demo', true)->orderBy('name')->get();

        if ($tenants->isEmpty()) {
            $this->info('No demo hotels found.');

            return self::SUCCESS;
        }

        $ids = $tenants->pluck('id');

        $blocked = $context->withoutTenancy(function () use ($ids): array {
            $found = [];
            foreach (self::ACTIVITY_TABLES as $table) {
                $count = DB::table($table)->whereIn('tenant_id', $ids)->count();
                if ($count > 0) {
                    $found[] = "{$table}: {$count}";
                }
            }

            return $found;
        });

        if ($blocked) {
            $this->error('Demo hotels hold real records, so nothing was deleted: '.implode(', ', $blocked).'.');
            $this->line('Remove those records or mark the organization as not demo first.');

            return self::FAILURE;
        }

        $this->table(['Demo hotel', 'Slug'], $tenants->map(fn (Tenant $t) => [$t->name, $t->slug])->all());

        if (! $this->option('force') && ! $this->confirm("Delete these {$tenants->count()} demo hotels?")) {
            $this->line('Cancelled.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($context, $ids): void {
            $context->withoutTenancy(function () use ($ids): void {
                foreach (self::SEEDED_TABLES as $table) {
                    if ($table === 'roles') {
                        DB::table('permission_role')->whereIn('role_id', DB::table('roles')->whereIn('tenant_id', $ids)->select('id'))->delete();
                    }
                    DB::table($table)->whereIn('tenant_id', $ids)->delete();
                }
                DB::table('tenant_domains')->whereIn('tenant_id', $ids)->delete();
                DB::table('tenants')->whereIn('id', $ids)->where('is_demo', true)->delete();
            });
        });

        $this->info("Deleted {$tenants->count()} demo hotels.");

        return self::SUCCESS;
    }
}
