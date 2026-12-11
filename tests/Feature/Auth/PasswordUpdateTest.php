<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use UsesAuthenticationDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/profile');
    }

    public function test_profile_cannot_replace_a_password_with_digits_only_or_without_a_symbol(): void
    {
        $user = User::factory()->create();
        $hash = $user->password;

        foreach (['23456789', 'letters123', 'letters and spaces'] as $password) {
            $this->actingAs($user)->putJson('/password', [
                'current_password' => 'password',
                'password' => $password,
                'password_confirmation' => $password,
            ])->assertUnprocessable()->assertJsonValidationErrors('password');
        }

        $this->assertSame($hash, $user->fresh()->password);
    }
}
