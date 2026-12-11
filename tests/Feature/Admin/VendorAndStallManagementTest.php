<?php

namespace Tests\Feature\Admin;

use App\Models\Stall;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class VendorAndStallManagementTest extends TestCase
{
    use UsesAuthenticationDatabase;

    public function test_only_an_administrator_can_delete_a_stall_without_a_current_assignment(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create(['role' => 'vendor']);
        $stall = Stall::create(['name' => 'Test stall', 'location' => 'Campus']);
        $url = route('admin.stalls.destroy', $stall);

        $this->delete($url)->assertRedirect(route('login'));
        $this->actingAs($vendor)->delete($url)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.stalls.assignments.store', $stall), ['vendor_id' => $vendor->id])
            ->assertSessionHasNoErrors();
        $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('stall');
        $this->assertNotSoftDeleted($stall);

        $assignment = $stall->currentVendorAssignment()->sole();
        $this->post(route('admin.stalls.assignments.end', [$stall->id, $assignment->id]))->assertSessionHasNoErrors();
        $this->delete($url)->assertRedirect(route('admin.stalls.index'));
        $this->assertSoftDeleted($stall);
        $this->assertDatabaseHas('stall_vendor_assignments', ['id' => $assignment->id, 'stall_id' => $stall->id]);
        $this->assertNotSoftDeleted($vendor);
    }

    public function test_administrators_create_vendors_with_password_setup_and_resend(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'administrator']);
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            if ($event->request->routeIs('admin.vendors.store')) {
                Notification::assertNothingSent();
            }
        });
        $this->actingAs($admin)->post(route('admin.vendors.store'), [
            'name' => 'New vendor', 'email' => ' VENDOR@GMAIL.COM ',
        ])->assertRedirect(route('admin.vendors.index'))
            ->assertSessionHas('vendor_review_feedback', 'Vendor created. Password setup email requested. Use Resend setup link if it does not arrive.');

        $vendor = User::query()->where('email', 'vendor@gmail.com')->sole();
        $this->assertSame('vendor', $vendor->role);
        $this->assertNull($vendor->email_verified_at);
        Notification::assertSentTo($vendor, ResetPassword::class);
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseCount('vendor_registration_requests', 0);

        $this->get(route('admin.vendors.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Vendors')->has('vendors.data', 1)->missing('vendors.data.0.password'));

        $this->post(route('admin.vendors.resend', $vendor))
            ->assertSessionHas('vendor_review_feedback', 'A setup link was requested recently. Wait before trying again.');
        $this->travel(61)->seconds();
        $this->post(route('admin.vendors.resend', $vendor))->assertSessionHas('vendor_review_feedback', 'Password setup link sent.');
        $token = Notification::sent($vendor, ResetPassword::class)->last()->token;
        $this->post(route('logout'));
        $this->post(route('password.store'), [
            'email' => $vendor->email, 'token' => $token,
            'password' => 'test-only-new-password', 'password_confirmation' => 'test-only-new-password',
        ])->assertRedirect(route('login'));
        $this->assertNotNull($vendor->refresh()->email_verified_at);
        $this->actingAs($admin)->post(route('admin.vendors.resend', $vendor))->assertUnprocessable();
    }

    public function test_vendor_creation_rejects_forged_roles_and_existing_email(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'administrator', 'email' => 'admin@gmail.com']);
        $this->actingAs($admin)->postJson(route('admin.vendors.store'), [
            'name' => 'Forged', 'email' => 'forged@gmail.com', 'role' => 'administrator',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson(route('admin.vendors.store'), [
            'name' => 'Duplicate', 'email' => strtoupper($admin->email),
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }

    public function test_vendor_creation_rejects_non_gmail_addresses_and_lookalike_domains(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'administrator']);

        foreach (['vendor@example.com', 'vendor@gmail.com.example.com', 'vendor@notgmail.com', '@gmail.com'] as $email) {
            $this->actingAs($admin)->postJson(route('admin.vendors.store'), ['name' => 'Vendor', 'email' => $email])
                ->assertUnprocessable()->assertJsonValidationErrors('email');
        }

        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }

    public function test_administrator_creates_edits_and_deactivates_stalls_and_preserves_assignment_history(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create();
        $this->actingAs($admin)->post(route('admin.stalls.store'), [
            'name' => 'North stall', 'location' => 'Main hall',
        ])->assertRedirect();
        $stall = Stall::query()->sole();
        $this->get(route('admin.stalls.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Stalls')->has('stalls.data', 1));

        $this->assign($stall, $vendor)->assertRedirect();
        $this->postJson(route('admin.stalls.assignments.store', $stall), ['vendor_id' => $vendor->id])
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        $assignment = $stall->vendorAssignments()->sole();
        $this->assertSame($admin->id, $assignment->assigned_by_user_id);

        $otherStall = Stall::create(['name' => 'South stall', 'location' => 'Main hall']);
        $this->post(route('admin.stalls.assignments.end', [$otherStall->id, $assignment->id]))->assertNotFound();
        $this->post(route('admin.stalls.assignments.end', [$stall->id, $assignment->id]))->assertRedirect();
        $assignment->refresh();
        $this->assertSame($admin->id, $assignment->ended_by_user_id);
        $this->assertNotNull($assignment->ended_at);

        $this->actingAs($vendor)->get(route('vendor.stalls.show', $stall))->assertForbidden();
        $this->actingAs($admin);
        $this->assign($stall, $vendor)->assertRedirect();
        $this->assertSame(2, $stall->vendorAssignments()->count());
        $this->patch(route('admin.stalls.update', $stall), [
            'name' => 'Renamed stall', 'location' => 'Annex', 'is_active' => false,
        ])->assertRedirect();
        $this->assertDatabaseHas('stalls', ['id' => $stall->id, 'name' => 'Renamed stall', 'location' => 'Annex', 'is_active' => false]);
        $this->actingAs($vendor)->get(route('vendor.stalls.show', $stall))->assertForbidden();
    }

    public function test_conflicting_assignments_are_rejected_and_suspended_vendors_hold_their_stall_until_replaced(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create();
        $replacement = User::factory()->create();
        $first = Stall::create(['name' => 'A stall', 'location' => 'Main']);
        $second = Stall::create(['name' => 'B stall', 'location' => 'Main']);
        $this->actingAs($admin);
        $this->assign($first, $vendor)->assertRedirect();
        $assignment = $first->currentVendorAssignment()->sole();
        $this->postJson(route('admin.stalls.assignments.store', $second), ['vendor_id' => $vendor->id])
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        $this->postJson(route('admin.stalls.assignments.store', $first), ['vendor_id' => $replacement->id])
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        $this->assertDatabaseCount('stall_vendor_assignments', 1);
        $this->get(route('admin.stalls.index'))->assertInertia(fn (Assert $page) => $page
            ->where('stalls.data.0.current_vendor_assignment.vendor_user_id', $vendor->id)
            ->has('vendors', 1)->where('vendors.0.id', $replacement->id));
        $this->get(route('vendor.stalls.index'))->assertForbidden();

        $this->actingAs($replacement)->get(route('vendor.stalls.index'))
            ->assertInertia(fn (Assert $page) => $page->where('stall', null));
        $this->actingAs($vendor)->get(route('vendor.stalls.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Vendor/Stalls')
                ->where('stall.id', $first->id));
        $this->get(route('vendor.stalls.show', $second))->assertForbidden();
        $this->post(route('admin.vendors.store'))->assertForbidden();
        $this->post(route('admin.stalls.assignments.store', $first), ['vendor_id' => $vendor->id])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.vendors.suspend', $vendor))->assertRedirect();
        $this->actingAs($vendor->refresh())->get(route('vendor.stalls.index'))->assertRedirect(route('login'));
        $this->actingAs($admin)->postJson(route('admin.stalls.assignments.store', $first), ['vendor_id' => $replacement->id])
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        $this->assertNull($assignment->refresh()->ended_at);

        $this->post(route('admin.stalls.assignments.end', [$first->id, $assignment->id]))->assertRedirect();
        $this->assign($first, $replacement)->assertRedirect();
        $this->assertSame($admin->id, $assignment->refresh()->ended_by_user_id);
        $this->assertNotNull($assignment->ended_at);
        $this->assertSame(2, $first->vendorAssignments()->count());
        $this->assertSame($replacement->id, $first->currentVendorAssignment()->sole()->vendor_user_id);
        $this->actingAs($replacement)->get(route('vendor.stalls.show', $first))->assertOk();
    }

    public function test_last_active_administrator_cannot_delete_their_account(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        User::factory()->create(['role' => 'administrator', 'suspended_at' => now()]);

        $this->actingAs($admin)->deleteJson(route('profile.destroy'), ['password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertNotNull($admin->fresh());
        $this->assertAuthenticatedAs($admin);
    }

    private function assign(Stall $stall, User $vendor): TestResponse
    {
        return $this->post(route('admin.stalls.assignments.store', $stall), ['vendor_id' => $vendor->id]);
    }
}
