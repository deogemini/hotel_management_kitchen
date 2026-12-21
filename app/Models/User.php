<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\TracksPerformer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use BelongsToTenant;
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    use TracksPerformer;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'role',
        'role_id',
        'lodge_id',
        'avatar',
        'password',
        'failed_login_attempts',
        'last_failed_login_at',
        'account_locked_until',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_failed_login_at' => 'datetime',
            'account_locked_until' => 'datetime',
        ];
    }

    /**
     * Users must be loadable before a tenant is known (session restore, login,
     * password reset). Once a tenant context exists, queries are scoped to it.
     */
    public static function tenantScopeFailsClosed(): bool
    {
        return false;
    }

    /**
     * Platform staff (super admins, support officers) belong to no tenant.
     */
    public function tenantIsRequired(): bool
    {
        return false;
    }

    public function isPlatformStaff(): bool
    {
        return $this->tenant_id === null && $this->platform_role !== null;
    }

    public function roleRecord(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function lodge(): BelongsTo
    {
        return $this->belongsTo(Lodge::class);
    }

    public function effectiveRoleName(): ?string
    {
        $role = $this->roleRecord?->name ?? $this->role;

        return [
            'admin' => 'hotel_manager',
            'user' => 'cashier',
        ][$role] ?? $role;
    }

    public function hasRole(string ...$roles): bool
    {
        // Owner is the system-wide role and inherits every role's access.
        if (strtolower((string) $this->effectiveRoleName()) === 'owner') {
            return true;
        }

        return in_array($this->effectiveRoleName(), $roles, true);
    }

    public function hasPermission(string $permission): bool
    {
        // Owner access is system-wide, including permissions added later.
        if (strtolower((string) $this->effectiveRoleName()) === 'owner') {
            return true;
        }

        if ($role = $this->roleRecord) {
            return $role->permissions->contains('name', $permission);
        }

        $fallback = [
            'hotel_manager' => ['*'],
            'owner' => ['*'],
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

        $permissions = $fallback[$this->effectiveRoleName()] ?? [];

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }
}
