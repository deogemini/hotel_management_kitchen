<?php

namespace Tests\Feature;

use App\Models\Lodge;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Hotels register themselves; a platform super admin approves, rejects,
 * edits and suspends them. Hotel staff can't open the super-admin area.
 */
class HotelOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'hotel_name' => 'Mikumi Gate Lodge',
            'region' => 'Morogoro',
            'city' => 'Mikumi',
            'address' => 'Tanzam Highway',
            'plan' => 'starter',
            'owner_name' => 'Asha Mohamed',
            'email' => 'Asha@MikumiGate.example',
            'phone' => '0754 111 222',
            'password' => 'safari2026',
            'password_confirmation' => 'safari2026',
            'accept' => '1',
        ], $overrides);
    }

    private function superAdmin(): User
    {
        $this->artisan('platform:admin', ['--email' => 'root@hoteltanzania.example', '--name' => 'Root'])
            ->expectsQuestion('Password (min 10 characters, letters and numbers)', 'platform2026x')
            ->assertSuccessful();

        return User::acrossTenants()->where('email', 'root@hoteltanzania.example')->sole();
    }

    public function test_hotel_registers_itself_as_a_pending_organization(): void
    {
        $this->get(route('platform.register', ['plan' => 'enterprise']))->assertOk()
            ->assertSee('Register your hotel')->assertSee('Morogoro');

        $this->post(route('platform.register.store'), $this->registration())
            ->assertRedirect(route('platform.register.thanks'));
        $this->followingRedirects()->get(route('platform.register.thanks'))->assertOk()->assertSee('waiting for review');
        $this->get(route('platform.register'))->assertDontSee('@if')->assertDontSee('@endif');

        $tenant = Tenant::where('name', 'Mikumi Gate Lodge')->sole();
        $this->assertSame(Tenant::STATUS_PENDING, $tenant->status);
        $this->assertSame('mikumi-gate-lodge', $tenant->slug);
        $this->assertSame(['Morogoro', 'starter', 'asha@mikumigate.example'], [$tenant->region, $tenant->plan, $tenant->email]);

        $owner = User::acrossTenants()->where('email', 'asha@mikumigate.example')->sole();
        $this->assertSame($tenant->id, $owner->tenant_id);
        $this->assertTrue(Hash::check('safari2026', $owner->password));
        $this->assertSame('Owner', $owner->roleRecord()->withoutGlobalScopes()->first()->name);
        $this->assertSame(3, Role::acrossTenants()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, Lodge::acrossTenants()->where('tenant_id', $tenant->id)->count());

        // Not public, and its owner can't work until approved.
        $this->get(route('platform.hotels'))->assertDontSee('Mikumi Gate Lodge');
        $this->get('/hotels/mikumi-gate-lodge')->assertNotFound();
        $this->actingAs($owner)->get(route('dashboard'))->assertForbidden()->assertSee('waiting for approval');
    }

    public function test_registration_rejects_existing_logins_and_ignores_bots(): void
    {
        $this->post(route('platform.register.store'), $this->registration());

        $this->post(route('platform.register.store'), $this->registration(['hotel_name' => 'Copy Hotel']))
            ->assertSessionHasErrors(['email', 'phone']);
        $this->post(route('platform.register.store'), $this->registration(['hotel_name' => 'Bot Hotel', 'email' => 'bot@example.com', 'phone' => '0700 000 001', 'website' => 'spam']))
            ->assertRedirect(route('platform.register.thanks'));
        $this->post(route('platform.register.store'), $this->registration(['hotel_name' => 'Bad', 'region' => 'Atlantis', 'email' => 'x@example.com', 'phone' => '0700 000 002']))
            ->assertSessionHasErrors('region');

        $this->assertSame(1, Tenant::where('status', Tenant::STATUS_PENDING)->count());
    }

    public function test_only_platform_super_admins_open_the_admin_area(): void
    {
        $this->get(route('platform.admin.index'))->assertRedirect(route('login'));

        $this->post(route('platform.register.store'), $this->registration());
        $owner = User::acrossTenants()->where('email', 'asha@mikumigate.example')->sole();
        $this->actingAs($owner)->get(route('platform.admin.index'))->assertForbidden();

        $admin = $this->superAdmin();
        $this->assertNull($admin->tenant_id);
        $this->assertTrue($admin->isPlatformStaff());

        auth()->logout();
        $this->post(route('login'), ['login' => 'root@hoteltanzania.example', 'password' => 'platform2026x'])
            ->assertRedirect(route('platform.admin.index', absolute: false));
        $this->get(route('platform.admin.index'))->assertOk()
            ->assertSee('Mikumi Gate Lodge')->assertSee('Waiting for approval');
    }

    public function test_platform_admin_command_never_takes_over_a_hotel_account(): void
    {
        $this->post(route('platform.register.store'), $this->registration());

        $this->artisan('platform:admin', ['--email' => 'asha@mikumigate.example'])
            ->expectsQuestion('Password (min 10 characters, letters and numbers)', 'platform2026x')
            ->assertFailed();
        $this->artisan('platform:admin', ['--email' => 'weak@example.com'])
            ->expectsQuestion('Password (min 10 characters, letters and numbers)', 'short')
            ->assertFailed();

        $this->assertNull(User::acrossTenants()->where('email', 'asha@mikumigate.example')->value('platform_role'));
        $this->assertFalse(User::acrossTenants()->where('email', 'weak@example.com')->exists());
    }

    public function test_super_admin_approves_edits_suspends_and_reactivates_a_hotel(): void
    {
        $this->post(route('platform.register.store'), $this->registration());
        $tenant = Tenant::where('slug', 'mikumi-gate-lodge')->sole();
        $this->actingAs($this->superAdmin());

        $this->get(route('platform.admin.hotels.edit', $tenant))->assertOk()
            ->assertSee('asha@mikumigate.example')->assertDontSee('safari2026');

        $this->post(route('platform.admin.hotels.approve', $tenant), ['note' => 'Checked by phone'])->assertSessionHasNoErrors();
        $tenant->refresh();
        $this->assertSame(Tenant::STATUS_TRIAL, $tenant->status);
        $this->assertSame(14, (int) round(now()->diffInDays($tenant->trial_ends_at)));
        $this->assertNotNull($tenant->approved_at);
        $this->get(route('platform.hotels'))->assertSee('Mikumi Gate Lodge');

        $this->put(route('platform.admin.hotels.update', $tenant), [
            'name' => 'Mikumi Gate Safari Lodge', 'email' => 'info@mikumigate.example', 'phone' => '0754 111 333',
            'region' => 'Morogoro', 'address' => 'Mikumi town', 'plan' => 'professional',
        ])->assertRedirect(route('platform.admin.hotels.edit', $tenant));
        $tenant->refresh();
        $this->assertSame(['Mikumi Gate Safari Lodge', 'professional', 'mikumi-gate-lodge'], [$tenant->name, $tenant->plan, $tenant->slug]);

        $this->post(route('platform.admin.hotels.suspend', $tenant), ['note' => 'Unpaid'])->assertSessionHasNoErrors();
        $this->assertSame(Tenant::STATUS_SUSPENDED, $tenant->refresh()->status);
        $this->get(route('platform.hotels'))->assertDontSee('Mikumi Gate Safari Lodge');
        $this->assertSame(1, User::acrossTenants()->where('tenant_id', $tenant->id)->count(), 'suspending deletes nothing');

        $this->post(route('platform.admin.hotels.reactivate', $tenant))->assertSessionHasNoErrors();
        $this->assertSame(Tenant::STATUS_TRIAL, $tenant->refresh()->status);

        $owner = User::acrossTenants()->where('email', 'asha@mikumigate.example')->sole();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk();
    }

    public function test_super_admin_rejects_a_registration_without_deleting_it(): void
    {
        $this->post(route('platform.register.store'), $this->registration());
        $tenant = Tenant::where('slug', 'mikumi-gate-lodge')->sole();
        $this->actingAs($this->superAdmin());

        $this->post(route('platform.admin.hotels.reject', $tenant), ['note' => 'Duplicate'])->assertSessionHasNoErrors();

        $tenant->refresh();
        $this->assertSame([Tenant::STATUS_CANCELLED, 'Duplicate'], [$tenant->status, $tenant->review_note]);
        $this->assertNotNull($tenant->rejected_at);
        $this->assertSame(1, User::acrossTenants()->where('tenant_id', $tenant->id)->count());

        // A rejected request can't be rejected again, but can still be approved.
        $this->post(route('platform.admin.hotels.reject', $tenant))->assertStatus(422);
        $this->post(route('platform.admin.hotels.approve', $tenant))->assertSessionHasNoErrors();
        $this->assertSame(Tenant::STATUS_TRIAL, $tenant->refresh()->status);
    }
}
