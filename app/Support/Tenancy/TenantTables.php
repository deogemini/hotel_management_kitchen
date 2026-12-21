<?php

namespace App\Support\Tenancy;

/**
 * Registry of tables that hold tenant-owned data.
 *
 * Used by the validation presence verifier (exists/unique rules), the
 * tenancy:verify command and documentation. Keep it in sync with models
 * that use the BelongsToTenant trait.
 */
final class TenantTables
{
    /** Tables whose rows always belong to exactly one tenant. */
    public const REQUIRED = [
        'lodges',
        'roles',
        'rooms',
        'room_images',
        'guests',
        'companies',
        'bookings',
        'menu_items',
        'restaurant_orders',
        'restaurant_order_items',
        'other_charges',
        'invoices',
        'invoice_items',
        'payments',
        'purchases',
        'stock_movements',
        'expenses',
        'suppliers',
        'invoice_settings',
        'sms_settings',
        'website_settings',
        'website_entries',
        'website_enquiries',
    ];

    /**
     * Tables where tenant_id may be null:
     *  - users: platform staff (super admins, support) have no tenant.
     *  - audit_trails: platform-level events (e.g. failed login of an unknown email).
     */
    public const OPTIONAL = [
        'users',
        'audit_trails',
    ];

    /**
     * Foreign keys between tenant tables: [table, column, referenced table].
     * Both sides must carry the same tenant_id (checked by tenancy:verify).
     */
    public const RELATIONS = [
        ['users', 'lodge_id', 'lodges'],
        ['users', 'role_id', 'roles'],
        ['rooms', 'lodge_id', 'lodges'],
        ['room_images', 'room_id', 'rooms'],
        ['guests', 'lodge_id', 'lodges'],
        ['companies', 'lodge_id', 'lodges'],
        ['bookings', 'lodge_id', 'lodges'],
        ['bookings', 'guest_id', 'guests'],
        ['bookings', 'room_id', 'rooms'],
        ['menu_items', 'lodge_id', 'lodges'],
        ['restaurant_orders', 'lodge_id', 'lodges'],
        ['restaurant_orders', 'guest_id', 'guests'],
        ['restaurant_orders', 'booking_id', 'bookings'],
        ['restaurant_orders', 'room_id', 'rooms'],
        ['restaurant_order_items', 'restaurant_order_id', 'restaurant_orders'],
        ['restaurant_order_items', 'menu_item_id', 'menu_items'],
        ['other_charges', 'booking_id', 'bookings'],
        ['other_charges', 'guest_id', 'guests'],
        ['invoices', 'guest_id', 'guests'],
        ['invoices', 'booking_id', 'bookings'],
        ['invoices', 'company_id', 'companies'],
        ['invoice_items', 'invoice_id', 'invoices'],
        ['payments', 'guest_id', 'guests'],
        ['payments', 'booking_id', 'bookings'],
        ['payments', 'restaurant_order_id', 'restaurant_orders'],
        ['payments', 'invoice_id', 'invoices'],
        ['purchases', 'lodge_id', 'lodges'],
        ['purchases', 'menu_item_id', 'menu_items'],
        ['stock_movements', 'lodge_id', 'lodges'],
        ['stock_movements', 'menu_item_id', 'menu_items'],
        ['expenses', 'lodge_id', 'lodges'],
        ['suppliers', 'lodge_id', 'lodges'],
        ['website_settings', 'lodge_id', 'lodges'],
    ];

    public static function all(): array
    {
        return array_merge(self::REQUIRED, self::OPTIONAL);
    }

    public static function isTenantTable(string $table): bool
    {
        return in_array($table, self::all(), true);
    }
}
