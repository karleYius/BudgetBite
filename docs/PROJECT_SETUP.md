# Project setup

## Framework and authentication

Laravel 13 requires PHP 8.3 or later. This checkout was prepared with PHP 8.5.13 and its PostgreSQL PDO extension using a portable Windows CLI runtime. Laravel Breeze 2.4 added Laravel 13 package compatibility and 2.4.2 fixed a frontend bootstrap import for Laravel 13. The Breeze README describes the older starter-kit lineup. BudgetBite uses the Breeze React/TypeScript and Inertia installer with PHPUnit and the generated Tailwind/Vite configuration. Laravel handles authentication. [Laravel release notes](https://laravel.com/docs/13.x/releases) · [Breeze releases](https://github.com/laravel/breeze/releases)

The development defaults use file-backed sessions and cache, a synchronous queue, and local storage so pages can load while database provisioning is pending. The framework's bundled migration files are present for future setup. For manual installation, follow the README. The stock Laravel `composer setup` command runs migrations and should be deferred.

Breeze generates a React plugin constraint that supports Vite through version 7. BudgetBite uses `@vitejs/plugin-react` 6 and Node 24 types with the Laravel skeleton's Vite 8. Tailwind 3 runs through Breeze's PostCSS configuration. The React entry point omits the legacy bootstrap import because Laravel 13 has no corresponding file.

On the setup machine, the portable runtime can be selected for the current PowerShell session with:

```powershell
$env:Path = "$(Join-Path $env:TEMP 'budgetbite-php-8.5.13');$env:Path"
php -v
php --ri pdo_pgsql
```

Use a supported PHP installation with `pdo_pgsql` if the temporary runtime is cleared.

## Supabase PostgreSQL

Set `DB_CONNECTION=pgsql` and keep `DB_SSLMODE=require` to require an encrypted connection. Take `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` from the Supabase Connect panel and database password. Use the direct connection where IPv6 is available or the session pooler on IPv4-only networks. Copy the username for the selected mode. The transaction pooler has prepared-statement limitations. Keep project secrets in the server-side `.env`. [Supabase database connections](https://supabase.com/docs/guides/database/connecting-to-postgres)

## Supabase Storage

Laravel's existing `s3` disk can use the Supabase Storage S3 endpoint through Flysystem. When image storage is needed, install the adapter with `composer require league/flysystem-aws-s3-v3 "^3.0" --with-all-dependencies`. Set `AWS_ENDPOINT` to the S3 endpoint from Storage settings, `AWS_DEFAULT_REGION` to its region, `AWS_BUCKET` to the bucket name, and `AWS_USE_PATH_STYLE_ENDPOINT=true`. Supply the generated S3 access key ID and secret as `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` on the server. These keys can access the project buckets and must be kept out of frontend variables and code. Keep the default disk local and select Laravel's `s3` disk explicitly when implementing image storage. [Laravel filesystem documentation](https://laravel.com/docs/13.x/filesystem) · [Supabase S3 authentication](https://supabase.com/docs/guides/storage/s3/authentication)

## Staff authentication and provisioning

Students browse as guests. Administrators create vendors at `/admin/vendors` and manage stalls and assignments at `/admin/stalls`. Vendors view their assigned stall at `/vendor/stalls`. Historical applications remain available to administrators at `/admin/vendor-applications`. See [Authentication and account operations](AUTHENTICATION.md) for provisioning, suspension, reactivation and deployment verification.

After the approved database schema and mail settings are in place, an authorized operator provisions the first administrator with `php artisan budgetbite:provision-administrator operator@example.invalid --name="Campus Operator"`. Use the approved mailbox in place of the example address. Account provisioning is a separate operator action.

Approvals are committed before Laravel sends a password setup email. The link opens the existing password reset page and expires after 60 minutes with the current password broker configuration. Setting the password consumes the token and verifies the approved vendor's email. If delivery is unavailable, the application remains approved and an administrator can retry from the Approved tab. The broker imposes a 60-second cooldown between token issuances for the same account.

Set `APP_URL` to the trusted public HTTPS URL and `SESSION_SECURE_COOKIE=true` for deployment. Configure a direct delivery mailer, for example `MAIL_MAILER=smtp` with the provider's host, port, scheme, credentials, and an authorized `MAIL_FROM_ADDRESS`. Password links are withheld from the log and composite mailers. The array mailer and notification fakes support testing without sending live email. Configure infrastructure access logs to omit reset URLs that contain tokens.

## Verification before provisioning

The public student homepage is `/`. Open `/?demo=1` in a local environment to explore the five fictional stalls without loading a database menu. The fixture is `database/data/student-demo.json`. `StudentDemoSeeder` is opt-in for an isolated local database with the existing schema and an administrator for listing attribution. It leaves existing rows intact. Seeded stalls require normal operating hours and an eligible vendor assignment to enter live suggestions. The demo preview supplies its own open-stall fixture instead. The live catalog recognizes the `meals`, `snacks`, and `drinks` food category slugs.

Run `npm run build` and `php artisan test` with `pdo_sqlite` enabled. The application tests use isolated in-memory fixtures and fake notifications. They skip application migrations. The PostgreSQL verification checklist in [Authentication and account operations](AUTHENTICATION.md) covers behavior that depends on PostgreSQL's row locks and partial indexes.
