<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stall_audit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administrator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('stall_id')->constrained()->restrictOnDelete();
            $table->string('record_type');
            $table->unsignedBigInteger('record_id');
            $table->string('action');
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->timestampTz('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stall_audit_entries');
    }
};
