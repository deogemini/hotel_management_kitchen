<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS phase 2, step 3: enforce NOT NULL tenant_id on tables whose rows must
 * always belong to an organization. Aborts without changes if any row is
 * still unassigned (run `php artisan tenancy:verify` to inspect).
 *
 * users and audit_trails stay nullable (platform staff / platform events).
 */
return new class extends Migration
{
    private const TABLES = [
        'lodges', 'roles', 'rooms', 'room_images', 'guests', 'companies',
        'bookings', 'menu_items', 'restaurant_orders', 'restaurant_order_items',
        'other_charges', 'invoices', 'invoice_items', 'payments', 'purchases',
        'stock_movements', 'expenses', 'suppliers', 'invoice_settings',
        'sms_settings', 'website_settings', 'website_entries', 'website_enquiries',
    ];

    public function up(): void
    {
        $unassigned = [];
        foreach ($this->tables() as $tableName) {
            $count = DB::table($tableName)->whereNull('tenant_id')->count();
            if ($count > 0) {
                $unassigned[] = "{$tableName}: {$count}";
            }
        }

        if ($unassigned) {
            throw new RuntimeException('Rows without tenant_id, NOT NULL not enforced: '.implode(', ', $unassigned));
        }

        foreach ($this->tables() as $tableName) {
            $this->setNullable($tableName, false);
        }
    }

    public function down(): void
    {
        foreach ($this->tables() as $tableName) {
            $this->setNullable($tableName, true);
        }
    }

    private function tables(): array
    {
        return array_values(array_filter(
            self::TABLES,
            fn (string $table) => Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id')
        ));
    }

    private function setNullable(string $tableName, bool $nullable): void
    {
        // Drop and re-create the foreign key around the change: portable across
        // MySQL, MariaDB and SQLite.
        Schema::table($tableName, fn (Blueprint $table) => $table->dropForeign(['tenant_id']));

        Schema::table($tableName, function (Blueprint $table) use ($nullable) {
            $table->unsignedBigInteger('tenant_id')->nullable($nullable)->change();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });
    }
};
