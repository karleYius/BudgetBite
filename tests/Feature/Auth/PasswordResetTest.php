<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use UsesAuthenticationDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            foreach (['12345678', '23456789', '12345678!', 'abcdefgh', 'abcdefg ', 'Ab!1234', str_repeat('é', 36).'!'] as $weakPassword) {
                $this->postJson('/reset-password', [
                    'token' => $notification->token,
                    'email' => $user->email,
                    'password' => $weakPassword,
                    'password_confirmation' => $weakPassword,
                ])->assertUnprocessable()->assertJsonValidationErrors('password');
            }

            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'Fern!Sky',
                'password_confirmation' => 'Fern!Sky',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            $this->postJson('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'Birch!Sky',
                'password_confirmation' => 'Birch!Sky',
            ])->assertUnprocessable()->assertJsonValidationErrors('email');

            return true;
        });
    }

    public function test_expired_setup_link_cannot_change_the_password(): void
    {
        Notification::fake();
        $vendor = User::factory()->create(['email_verified_at' => null]);
        $hash = $vendor->password;
        $this->post('/forgot-password', ['email' => $vendor->email]);
        $notification = Notification::sent($vendor, ResetPassword::class)->sole();

        $this->travel(61)->minutes();
        $this->postJson('/reset-password', [
            'token' => $notification->token,
            'email' => $vendor->email,
            'password' => 'Fern!Sky',
            'password_confirmation' => 'Fern!Sky',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertSame($hash, $vendor->fresh()->password);
        $this->assertNull($vendor->fresh()->email_verified_at);
    }
}
