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
        DB::statement('CREATE TABLE food_categories (id INTEGER PRIMARY KEY, name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE UNIQUE INDEX food_categories_normalized_name_unique ON food_categories (lower(trim(name)))');
        DB::statement(<<<'SQL'
            CREATE TABLE food_listings (
                id INTEGER PRIMARY KEY, stall_id INTEGER NOT NULL REFERENCES stalls(id),
                food_category_id INTEGER NOT NULL REFERENCES food_categories(id),
                created_by_user_id INTEGER NOT NULL REFERENCES users(id), name TEXT NOT NULL,
                description TEXT, image_object_key TEXT, price NUMERIC NOT NULL,
                listing_type TEXT NOT NULL, availability_status TEXT NOT NULL, is_active INTEGER DEFAULT 1,
                starts_at TEXT, ends_at TEXT, availability_verified_at TEXT, source_listing_id INTEGER REFERENCES food_listings(id),
                category_name_snapshot TEXT, stall_name_snapshot TEXT, duplicate_confirmed_at TEXT,
                created_at TEXT, updated_at TEXT, deleted_at TEXT
            )
            SQL);
        DB::statement('CREATE TABLE food_price_authorizations (id INTEGER PRIMARY KEY, vendor_user_id INTEGER NOT NULL, food_listing_id INTEGER REFERENCES food_listings(id), administrator_user_id INTEGER REFERENCES users(id), expected_price NUMERIC, authorized_price NUMERIC, expires_at TEXT NOT NULL, used_at TEXT, revoked_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement(<<<'SQL'
            CREATE TABLE stall_operating_hours (
                id INTEGER PRIMARY KEY, stall_id INTEGER NOT NULL REFERENCES stalls(id),
                iso_day_of_week INTEGER NOT NULL, opens_at TEXT NOT NULL, closes_at TEXT NOT NULL,
                created_at TEXT, updated_at TEXT, UNIQUE (stall_id, iso_day_of_week, opens_at)
            )
            SQL);
        DB::statement('CREATE TABLE stall_closures (id INTEGER PRIMARY KEY, stall_id INTEGER NOT NULL REFERENCES stalls(id), created_by_user_id INTEGER REFERENCES users(id), starts_at TEXT, ends_at TEXT, reason TEXT, reopened_at TEXT, reopened_by_user_id INTEGER REFERENCES users(id), created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE stall_registration_requests (id INTEGER PRIMARY KEY, vendor_user_id INTEGER NOT NULL REFERENCES users(id), requested_name TEXT, requested_location TEXT, details TEXT, status TEXT DEFAULT \'pending\', reviewed_by_user_id INTEGER REFERENCES users(id), reviewed_at TEXT, decision_note TEXT, approved_stall_id INTEGER REFERENCES stalls(id), created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE menu_assistance_requests (id INTEGER PRIMARY KEY, vendor_user_id INTEGER NOT NULL REFERENCES users(id), stall_id INTEGER NOT NULL REFERENCES stalls(id), details TEXT, status TEXT DEFAULT \'open\', handled_by_user_id INTEGER REFERENCES users(id), resolution_note TEXT, resolved_at TEXT, created_at TEXT, updated_at TEXT)');
        $this->withoutVite();
    }
}
