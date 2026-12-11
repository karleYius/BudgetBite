<?php

namespace App\Auth;

use App\Mail\MailtrapSandboxTransport;
use App\Models\User;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;

use function Illuminate\Support\defer;

class PasswordLinkSender
{
    public const UNAVAILABLE = 'unavailable';

    public function deferVendorSetup(User $vendor): void
    {
        $email = $vendor->email;
        $id = $vendor->id;

        defer(fn () => $this->send($email, $id));
    }

    public function send(string $email, ?int $approvedVendorId = null): string
    {
        $mailer = config('mail.default');
        $config = config('mail.mailers.'.$mailer, []);
        $transport = $config['transport'] ?? null;

        // Composite mailers can fall back to logging the full message.
        if (! in_array($transport, ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun', MailtrapSandboxTransport::NAME], true)
            && ! ($transport === 'array' && app()->environment('testing'))) {
            return self::UNAVAILABLE;
        }

        if ($transport === MailtrapSandboxTransport::NAME && ! MailtrapSandboxTransport::isConfigured($config)) {
            Log::warning('Mailtrap Sandbox configuration is incomplete or invalid.');

            return self::UNAVAILABLE;
        }

        $broker = Password::broker();
        $connection = (new User)->getConnection();
        $delivery = $connection->transaction(function () use ($broker, $email, $approvedVendorId): array|string {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($user === null || ! $user->canAuthenticate() || ($approvedVendorId !== null && (
                $user->id !== $approvedVendorId || $user->role !== 'vendor'
                || $user->email_verified_at !== null
            ))) {
                return Password::INVALID_USER;
            }

            if ($broker->getRepository()->recentlyCreatedToken($user)) {
                return Password::RESET_THROTTLED;
            }

            return [$user, $broker->createToken($user)];
        });

        if (is_string($delivery)) {
            return $delivery;
        }

        [$user, $token] = $delivery;

        try {
            $user->sendPasswordResetNotification($token);
        } catch (Throwable) {
            // Transport errors may include message contents. Keep tokens out of logs.
            Log::warning('Password link delivery failed.');

            return self::UNAVAILABLE;
        }

        event(new PasswordResetLinkSent($user));

        return Password::RESET_LINK_SENT;
    }
}
