# BudgetBite

Railway deployment and production verification are documented in the [deployment runbook](docs/DEPLOYMENT.md). See the [production readiness audit](docs/PRODUCTION_READINESS.md) for the existing implementation and release gates.

BudgetBite is a university cafeteria project that will help students browse affordable food and find meal combinations within their budget. Vendors will manage listings and stalls, and administrators will manage cafeteria data and vendor accounts.

## Stack

Laravel 13, PHP, Eloquent, Laravel migrations, and Laravel Breeze authentication. React and TypeScript run through Inertia.js, with Tailwind CSS, Vite, and Lucide React. Supabase provides PostgreSQL and will provide image storage. Tests use PHPUnit.

## Local setup

Use PHP 8.5 (verified with 8.5.13), Composer 2, Node.js 24 LTS, npm, and Git. Enable PHP's Laravel extensions, including cURL, DOM/XML, Fileinfo, Mbstring, OpenSSL, and PDO, plus `pdo_pgsql` for Supabase and Zip for Composer archives.

From the project root in PowerShell:

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
npm ci
```

Generate the application key when creating a fresh local `.env`. Keep that file private. Run `php artisan serve` and `npm run dev` in separate terminals, then open http://localhost:8000. Use `npm run build` to produce assets for use without the Vite development server.

## Supabase and current status

Fill in the PostgreSQL settings in `.env` from the Supabase Connect panel when the project is available. See [Project setup](docs/PROJECT_SETUP.md) for the connection settings, future S3 configuration, and database-free checks.

Phase 1 includes the application foundation and standard authentication screens. Account operations require a configured database and the framework migrations. Leave migrations pending during Phase 1. BudgetBite's cafeteria features and image uploads are planned for later phases.
