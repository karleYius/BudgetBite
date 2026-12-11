<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20);
            $table->timestampTz('suspended_at')->nullable();
            $table->softDeletesTz();
            $table->index(['role', 'suspended_at'], 'users_role_suspension_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE users ADD CONSTRAINT users_role_check
            CHECK (role IN ('administrator', 'vendor'))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE users ADD CONSTRAINT users_canonical_email_check
            CHECK (email = lower(btrim(email)))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check, DROP CONSTRAINT users_canonical_email_check');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_role_suspension_index');
            $table->dropColumn(['role', 'suspended_at', 'deleted_at']);
        });
    }
};
