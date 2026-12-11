<?php

namespace Tests\Feature\Auth;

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
}
