<?php

namespace App\Providers;

use App\Mail\MailtrapSandboxTransport;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend(MailtrapSandboxTransport::NAME, fn (array $config) => new MailtrapSandboxTransport($config));

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);

        Password::defaults(fn () => Password::min(8)->letters()->rules([
            static function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value)) {
                    return;
                }

                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Use a password of no more than 72 bytes without null characters.');
                }

                if (! preg_match('/[\p{P}\p{S}]/u', $value)) {
                    $fail('Include at least one special character, such as !, @, or #.');
                }
            },
        ]));

        ResetPassword::createUrlUsing(fn ($user, string $token): string => rtrim(config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], absolute: false));
    }
}
