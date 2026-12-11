<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stall_operating_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stall_id')->constrained('stalls')->restrictOnDelete();
            $table->smallInteger('iso_day_of_week');
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestampsTz();
            $table->unique(['stall_id', 'iso_day_of_week', 'opens_at'], 'stall_hours_start_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE stall_operating_hours ADD CONSTRAINT stall_hours_weekday_check
            CHECK (iso_day_of_week BETWEEN 1 AND 7)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE stall_operating_hours ADD CONSTRAINT stall_hours_time_order_check
            CHECK (opens_at < closes_at)
            SQL);

        Schema::create('stall_closures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stall_id')->constrained('stalls')->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reopened_at')->nullable();
            $table->foreignId('reopened_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['stall_id', 'starts_at']);
            $table->index('created_by_user_id');
            $table->index('reopened_by_user_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE stall_closures ADD CONSTRAINT stall_closures_end_order_check
            CHECK (ends_at > starts_at)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE stall_closures ADD CONSTRAINT stall_closures_reopen_order_check
            CHECK (reopened_at > starts_at AND (ends_at IS NULL OR reopened_at < ends_at))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE stall_closures ADD CONSTRAINT stall_closures_reopen_actor_check
            CHECK ((reopened_at IS NULL) = (reopened_by_user_id IS NULL))
            SQL);

        Schema::create('menu_assistance_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('stall_id')->constrained('stalls')->restrictOnDelete();
            $table->text('details');
            $table->string('status', 20)->default('open');
            $table->foreignId('handled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestampsTz();
            $table->index(['vendor_user_id', 'created_at'], 'menu_requests_vendor_created_index');
            $table->index(['stall_id', 'created_at'], 'menu_requests_stall_created_index');
            $table->index(['status', 'created_at'], 'menu_requests_status_created_index');
            $table->index('handled_by_user_id', 'menu_requests_handler_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE menu_assistance_requests ADD CONSTRAINT menu_requests_status_check
            CHECK (status IN ('open', 'in_progress', 'resolved'))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE menu_assistance_requests ADD CONSTRAINT menu_requests_handler_check
            CHECK (status = 'open' OR handled_by_user_id IS NOT NULL)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE menu_assistance_requests ADD CONSTRAINT menu_requests_resolution_check
            CHECK ((status = 'resolved') = (resolved_at IS NOT NULL))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_assistance_requests');
        Schema::dropIfExists('stall_closures');
        Schema::dropIfExists('stall_operating_hours');
    }
};
