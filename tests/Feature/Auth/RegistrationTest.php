<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use UsesAuthenticationDatabase;

    public function test_public_registration_and_self_application_are_unavailable(): void
    {
        $this->get('/')->assertOk();
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Public visitor',
            'email' => 'visitor@example.invalid',
            'role' => 'administrator',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('vendor_registration_requests', 0);
    }

    public function test_only_administrators_can_create_accounts_and_stalls(): void
    {
        $account = ['name' => 'Vendor', 'email' => 'campusvendor@gmail.com'];
        $stall = ['name' => 'Campus Cafe', 'location' => 'Campus'];
        $this->post(route('admin.vendors.store'), $account)->assertRedirect(route('login'));
        $this->post(route('admin.stalls.store'), $stall)->assertRedirect(route('login'));

        $vendor = User::factory()->create();
        $this->actingAs($vendor)->post(route('admin.vendors.store'), $account)->assertForbidden();
        $this->post(route('admin.stalls.store'), $stall)->assertForbidden();
        $this->post('/register', $account)->assertNotFound();
        $this->post('/vendor/stalls/applications', $stall)->assertNotFound();
        $this->get(route('vendor.stalls.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Vendor/Stalls')->where('stall', null)->missing('applications'));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('stalls', 0);
        $this->assertDatabaseCount('stall_registration_requests', 0);
    }

    public function test_administrators_cannot_access_retired_application_routes(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));
        $this->get('/admin/vendor-applications')->assertNotFound();
        foreach (['approve', 'reject', 'resend'] as $action) {
            $this->post('/admin/vendor-applications/1/'.$action)->assertNotFound();
        }
        $this->post('/admin/operations/stall-applications/1')->assertNotFound();
    }
}
