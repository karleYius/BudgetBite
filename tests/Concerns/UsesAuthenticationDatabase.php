<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

trait UsesAuthenticationDatabase
{
    protected function setUpUsesAuthenticationDatabase(): void
    {
        config([
            'database.default' => 'vendor_review_test',
            'database.connections.vendor_review_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
            'mail.default' => 'array',
            'auth.defaults.passwords' => 'users',
            'auth.passwords.users.connection' => 'vendor_review_test',
            'auth.passwords.users.table' => 'password_reset_tokens',
            'app.url' => 'https://budgetbite.example',
        ]);

        // Isolated persistence fixtures for the approval and password broker paths.
        DB::statement(<<<'SQL'
            CREATE TABLE users (
                id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT UNIQUE NOT NULL,
                role TEXT NOT NULL CHECK (role IN ('administrator', 'vendor')), password TEXT NOT NULL,
                email_verified_at TEXT, suspended_at TEXT, deleted_at TEXT,
                remember_token TEXT, created_at TEXT, updated_at TEXT
            )
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE vendor_registration_requests (
                id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL, details TEXT,
                status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
                reviewed_by_user_id INTEGER REFERENCES users(id), reviewed_at TEXT, decision_note TEXT,
                approved_vendor_user_id INTEGER UNIQUE REFERENCES users(id), created_at TEXT, updated_at TEXT,
                CHECK ((status = 'approved') = (approved_vendor_user_id IS NOT NULL)),
                CHECK ((status = 'pending' AND reviewed_by_user_id IS NULL AND reviewed_at IS NULL)
                    OR (status <> 'pending' AND reviewed_by_user_id IS NOT NULL AND reviewed_at IS NOT NULL))
            )
            SQL);
        DB::statement('CREATE TABLE password_reset_tokens (email TEXT PRIMARY KEY, token TEXT NOT NULL, created_at TEXT)');
        DB::statement('CREATE TABLE stalls (id INTEGER PRIMARY KEY, name TEXT NOT NULL, location TEXT NOT NULL, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE stall_vendor_assignments (id INTEGER PRIMARY KEY, stall_id INTEGER NOT NULL REFERENCES stalls(id), vendor_user_id INTEGER NOT NULL REFERENCES users(id), assigned_by_user_id INTEGER REFERENCES users(id), assigned_at TEXT, ended_by_user_id INTEGER REFERENCES users(id), ended_at TEXT)');
        DB::statement('CREATE UNIQUE INDEX stall_assignments_active_unique ON stall_vendor_assignments (stall_id, vendor_user_id) WHERE ended_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX stall_assignments_one_live_per_stall ON stall_vendor_assignments (stall_id) WHERE ended_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX stall_assignments_one_live_per_vendor ON stall_vendor_assignments (vendor_user_id) WHERE ended_at IS NULL');
        DB::statement('CREATE TABLE food_price_authorizations (id INTEGER PRIMARY KEY, vendor_user_id INTEGER NOT NULL, expires_at TEXT NOT NULL, used_at TEXT, revoked_at TEXT, updated_at TEXT)');
        $this->withoutVite();
    }
}
