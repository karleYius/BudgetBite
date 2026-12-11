<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_registration_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('approved_vendor_user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'created_at'], 'vendor_requests_status_created_index');
            $table->index('reviewed_by_user_id', 'vendor_requests_reviewer_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE vendor_registration_requests ADD CONSTRAINT vendor_requests_status_check
            CHECK (status IN ('pending', 'approved', 'rejected'))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE vendor_registration_requests ADD CONSTRAINT vendor_requests_review_check
            CHECK ((status = 'pending' AND reviewed_by_user_id IS NULL AND reviewed_at IS NULL) OR (status <> 'pending' AND reviewed_by_user_id IS NOT NULL AND reviewed_at IS NOT NULL))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE vendor_registration_requests ADD CONSTRAINT vendor_requests_approval_check
            CHECK ((status = 'approved') = (approved_vendor_user_id IS NOT NULL))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE vendor_registration_requests ADD CONSTRAINT vendor_requests_canonical_email_check
            CHECK (email = lower(btrim(email)))
            SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX vendor_requests_pending_email_unique ON vendor_registration_requests (email) WHERE status = 'pending'
            SQL);

        Schema::create('stalls', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('location');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['location', 'name']);
        });

        Schema::create('stall_registration_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('requested_name', 150);
            $table->string('requested_location');
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('approved_stall_id')->nullable()->unique()->constrained('stalls')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['vendor_user_id', 'created_at'], 'stall_requests_vendor_created_index');
            $table->index(['status', 'created_at'], 'stall_requests_status_created_index');
            $table->index('reviewed_by_user_id', 'stall_requests_reviewer_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE stall_registration_requests ADD CONSTRAINT stall_requests_status_check
            CHECK (status IN ('pending', 'approved', 'rejected'))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE stall_registration_requests ADD CONSTRAINT stall_requests_review_check
            CHECK ((status = 'pending' AND reviewed_by_user_id IS NULL AND reviewed_at IS NULL) OR (status <> 'pending' AND reviewed_by_user_id IS NOT NULL AND reviewed_at IS NOT NULL))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE stall_registration_requests ADD CONSTRAINT stall_requests_approval_check
            CHECK ((status = 'approved') = (approved_stall_id IS NOT NULL))
            SQL);

        Schema::create('stall_vendor_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stall_id')->constrained('stalls')->restrictOnDelete();
            $table->foreignId('vendor_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at');
            $table->foreignId('ended_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->index(['vendor_user_id', 'ended_at'], 'stall_assignments_vendor_ended_index');
            $table->index(['stall_id', 'assigned_at'], 'stall_assignments_stall_assigned_index');
            $table->index('assigned_by_user_id', 'stall_assignments_assigner_index');
            $table->index('ended_by_user_id', 'stall_assignments_ender_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE stall_vendor_assignments ADD CONSTRAINT stall_assignments_end_check
            CHECK ((ended_by_user_id IS NULL) = (ended_at IS NULL))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE stall_vendor_assignments ADD CONSTRAINT stall_assignments_end_order_check
            CHECK (ended_at >= assigned_at)
            SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX stall_assignments_active_unique ON stall_vendor_assignments (stall_id, vendor_user_id) WHERE ended_at IS NULL
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('stall_vendor_assignments');
        Schema::dropIfExists('stall_registration_requests');
        Schema::dropIfExists('stalls');
        Schema::dropIfExists('vendor_registration_requests');
    }
};
