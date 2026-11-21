<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('company_id');

            // Actor snapshot
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_email')->nullable();

            // Event identification
            $table->string('event');
            $table->string('module');
            $table->string('description');

            // Target record
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            // Change tracking
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->jsonb('metadata')->nullable();

            // Request context
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('request_id')->nullable();

            $table->timestamp('occurred_at');

            $table->timestamps();
            $table->unique(['company_id', 'id']);

            $table->foreign('company_id')
                ->references('id')
                ->on('companies')
                ->cascadeOnDelete();

            // Deliberately no FK for user_id:
            // preserve logs if a user is deleted.

            $table->index(['company_id', 'occurred_at']);
            $table->index(['company_id', 'user_id', 'occurred_at']);
            $table->index(['company_id', 'event', 'occurred_at']);
            $table->index(['company_id', 'module', 'occurred_at']);
            $table->index(['company_id', 'subject_type', 'subject_id']);
            $table->index(['company_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};