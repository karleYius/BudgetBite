<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class AdministratorProvisioningTest extends TestCase
{
    use UsesAuthenticationDatabase;

    public function test_operator_command_creates_one_administrator_and_delivers_a_hashed_setup_token_after_commit(): void
    {
        Notification::fake();
        Log::spy();

        $exit = Artisan::call('budgetbite:provision-administrator', [
            'email' => '  Operator@Example.com  ',
            '--name' => 'Project Operator',
        ]);

        $this->assertSame(0, $exit);
        $output = Artisan::output();
        $admin = User::query()->sole();
        $this->assertSame('administrator', $admin->role);
        $this->assertSame('operator@example.com', $admin->email);
        $this->assertNotNull(password_get_info($admin->password)['algo']);
        $this->assertFalse(Hash::check('password', $admin->password));
        $this->assertNull($admin->email_verified_at);
        $this->assertGuest();

        Notification::assertSentTo($admin, ResetPassword::class);
        $notification = Notification::sent($admin, ResetPassword::class)->sole();
        $this->assertTrue(Hash::check($notification->token, DB::table('password_reset_tokens')->value('token')));
        $this->assertStringNotContainsString($notification->token, $output);
        $this->assertStringNotContainsString($admin->password, $output);
        $this->assertStringNotContainsString($admin->email, $output);
        Log::shouldNotHaveReceived('warning');

        $this->artisan('budgetbite:provision-administrator', ['email' => $admin->email])->assertFailed();
        $this->artisan('budgetbite:provision-administrator', ['email' => 'another@example.com'])->assertFailed();
        $this->assertDatabaseCount('users', 1);
        Notification::assertCount(1);
    }

    public function test_command_rejects_invalid_input_and_existing_email_without_changing_the_vendor(): void
    {
        Notification::fake();
        $vendor = User::factory()->create(['email' => 'vendor@example.com'])->refresh();
        $before = $vendor->getRawOriginal();

        $this->artisan('budgetbite:provision-administrator', ['email' => 'invalid'])->assertExitCode(2);
        $this->artisan('budgetbite:provision-administrator', ['email' => ' VENDOR@EXAMPLE.COM '])->assertFailed();

        $this->assertSame($before, $vendor->refresh()->getRawOriginal());
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }

    public function test_unavailable_email_preserves_the_account_for_password_reset_recovery(): void
    {
        Notification::fake();
        config(['mail.default' => 'log']);

        $this->artisan('budgetbite:provision-administrator', ['email' => 'operator@example.com'])
            ->expectsOutput('Administrator created. Password setup email was not sent. Configure mail and use Forgot password to request a new link.')
            ->assertFailed();

        $this->assertDatabaseHas('users', ['email' => 'operator@example.com', 'role' => 'administrator']);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Notification::assertNothingSent();
    }
}
