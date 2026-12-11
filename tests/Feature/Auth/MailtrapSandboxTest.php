<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class MailtrapSandboxTest extends TestCase
{
    use UsesAuthenticationDatabase;

    private const ENDPOINT = 'https://sandbox.api.mailtrap.io/api/send/12345';

    private const EU_ENDPOINT = 'https://sandbox.api.eu.mailtrap.io/api/send';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.default' => 'mailtrap_sandbox',
            'mail.mailers.mailtrap_sandbox.token' => 'fake-sandbox-token',
            'mail.mailers.mailtrap_sandbox.inbox_id' => '12345',
            'mail.mailers.mailtrap_sandbox.endpoint' => 'https://sandbox.api.mailtrap.io/api/send',
            'mail.from.address' => 'staff@example.test',
            'mail.from.name' => 'BudgetBite',
        ]);
        Http::preventStrayRequests();
    }

    public function test_administrator_creates_a_vendor_and_setup_email_arrives_in_the_configured_sandbox(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['success' => true, 'message_ids' => ['fake-message']])]);
        Event::fake([PasswordResetLinkSent::class]);
        $administrator = User::factory()->create(['role' => 'administrator']);

        $this->actingAs($administrator)->post(route('admin.vendors.store'), [
            'name' => 'Vendor', 'email' => 'campusvendor@gmail.com',
        ])->assertRedirect(route('admin.vendors.index'));

        $this->assertSandboxMessage('campusvendor@gmail.com');
        Event::assertDispatchedTimes(PasswordResetLinkSent::class, 1);
    }

    public function test_forgot_password_sends_the_existing_notification_to_the_sandbox(): void
    {
        config(['mail.mailers.mailtrap_sandbox.endpoint' => self::EU_ENDPOINT]);
        Http::fake([self::EU_ENDPOINT.'/12345' => Http::response(['success' => true, 'message_ids' => ['fake-message']])]);
        $staff = User::factory()->create(['email' => 'staff@example.test']);

        $this->post(route('password.email'), ['email' => $staff->email])->assertRedirect();

        $this->assertSandboxMessage($staff->email, self::EU_ENDPOINT.'/12345');
    }

    #[DataProvider('sandboxFailures')]
    public function test_rejected_or_timed_out_requests_do_not_report_success_or_retry(string $failure): void
    {
        Event::fake([PasswordResetLinkSent::class]);
        Log::spy();
        $attempts = 0;
        Http::fake([self::ENDPOINT => function (Request $request) use ($failure, &$attempts) {
            $attempts++;

            return match ($failure) {
                'http' => Http::response(['errors' => ['private error response']], 401),
                'rejected' => Http::response(['success' => false]),
                'timeout' => Http::failedConnection('private connection details')($request),
            };
        }]);
        $administrator = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create(['email_verified_at' => null]);

        $this->actingAs($administrator)->post(route('admin.vendors.resend', $vendor))
            ->assertSessionHas('vendor_review_feedback', 'The setup link could not be sent.');

        Event::assertNotDispatched(PasswordResetLinkSent::class);
        $this->assertSame(1, $attempts);
        Log::shouldHaveReceived('warning')->with(
            'Mailtrap Sandbox delivery failed.',
            [
                'reason' => $failure === 'timeout' ? 'connection failed or timed out' : 'API did not accept the message',
                'http_status' => match ($failure) {
                    'http' => 401,
                    'rejected' => 200,
                    'timeout' => null,
                },
            ],
        )->once();
    }

    public static function sandboxFailures(): array
    {
        return [['http'], ['rejected'], ['timeout']];
    }

    #[DataProvider('invalidSandboxConfiguration')]
    public function test_invalid_configuration_does_not_block_account_creation_or_make_an_http_request(string $key, ?string $value): void
    {
        config(['mail.mailers.mailtrap_sandbox.'.$key => $value]);
        Event::fake([PasswordResetLinkSent::class]);
        Http::fake([]);
        $administrator = User::factory()->create(['role' => 'administrator']);

        $this->actingAs($administrator)->post(route('admin.vendors.store'), [
            'name' => 'Vendor', 'email' => 'campusvendor@gmail.com',
        ])->assertRedirect(route('admin.vendors.index'));

        $this->assertDatabaseHas('users', ['email' => 'campusvendor@gmail.com', 'role' => 'vendor']);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Http::assertNothingSent();
        Event::assertNotDispatched(PasswordResetLinkSent::class);
    }

    public static function invalidSandboxConfiguration(): array
    {
        return [['inbox_id', null], ['token', null], ['endpoint', 'https://send.api.mailtrap.io/api/send']];
    }

    private function assertSandboxMessage(string $recipient, string $endpoint = self::ENDPOINT): void
    {
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === $endpoint
            && $request->hasHeader('Authorization', 'Bearer fake-sandbox-token')
            && $request->hasHeader('Content-Type', 'application/json')
            && $request['from'] === ['email' => 'staff@example.test', 'name' => 'BudgetBite']
            && array_column($request['to'], 'email') === [$recipient]
            && $request['subject'] === 'Reset your password'
            && str_contains($request['html'], 'Reset Password')
            && str_contains($request['text'], 'https://budgetbite.example/reset-password/')
            && str_contains($request['text'], rawurlencode($recipient)));
    }
}
