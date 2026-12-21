<?php

namespace Database\Seeders;

use App\Models\Lodge;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // Model events stay enabled: BelongsToTenant assigns tenant_id on create.

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed the existing hotel organization created by the tenancy migrations.
        $tenant = Tenant::where('slug', config('saas.default_tenant.slug'))->firstOrFail();

        app(TenantContext::class)->runAs($tenant, fn () => $this->seedTenant());
    }

    private function seedTenant(): void
    {
        $this->seedRolesAndPermissions();
        $defaultLodge = Lodge::firstOrCreate(
            ['name' => 'Lodge One'],
            ['location' => 'Main lodge', 'description' => 'Default lodge for existing rooms and records.']
        );

        if (! User::where('email', 'manager@hotel.test')->exists()) {
            $role = Role::where('name', 'hotel_manager')->first();
            User::create([
                'name' => 'Hotel Manager',
                'email' => 'manager@hotel.test',
                'phone' => env('MANAGER_PHONE'),
                'password' => bcrypt('password'),
                'role' => 'hotel_manager',
                'role_id' => $role?->id,
                'lodge_id' => $defaultLodge->id,
            ]);
        }

        if (! User::where('email', 'test@example.com')->exists()) {
            $role = Role::where('name', 'cashier')->first();
            User::factory()->create([
                'name' => 'Cashier User',
                'email' => 'test@example.com',
                'role' => 'cashier',
                'role_id' => $role?->id,
                'lodge_id' => $defaultLodge->id,
            ]);
        }

        $ownerRole = Role::where('name', 'Owner')->first();
        User::firstOrCreate(
            ['email' => env('OWNER_EMAIL', 'owner@hotel.test')],
            [
                'name' => env('OWNER_NAME', 'Hotel Owner'),
                'phone' => env('OWNER_PHONE'),
                'password' => bcrypt(env('OWNER_PASSWORD', 'password')),
                'role' => 'Owner',
                'role_id' => $ownerRole?->id,
                'lodge_id' => $defaultLodge->id,
            ]
        );
    }

    private function seedRolesAndPermissions(): void
    {
        $roles = [
            'hotel_manager' => ['Hotel Manager', 'Full access to hotel operations, reports, users, and settings.'],
            'cashier' => ['Cashier', 'Front desk, booking, payment, and restaurant cashier access.'],
            'chef' => ['Chef', 'Kitchen order viewing and status updates only.'],
            'bar_counter' => ['Bar Counter', 'Bar counter operations.'],
            'reception' => ['Reception', 'Reception and front desk operations.'],
            'Owner' => ['Owner', 'Full access to all hotel operations and owner-only actions.'],
        ];

        foreach ($roles as $name => [$displayName, $description]) {
            Role::updateOrCreate(
                ['name' => $name],
                ['display_name' => $displayName, 'description' => $description]
            );
        }

        $permissions = [
            ['dashboard.view', 'View Dashboard', 'Dashboard'],
            ['rooms.manage', 'Manage Rooms', 'Rooms'],
            ['guests.manage', 'Manage Guests', 'Guests'],
            ['companies.manage', 'Manage Companies', 'Guests'],
            ['bookings.manage', 'Manage Bookings', 'Bookings'],
            ['checkin.manage', 'Check In / Check Out', 'Bookings'],
            ['restaurant_orders.manage', 'Manage Restaurant Orders', 'Restaurant'],
            ['kitchen_orders.view', 'View Kitchen Orders', 'Kitchen'],
            ['kitchen_orders.update_status', 'Update Kitchen Order Status', 'Kitchen'],
            ['menu_items.manage', 'Manage Menu Items', 'Restaurant'],
            ['service_charges.manage', 'Manage Guest Services', 'Guest Services'],
            ['stocks.manage', 'Manage Stock', 'Stock'],
            ['purchases.manage', 'Manage Purchases', 'Purchases'],
            ['suppliers.manage', 'Manage Suppliers', 'Purchases'],
            ['expenses.manage', 'Manage Expenses', 'Expenses'],
            ['payments.manage', 'Manage Payments', 'Payments'],
            ['reports.view', 'View Reports', 'Reports'],
            ['lodges.manage', 'Manage Lodges', 'Administration'],
            ['users.manage', 'Manage Users and Roles', 'Administration'],
            ['settings.sms.manage', 'Manage SMS Settings', 'Settings'],
            ['settings.invoice.manage', 'Manage Invoice Settings', 'Settings'],
            ['audit_trails.view', 'View Audit Trails', 'Administration'],
        ];

        foreach ($permissions as [$name, $displayName, $module]) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['display_name' => $displayName, 'module' => $module]
            );
        }

        $rolePermissions = [
            'hotel_manager' => Permission::pluck('name')->all(),
            'Owner' => Permission::pluck('name')->all(),
            'cashier' => [
                'dashboard.view',
                'rooms.manage',
                'guests.manage',
                'bookings.manage',
                'checkin.manage',
                'restaurant_orders.manage',
                'payments.manage',
                'companies.manage',
                'service_charges.manage',
                'stocks.manage',
                'purchases.manage',
                'expenses.manage',
            ],
            'chef' => [
                'kitchen_orders.view',
                'kitchen_orders.update_status',
            ],
        ];

        foreach ($rolePermissions as $roleName => $permissionNames) {
            $role = Role::where('name', $roleName)->first();
            $role?->permissions()->sync(Permission::whereIn('name', $permissionNames)->pluck('id'));
        }
    }
}
