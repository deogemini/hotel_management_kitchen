<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * SaaS phase 2, step 2: make every operational table tenant-owned.
 *
 *  1. Create the default organization for the existing hotel.
 *  2. Add a nullable tenant_id to every tenant table.
 *  3. Backfill existing rows to the default organization in id batches.
 *  4. Replace global unique constraints with tenant-scoped ones.
 *  5. Persist the previously hard-coded invoice defaults for the existing hotel.
 *
 * Record ids and relationships are preserved. NOT NULL is enforced by the
 * next migration, after `php artisan tenancy:verify` has been reviewed.
 *
 * The table list is frozen here on purpose (do not import app classes).
 */
return new class extends Migration
{
    private const TABLES = [
        'lodges', 'users', 'roles', 'rooms', 'room_images', 'guests', 'companies',
        'bookings', 'menu_items', 'restaurant_orders', 'restaurant_order_items',
        'other_charges', 'invoices', 'invoice_items', 'payments', 'purchases',
        'stock_movements', 'expenses', 'suppliers', 'invoice_settings',
        'sms_settings', 'website_settings', 'website_entries', 'website_enquiries',
        'audit_trails',
    ];

    /** [table, old global unique columns, new tenant-scoped unique columns] */
    private const UNIQUES = [
        ['lodges', ['name'], ['tenant_id', 'name']],
        ['roles', ['name'], ['tenant_id', 'name']],
        ['rooms', ['room_number'], ['tenant_id', 'lodge_id', 'room_number']],
        ['bookings', ['booking_number'], ['tenant_id', 'booking_number']],
        ['restaurant_orders', ['order_number'], ['tenant_id', 'order_number']],
        ['invoices', ['invoice_number'], ['tenant_id', 'invoice_number']],
        ['payments', ['payment_number'], ['tenant_id', 'payment_number']],
    ];

    /** Composite indexes for hotel-level listings and reports. */
    private const HOTEL_INDEXES = [
        'rooms', 'guests', 'bookings', 'restaurant_orders', 'invoices', 'payments',
        'purchases', 'stock_movements', 'expenses', 'menu_items',
    ];

    private const BATCH = 5000;

    public function up(): void
    {
        $tenantId = $this->defaultTenantId();

        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'tenant_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->restrictOnDelete();
            });

            $this->backfill($tableName, $tenantId);
        }

        foreach (self::UNIQUES as [$tableName, $old, $new]) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $old, $new) {
                if (Schema::hasIndex($tableName, $old, 'unique')) {
                    $table->dropUnique($old);
                }
                $table->unique($new);
            });
        }

        foreach (self::HOTEL_INDEXES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'lodge_id')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->index(['tenant_id', 'lodge_id']));
            }
        }

        $this->preserveInvoiceDefaults($tenantId);
    }

    public function down(): void
    {
        // Drop the tenant_id foreign keys first: MySQL uses the composite
        // (tenant_id, …) indexes below to back them and refuses to drop an
        // index a foreign key still needs (error 1553).
        foreach (array_reverse(self::TABLES) as $tableName) {
            if (Schema::hasTable($tableName) && $this->hasTenantForeignKey($tableName)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropForeign(['tenant_id']));
            }
        }

        foreach (self::HOTEL_INDEXES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasIndex($tableName, ['tenant_id', 'lodge_id'])) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex(['tenant_id', 'lodge_id']));
            }
        }

        // Restoring global uniqueness fails (by design) once a second tenant
        // reuses a room/invoice number: roll back only before onboarding others.
        foreach (self::UNIQUES as [$tableName, $old, $new]) {
            if (! Schema::hasTable($tableName) || ! Schema::hasIndex($tableName, $new, 'unique')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($old, $new) {
                $table->dropUnique($new);
                $table->unique($old);
            });
        }

        foreach (array_reverse(self::TABLES) as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'tenant_id')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('tenant_id'));
            }
        }
    }

    private function hasTenantForeignKey(string $tableName): bool
    {
        foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
            if ($foreignKey['columns'] === ['tenant_id']) {
                return true;
            }
        }

        return false;
    }

    private function defaultTenantId(): int
    {
        $config = config('saas.default_tenant');

        $existing = DB::table('tenants')->where('slug', $config['slug'])->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('tenants')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'name' => $config['name']
                ?: DB::table('lodges')->orderBy('id')->value('name')
                ?: 'Main Hotel',
            'slug' => $config['slug'],
            'email' => $config['email'],
            'country' => $config['country'],
            'timezone' => $config['timezone'],
            'currency' => $config['currency'],
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function backfill(string $tableName, int $tenantId): void
    {
        $maxId = (int) DB::table($tableName)->max('id');

        for ($start = 1; $start <= $maxId; $start += self::BATCH) {
            DB::table($tableName)
                ->whereBetween('id', [$start, $start + self::BATCH - 1])
                ->whereNull('tenant_id')
                ->update(['tenant_id' => $tenantId]);
        }
    }

    /**
     * Before the conversion InvoiceSetting::details() fell back to values
     * hard-coded for the original hotel. Store them on that hotel's settings
     * row so its invoices print exactly as before, and new tenants start clean.
     */
    private function preserveInvoiceDefaults(int $tenantId): void
    {
        if (! Schema::hasTable('invoice_settings')) {
            return;
        }

        $legacyDefaults = [
            'logo_path' => null,
            'name' => 'HARD ROCK LODGE', 'tin' => '121-013-479',
            'phone' => '', 'email' => '', 'address' => '', 'currency' => 'TZS',
            'payment_name' => 'HARD ROCK LODGE', 'merchant_number' => '61253910',
            'payment_provider' => 'SELCOME', 'bank_name' => '', 'account_name' => '',
            'account_number' => '', 'swift_code' => '',
            'terms' => 'Payment is due within 7 days of receiving this invoice. We sincerely appreciate your business.',
        ];

        // Only the original single-hotel install had these defaults in effect.
        $hadLegacyData = DB::table('lodges')->where('tenant_id', $tenantId)->exists();
        if (! $hadLegacyData) {
            return;
        }

        $row = DB::table('invoice_settings')->where('tenant_id', $tenantId)->orderBy('id')->first();

        if ($row) {
            $details = json_decode($row->details ?? '[]', true) ?: [];
            DB::table('invoice_settings')->where('id', $row->id)->update([
                'details' => json_encode(array_replace($legacyDefaults, $details)),
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('invoice_settings')->insert([
            'tenant_id' => $tenantId,
            'details' => json_encode($legacyDefaults),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
