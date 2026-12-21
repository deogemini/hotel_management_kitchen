<?php

namespace App\Console\Commands;

use App\Http\Middleware\EnsurePlatformAdmin;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Creates (or resets the password of) a platform super admin: a user with no
 * hotel organization who can open /platform-admin.
 *
 * Values come from options, then PLATFORM_ADMIN_* in .env, then a prompt.
 * No default password exists; the password is stored hashed only.
 */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:admin {--email= : Login e-mail} {--name= : Display name}';

    protected $description = 'Create or update a HOTEL TANZANIA platform super admin';

    public function handle(TenantContext $context): int
    {
        // Platform admins belong to no organization: never inherit one.
        $context->forget();

        $email = Str::lower((string) ($this->option('email') ?: config('saas.platform_admin.email') ?: $this->ask('Super admin e-mail')));
        $name = (string) ($this->option('name') ?: config('saas.platform_admin.name') ?: 'Platform Admin');
        $password = (string) (config('saas.platform_admin.password') ?: $this->secret('Password (min 10 characters, letters and numbers)'));

        $validator = Validator::make(compact('email', 'name', 'password'), [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', Password::min(10)->letters()->numbers()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::acrossTenants()->where('email', $email)->first();
        if ($user && $user->tenant_id !== null) {
            $this->error('That e-mail belongs to a hotel staff account. Use a different e-mail for the platform admin.');

            return self::FAILURE;
        }

        $user ??= new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'platform',
            'tenant_id' => null,
            'platform_role' => EnsurePlatformAdmin::ROLE,
            'failed_login_attempts' => 0,
            'account_locked_until' => null,
        ])->save();

        $this->info(($user->wasRecentlyCreated ? 'Created' : 'Updated')." platform super admin {$email}. Sign in at ".route('login').'.');
        if (config('saas.platform_admin.password')) {
            $this->warn('Remove PLATFORM_ADMIN_PASSWORD from .env now that it is saved.');
        }

        return self::SUCCESS;
    }
}
