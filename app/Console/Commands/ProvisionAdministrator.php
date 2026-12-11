<?php

namespace App\Console\Commands;

use App\Auth\PasswordLinkSender;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProvisionAdministrator extends Command
{
    protected $signature = 'budgetbite:provision-administrator {email : Administrator mailbox} {--name= : Administrator name}';

    protected $description = 'Provision the first BudgetBite administrator and send a password setup link';

    public function handle(PasswordLinkSender $sender): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $name = trim($this->option('name') ?? 'BudgetBite Administrator');
        $validator = Validator::make(compact('email', 'name'), [
            'email' => 'required|string|email|max:255',
            'name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            $this->error('Enter a valid administrator email and name.');

            return self::INVALID;
        }

        $connection = (new User)->getConnection();

        try {
            $result = $connection->transaction(function () use ($connection, $email, $name): ?string {
                // Serialize first-administrator provisioning even when the users table is empty.
                if ($connection->getDriverName() === 'pgsql') {
                    $connection->statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');
                }

                if (User::withTrashed()->where('email', $email)->exists()) {
                    return 'An account already uses that email. No account was changed.';
                }

                if (User::query()->where('role', 'administrator')->exists()) {
                    return 'An administrator already exists. No account was created.';
                }

                $administrator = new User(['name' => $name, 'email' => $email, 'password' => Str::random(48)]);
                $administrator->role = 'administrator';
                $administrator->save();

                return null;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $result = 'An account already uses that email. No account was changed.';
        }

        if ($result !== null) {
            $this->error($result);

            return self::FAILURE;
        }

        if ($sender->send($email) !== Password::RESET_LINK_SENT) {
            $this->warn('Administrator created. Password setup email was not sent. Configure mail and use Forgot password to request a new link.');

            return self::FAILURE;
        }

        $this->info('Administrator created. Password setup link sent to the supplied mailbox.');

        return self::SUCCESS;
    }
}
