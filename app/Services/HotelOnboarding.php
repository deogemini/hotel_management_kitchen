<?php

namespace App\Services;

use App\Models\Lodge;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Branding;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hotel self-registration and the super admin's review of it.
 *
 * A registration creates a *pending* organization with its first hotel, its
 * standard roles and the owner's login. Pending organizations are not listed
 * on the website and their staff can't open the application until a super
 * admin approves them, which starts the free trial. Rejecting or suspending
 * never deletes any data.
 */
class HotelOnboarding
{
    /** Standard roles every new organization starts with. */
    private const ROLES = [
        'Owner' => ['Owner', 'Full access to all hotel operations and owner-only actions.', '*'],
        'hotel_manager' => ['Hotel Manager', 'Manages daily hotel operations.', '*'],
        'cashier' => ['Cashier', 'Front desk, restaurant and payments.', [
            'dashboard.view', 'rooms.manage', 'guests.manage', 'bookings.manage', 'checkin.manage',
            'restaurant_orders.manage', 'payments.manage', 'companies.manage', 'service_charges.manage',
            'stocks.manage', 'purchases.manage', 'expenses.manage',
        ]],
    ];

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array{hotel_name:string, region:string, city:string, address:?string, plan:string,
     *               owner_name:string, email:string, phone:string, password:string}  $data
     */
    public function register(array $data): Tenant
    {
        $tenant = DB::transaction(function () use ($data): Tenant {
            $tenant = Tenant::create([
                'name' => $data['hotel_name'],
                'slug' => $this->uniqueSlug($data['hotel_name']),
                'email' => Str::lower($data['email']),
                'phone' => $data['phone'],
                'country' => 'TZ',
                'region' => $data['region'],
                'address' => collect([$data['address'] ?? null, $data['city']])->filter()->implode(', '),
                'timezone' => 'Africa/Dar_es_Salaam',
                'currency' => 'TZS',
                'status' => Tenant::STATUS_PENDING,
                'plan' => $data['plan'],
            ]);

            $this->context->runAs($tenant, function () use ($tenant, $data): void {
                $lodge = Lodge::create([
                    'name' => $tenant->name,
                    'location' => $tenant->address,
                    'phone_number' => $data['phone'],
                ]);

                $owner = $this->createRoles();

                User::create([
                    'name' => $data['owner_name'],
                    'email' => Str::lower($data['email']),
                    'phone' => $data['phone'],
                    'password' => Hash::make($data['password']),
                    'role' => 'Owner',
                    'role_id' => $owner->id,
                    'lodge_id' => $lodge->id,
                ]);
            });

            return $tenant;
        });

        AuditService::log('platform.registration.received', $tenant, ['plan' => $tenant->plan, 'region' => $tenant->region]);

        if ($sales = config('saas.sales_email')) {
            $this->mail($sales, 'New hotel registration: '.$tenant->name, implode("\n", [
                'A hotel registered on '.Branding::platformName().' and is waiting for approval.',
                '',
                'Hotel: '.$tenant->name,
                'Location: '.$tenant->address.' ('.$tenant->region.')',
                'Plan: '.$tenant->plan,
                'Contact: '.$data['owner_name'].', '.$tenant->email.', '.$tenant->phone,
                '',
                'Review it at '.route('platform.admin.hotels.edit', $tenant),
            ]), $tenant);
        }

        return $tenant;
    }

    public function approve(Tenant $tenant, ?string $note = null): void
    {
        $tenant->update([
            'status' => Tenant::STATUS_TRIAL,
            'trial_ends_at' => now()->addDays((int) config('saas.trial_days', 14)),
            'approved_at' => now(),
            'rejected_at' => null,
            'review_note' => $note,
        ]);
        AuditService::log('platform.registration.approved', $tenant, ['note' => $note]);

        if ($tenant->email) {
            $this->mail($tenant->email, 'Your hotel is approved on '.Branding::platformName(), implode("\n", [
                'Good news: '.$tenant->name.' is approved on '.Branding::platformName().'.',
                'Your free trial runs until '.$tenant->trial_ends_at->format('j M Y').'.',
                '',
                'Sign in with the e-mail and password you registered with: '.route('login'),
                'Your hotel website: '.route('public.home', ['hotel' => $tenant->slug]),
            ]), $tenant);
        }
    }

    public function reject(Tenant $tenant, ?string $note = null): void
    {
        $tenant->update([
            'status' => Tenant::STATUS_CANCELLED,
            'rejected_at' => now(),
            'review_note' => $note,
        ]);
        AuditService::log('platform.registration.rejected', $tenant, ['note' => $note]);
    }

    public function suspend(Tenant $tenant, ?string $reason = null): void
    {
        $tenant->update([
            'status' => Tenant::STATUS_SUSPENDED,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);
        AuditService::log('platform.tenant.suspended', $tenant, ['reason' => $reason]);
    }

    public function reactivate(Tenant $tenant): void
    {
        $onTrial = $tenant->trial_ends_at?->isFuture() ?? false;

        $tenant->update([
            'status' => $onTrial ? Tenant::STATUS_TRIAL : Tenant::STATUS_ACTIVE,
            'suspended_at' => null,
            'suspension_reason' => null,
            'rejected_at' => null,
            'approved_at' => $tenant->approved_at ?? now(),
        ]);
        AuditService::log('platform.tenant.reactivated', $tenant, ['status' => $tenant->status]);
    }

    private function createRoles(): Role
    {
        $all = Permission::pluck('id', 'name');

        foreach (self::ROLES as $name => [$displayName, $description, $permissions]) {
            $role = Role::create(['name' => $name, 'display_name' => $displayName, 'description' => $description]);
            $role->permissions()->sync($permissions === '*' ? $all->values() : $all->only($permissions)->values());
            $roles[$name] = $role;
        }

        return $roles['Owner'];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'hotel', 50, '');
        if (in_array($base, config('saas.reserved_subdomains', []), true)) {
            $base .= '-hotel';
        }

        $slug = $base;
        for ($i = 2; Tenant::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /** Mail failures never undo a registration or review. */
    private function mail(string $to, string $subject, string $body, Tenant $tenant): void
    {
        try {
            Mail::raw($body, fn ($message) => $message->to($to)->subject($subject));
        } catch (Throwable $e) {
            Log::warning('Hotel onboarding e-mail not sent.', ['tenant_id' => $tenant->id, 'subject' => $subject, 'error' => $e->getMessage()]);
        }
    }
}
