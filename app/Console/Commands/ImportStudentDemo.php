<?php

namespace App\Console\Commands;

use App\Services\StudentDemoImport;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Throwable;

class ImportStudentDemo extends Command
{
    private const PROJECT = 'zpkfsaamwfynjplgtpqb';

    private const HOST = 'aws-1-ap-northeast-1.pooler.supabase.com';

    protected $signature = 'budgetbite:import-student-demo
        {--preview : Show the target and planned records without connecting}';

    protected $description = 'Import the fictional student catalog into the approved BudgetBite Supabase project';

    public function handle(StudentDemoImport $import): int
    {
        try {
            $connection = DB::connection();
            $config = $connection->getConfig();
            $configured = config('database.connections.'.$connection->getName(), []);
        } catch (Throwable) {
            $this->error('Laravel could not resolve the database configuration.');

            return self::FAILURE;
        }

        if ($connection->getDriverName() !== 'pgsql'
            || isset($configured['read']) || isset($configured['write'])
            || getenv('PGHOSTADDR')
            || ($config['host'] ?? null) !== self::HOST
            || (string) ($config['port'] ?? '') !== '5432'
            || $connection->getDatabaseName() !== 'postgres'
            || ($config['username'] ?? null) !== 'postgres.'.self::PROJECT
            || ! in_array($config['sslmode'] ?? null, ['require', 'verify-ca', 'verify-full'], true)) {
            $this->error('The configured connection does not match the approved BudgetBite Supabase endpoint and TLS settings.');

            return self::FAILURE;
        }

        try {
            $catalog = $import->catalog();
        } catch (Throwable) {
            $this->error('The demo catalog does not match the approved structure.');

            return self::FAILURE;
        }

        $this->info('Supabase project '.self::PROJECT);
        $this->line('Database postgres, schema public, endpoint '.self::HOST.':5432');
        $this->line('The following records are candidates for creation. Existing records will be checked during the import.');
        $this->line('Categories: '.implode(', ', StudentDemoImport::CATEGORIES));
        $this->line('Administrator: '.StudentDemoImport::ADMIN_EMAIL);
        $freshHours = count($catalog) * count(StudentDemoImport::DEFAULT_DAYS);
        $this->line('New stall hours: Monday through Saturday, '.substr(StudentDemoImport::OPENS_AT, 0, 5)
            .' to '.substr(StudentDemoImport::CLOSES_AT, 0, 5)." Asia/Manila ({$freshHours} records for a fresh import).");
        $this->line('Sunday has no default hours. Existing hours are preserved, and a missing Saturday follows Friday.');
        foreach ($catalog as $stall) {
            $this->newLine();
            $this->info($stall['name']);
            $this->line('Assigned vendor: '.$stall['vendor_email']);
            $this->table(['Listing', 'Category', 'PHP', 'Availability', 'Description'], array_map(
                fn (array $item) => [$item['name'], $item['category'], $item['price'], $item['availability_status'], $item['description']],
                $stall['items'],
            ));
        }

        if ($this->option('preview')) {
            return self::SUCCESS;
        }

        if (PHP_SAPI !== 'cli' || ! $this->input->isInteractive()
            || ! ($this->output->getOutput() instanceof ConsoleOutputInterface)
            || ! stream_isatty(STDIN) || ! stream_isatty(STDOUT)) {
            $this->error('Run the import directly in an interactive terminal to confirm and receive new passwords.');

            return self::FAILURE;
        }

        if ($this->ask('Type the Supabase project reference to authorize the import') !== self::PROJECT) {
            $this->info('Import cancelled.');

            return self::FAILURE;
        }

        try {
            $target = $connection->selectOne(
                'select current_database() as database_name, current_schema() as schema_name, current_user as role_name',
                [],
                false,
            );
            if ($target->database_name !== 'postgres' || $target->schema_name !== 'public' || $target->role_name !== 'postgres') {
                $this->error('PostgreSQL returned an unexpected database, schema, or role.');

                return self::FAILURE;
            }

            $passwords = $import->run($connection, $catalog);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('The import could not be verified as committed. Check the database connection, schema, and permissions before retrying.');

            return self::FAILURE;
        }

        $this->info('Demo catalog import committed.');
        if ($passwords !== []) {
            $this->warn('Save these temporary passwords securely. They are displayed once, for newly created accounts only.');
            foreach ($passwords as $email => $password) {
                $this->line($email.'  '.$password);
            }
        }

        return self::SUCCESS;
    }
}
