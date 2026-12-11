<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureEligibleAccount;
use App\Models\Stall;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class AccountEligibilityTest extends TestCase
{
    use UsesAuthenticationDatabase;

    public function test_suspended_and_unsupported_accounts_cannot_log_in(): void
    {
        $suspended = User::factory()->create(['suspended_at' => now()]);
        $unsupported = User::factory()->create();
        DB::statement('PRAGMA ignore_check_constraints = ON');
        DB::table('users')->where('id', $unsupported->id)->update(['role' => 'unsupported']);
        DB::statement('PRAGMA ignore_check_constraints = OFF');

        foreach ([$suspended, $unsupported] as $user) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
                ->assertSessionHasErrors('email')
                ->assertCookieMissing(Auth::guard()->getRecallerName());
            $this->assertGuest();
        }
    }

    public function test_eligible_accounts_log_in_without_an_extra_email_verification_requirement(): void
    {
        foreach (['vendor', 'administrator'] as $role) {
            $user = User::factory()->unverified()->create(['role' => $role]);

            $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'password'])
                ->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($user);
            $this->get('/dashboard')->assertRedirect(route($role === 'administrator' ? 'admin.operations.index' : 'vendor.stalls.index'));
            $this->get(route('admin.vendor-applications.index'))->assertStatus($role === 'administrator' ? 200 : 403);

            $csrf = session()->token();
            $sessionId = session()->getId();
            $this->post('/logout')->assertRedirect('/');
            $this->assertGuest();
            $this->assertNotSame($csrf, session()->token());
            $this->assertNotSame($sessionId, session()->getId());
        }
    }

    public function test_login_throttle_still_limits_failed_attempts(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', ['email' => $user->email, 'password' => 'invalid'])
                ->assertUnprocessable()
                ->assertJsonPath('errors.email.0', trans('auth.failed'));
        }

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_suspension_and_reactivation_revoke_preexisting_sessions_and_remember_cookies(): void
    {
        $administrator = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create();
        $oldFingerprint = $vendor->sessionFingerprint();
        $guard = Auth::guard('web');
        $loginKey = $guard->getName();
        $cookie = $guard->getRecallerName();
        $recaller = $vendor->id.'|'.$vendor->getRememberToken().'|'.$vendor->password;

        $this->actingAs($administrator)->post(route('admin.vendors.suspend', $vendor))->assertRedirect();
        $this->assertNotNull($vendor->refresh()->suspended_at);

        Auth::forgetGuards();
        $this->withSession([$loginKey => $vendor->id, EnsureEligibleAccount::SESSION_KEY => $oldFingerprint])
            ->get('/profile')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($administrator)->post(route('admin.vendors.reactivate', $vendor))->assertRedirect();
        $this->assertNull($vendor->refresh()->suspended_at);

        Auth::forgetGuards();
        $this->withSession([$loginKey => $vendor->id, EnsureEligibleAccount::SESSION_KEY => $oldFingerprint])
            ->get('/dashboard')->assertRedirect(route('login'));

        Auth::forgetGuards();
        $this->withCookie($cookie, $recaller)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        Auth::forgetGuards();
        $this->post('/login', ['email' => $vendor->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($vendor);
    }

    public function test_remember_me_restores_an_eligible_account_but_rejects_a_suspended_account(): void
    {
        $user = User::factory()->create();
        $cookie = Auth::guard('web')->getRecallerName();
        $recaller = $user->id.'|'.$user->getRememberToken().'|'.$user->password;

        $this->withCookie($cookie, $recaller)->get('/profile')->assertOk();
        $this->assertAuthenticatedAs($user);

        $user->forceFill(['suspended_at' => now()])->save();
        $this->flushSession();
        Auth::forgetGuards();

        $this->get('/profile')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_stall_policy_is_scoped_to_live_assignments_and_eligible_accounts(): void
    {
        $administrator = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create();
        $otherVendor = User::factory()->create();
        $outsider = User::factory()->create();
        $stall = Stall::create(['name' => 'Cafeteria stall', 'location' => 'Main campus']);

        $otherStall = Stall::create(['name' => 'Other stall', 'location' => 'Main campus']);
        DB::table('stall_vendor_assignments')->insert([
            ['stall_id' => $stall->id, 'vendor_user_id' => $vendor->id],
            ['stall_id' => $otherStall->id, 'vendor_user_id' => $otherVendor->id],
        ]);

        $this->assertTrue(Gate::forUser($vendor)->allows('update', $stall));
        $this->assertFalse(Gate::forUser($outsider)->allows('update', $stall));
        $this->assertFalse(Gate::forUser($vendor)->allows('manageAssignments', $stall));
        $this->assertTrue(Gate::forUser($administrator)->allows('manageAssignments', $stall));

        $this->actingAs($vendor)->post(route('admin.vendors.suspend', $otherVendor))->assertForbidden();
        $this->post(route('admin.vendors.reactivate', $otherVendor))->assertForbidden();
        $this->actingAs($administrator)->post(route('admin.vendors.suspend', $administrator))->assertForbidden();
        $this->post(route('admin.vendors.suspend', $vendor))->assertRedirect();

        $this->assertFalse(Gate::forUser($vendor->refresh())->allows('update', $stall));
        $this->assertTrue(Gate::forUser($otherVendor->refresh())->allows('update', $otherStall));

        DB::table('stall_vendor_assignments')->where('vendor_user_id', $otherVendor->id)->update(['ended_at' => now()]);
        $this->assertFalse(Gate::forUser($otherVendor)->allows('update', $otherStall));
    }

    public function test_suspension_preserves_the_account_and_revokes_pending_setup_and_price_authorization(): void
    {
        $administrator = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create();
        DB::table('password_reset_tokens')->insert(['email' => $vendor->email, 'token' => 'fixture-hash', 'created_at' => now()]);
        DB::table('food_price_authorizations')->insert(['vendor_user_id' => $vendor->id, 'expires_at' => now()->addHour()]);
        DB::table('food_price_authorizations')->insert(['vendor_user_id' => $vendor->id, 'expires_at' => now()->addHour(), 'used_at' => now()]);
        $passwordHash = $vendor->password;

        $this->actingAs($administrator)->post(route('admin.vendors.suspend', $vendor))->assertRedirect();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $vendor->email]);
        $this->assertNotNull(DB::table('food_price_authorizations')->whereNull('used_at')->value('revoked_at'));
        $this->assertNull(DB::table('food_price_authorizations')->whereNotNull('used_at')->value('revoked_at'));
        $this->assertSame($passwordHash, $vendor->refresh()->password);

        $this->post(route('admin.vendors.reactivate', $vendor))->assertRedirect();
        $this->assertNull($vendor->refresh()->suspended_at);
        $this->assertNotNull(DB::table('food_price_authorizations')->whereNull('used_at')->value('revoked_at'));
    }
}
