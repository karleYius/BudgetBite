<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\VendorRegistrationRequest;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class VendorApplicationReviewTest extends TestCase
{
    use UsesAuthenticationDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_guests_and_vendors_are_blocked_from_review_pages_and_actions(): void
    {
        $application = $this->application();
        $index = route('admin.vendor-applications.index');

        $this->get($index)->assertRedirect(route('login'));

        foreach (['approve', 'reject', 'resend'] as $action) {
            $this->post($this->actionUrl($action, $application))->assertRedirect(route('login'));
        }

        $this->actingAs($this->staff('vendor'));
        $this->get($index)->assertForbidden();

        foreach (['approve', 'reject', 'resend'] as $action) {
            $this->post($this->actionUrl($action, $application))->assertForbidden();
            $this->post(route('admin.vendor-applications.'.$action, ['application' => 999]))->assertForbidden();
        }

        $this->assertSame('pending', $application->refresh()->status);
    }

    public function test_administrator_can_view_applications_by_status(): void
    {
        $pending = $this->application();
        $administrator = $this->staff();
        $rejected = $this->application('previous@example.com');
        $rejected->forceFill([
            'status' => 'rejected',
            'reviewed_by_user_id' => $administrator->id,
            'reviewed_at' => now(),
        ])->save();

        $route = 'admin.vendor-applications.index';
        $this->actingAs($administrator)->get(route($route))
            ->assertInertia(fn (Assert $page) => $page->component('Admin/VendorApplications')
                ->where('status', 'pending')->has('applications.data', 1)
                ->where('applications.data.0.id', $pending->id)
                ->where('applications.data.0.details', $pending->details)
                ->where('applications.data.0.can_resend', false));

        $this->get(route($route, ['status' => 'rejected']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('status', 'rejected')->has('applications.data', 1)
                ->where('applications.data.0.id', $rejected->id));
    }

    public function test_approval_creates_one_vendor_and_sends_password_link_after_commit(): void
    {
        $administrator = $this->staff();
        $application = $this->application();
        Event::listen(TransactionCommitted::class, function (): void {
            Notification::assertNothingSent();
        });

        $this->actingAs($administrator)->post($this->actionUrl('approve', $application))
            ->assertRedirect(route('admin.vendor-applications.index', ['status' => 'approved']));

        $application->refresh();
        $vendor = $application->approvedVendor;
        $this->assertSame('approved', $application->status);
        $this->assertSame($administrator->id, $application->reviewed_by_user_id);
        $this->assertNotNull($application->reviewed_at);
        $this->assertSame($application->email, $vendor->email);
        $this->assertSame('vendor', $vendor->role);
        $this->assertDatabaseCount('users', 2);
        $this->assertAuthenticatedAs($administrator);
        $this->assertNotEmpty($this->setupToken($vendor));
    }

    public function test_rejection_records_the_review_without_creating_a_user(): void
    {
        $administrator = $this->staff();
        $application = $this->application();

        $this->actingAs($administrator)->post($this->actionUrl('reject', $application))->assertRedirect();

        $application->refresh();
        $this->assertSame('rejected', $application->status);
        $this->assertSame($administrator->id, $application->reviewed_by_user_id);
        $this->assertNotNull($application->reviewed_at);
        $this->assertNull($application->approved_vendor_user_id);
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();

        $this->postJson($this->actionUrl('approve', $application))->assertUnprocessable()->assertJsonValidationErrors('application');
        $this->postJson($this->actionUrl('reject', $application))->assertUnprocessable()->assertJsonValidationErrors('application');
    }

    public function test_approval_rejects_an_existing_application_with_a_non_gmail_address(): void
    {
        $administrator = $this->staff();
        $application = $this->application('candidate@example.com');

        $this->actingAs($administrator)->postJson($this->actionUrl('approve', $application))
            ->assertUnprocessable()->assertJsonValidationErrors('application');

        $this->assertSame('pending', $application->refresh()->status);
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }

    public function test_stale_approval_attempt_rechecks_locked_state_and_cannot_create_a_second_vendor(): void
    {
        $administrator = $this->staff();
        $application = $this->application();
        Route::bind('application', fn () => clone $application);

        $this->actingAs($administrator)->post($this->actionUrl('approve', $application))->assertRedirect();
        $this->assertSame('pending', $application->status);
        $this->postJson($this->actionUrl('approve', $application))->assertUnprocessable()->assertJsonValidationErrors('application');
        $this->postJson($this->actionUrl('reject', $application))->assertUnprocessable()->assertJsonValidationErrors('application');

        $this->assertDatabaseCount('users', 2);
        Notification::assertCount(1);
    }

    public function test_existing_email_conflict_preserves_the_account_and_application(): void
    {
        $administrator = $this->staff();
        $existing = $this->staff('vendor', 'candidate@gmail.com');
        $existing->forceFill(['suspended_at' => now()])->save();
        $original = $existing->refresh()->getRawOriginal();
        $application = $this->application();

        $this->actingAs($administrator)->postJson($this->actionUrl('approve', $application))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('application');

        $this->assertSame($original, $existing->fresh()->getRawOriginal());
        $this->assertSame('pending', $application->refresh()->status);
        $this->assertDatabaseCount('users', 2);
        Notification::assertNothingSent();
    }

    public function test_privileged_fields_from_the_browser_are_rejected(): void
    {
        $administrator = $this->staff();
        $application = $this->application();
        $forged = [
            'role' => 'administrator',
            'administrator_id' => $administrator->id + 1,
            'reviewed_by_user_id' => $administrator->id + 1,
            'status' => 'approved',
            'approved_vendor_user_id' => 123,
            'reviewed_at' => now()->toISOString(),
        ];

        $this->actingAs($administrator)->postJson($this->actionUrl('approve', $application), $forged)
            ->assertUnprocessable()->assertJsonValidationErrors(array_keys($forged));
        $this->assertSame('pending', $application->refresh()->status);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_unavailable_mail_preserves_approval_and_resend_can_recover(): void
    {
        $administrator = $this->staff();
        $application = $this->application();
        config(['mail.default' => 'failover']);

        $this->actingAs($administrator)->post($this->actionUrl('approve', $application))
            ->assertSessionHas('vendor_review_feedback', 'Application approved. Password setup email requested. Use Resend setup link if it does not arrive.');

        $vendor = $application->refresh()->approvedVendor;
        $this->assertNotNull($vendor);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Notification::assertNothingSent();

        config(['mail.default' => 'array']);
        $this->post($this->actionUrl('resend', $application))->assertSessionHas('vendor_review_feedback', 'Password setup link sent.');
        $this->assertNotEmpty($this->setupToken($vendor));
        $this->post($this->actionUrl('resend', $application))
            ->assertSessionHas('vendor_review_feedback', 'A setup link was requested recently. Wait before trying again.');
        Notification::assertCount(1);
    }

    public function test_transport_exception_preserves_the_approval_and_can_be_retried(): void
    {
        $administrator = $this->staff();
        $application = $this->application();
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Transport failed'));

        $this->actingAs($administrator)->post($this->actionUrl('approve', $application))
            ->assertSessionHas('vendor_review_feedback', 'Application approved. Password setup email requested. Use Resend setup link if it does not arrive.');

        $vendor = $application->refresh()->approvedVendor;
        $this->assertNotNull($vendor);
        $this->travel(61)->seconds();
        Notification::fake();
        $this->post($this->actionUrl('resend', $application))->assertSessionHas('vendor_review_feedback', 'Password setup link sent.');
        $this->assertNotEmpty($this->setupToken($vendor));
    }

    public function test_password_setup_expires_and_a_successful_token_cannot_be_reused(): void
    {
        $administrator = $this->staff();
        $application = $this->application();
        $this->actingAs($administrator)->post($this->actionUrl('approve', $application))->assertRedirect();
        $vendor = $application->refresh()->approvedVendor;
        $expired = $this->setupToken($vendor);
        $this->assertNotSame($expired, DB::table('password_reset_tokens')->value('token'));

        $this->travel(61)->minutes();
        $this->post($this->actionUrl('resend', $application))->assertRedirect();
        $valid = $this->setupToken($vendor);
        $this->assertNotSame($expired, $valid);
        $this->post(route('logout'))->assertRedirect();

        $payload = [
            'email' => $vendor->email,
            'password' => 'new-vendor-password',
            'password_confirmation' => 'new-vendor-password',
        ];
        $this->postJson(route('password.store'), $payload + ['token' => $expired])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->post(route('password.store'), $payload + ['token' => $valid])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(Hash::check($payload['password'], $vendor->refresh()->password));
        $this->assertNotNull($vendor->email_verified_at);
        $this->assertDatabaseCount('password_reset_tokens', 0);

        $this->postJson(route('password.store'), $payload + ['token' => $valid])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->actingAs($administrator)->postJson($this->actionUrl('resend', $application))
            ->assertUnprocessable()->assertJsonValidationErrors('application');
    }

    public function test_unused_password_token_is_rejected_after_expiry(): void
    {
        $administrator = $this->staff();
        $application = $this->application();
        $this->actingAs($administrator)->post($this->actionUrl('approve', $application))->assertRedirect();
        $vendor = $application->refresh()->approvedVendor;
        $token = $this->setupToken($vendor);
        $this->post(route('logout'))->assertRedirect();

        $this->travel(61)->minutes();
        $this->postJson(route('password.store'), [
            'email' => $vendor->email,
            'token' => $token,
            'password' => 'new-vendor-password',
            'password_confirmation' => 'new-vendor-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertNull($vendor->refresh()->email_verified_at);
    }

    private function staff(string $role = 'administrator', string $email = 'staff@example.com'): User
    {
        $user = new User(['name' => 'Test staff', 'email' => $email, 'password' => 'test-only-password']);
        $user->role = $role;
        $user->save();

        return $user;
    }

    private function application(string $email = 'candidate@gmail.com'): VendorRegistrationRequest
    {
        return VendorRegistrationRequest::create([
            'name' => 'Candidate Vendor',
            'email' => $email,
            'details' => 'Cafeteria stall application.',
        ])->refresh();
    }

    private function actionUrl(string $action, VendorRegistrationRequest $application): string
    {
        return route('admin.vendor-applications.'.$action, $application);
    }

    private function setupToken(User $vendor): string
    {
        $notification = Notification::sent($vendor, ResetPassword::class)->last();
        $this->assertInstanceOf(ResetPassword::class, $notification);
        $this->assertStringStartsWith('https://budgetbite.example/reset-password/', $notification->toMail($vendor)->actionUrl);

        return $notification->token;
    }
}
