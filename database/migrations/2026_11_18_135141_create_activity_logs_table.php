<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('company_id');

            // Actor snapshot
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor_name')->nullable();

            // Activity details
            $table->string('event');
            $table->string('module');
            $table->text('description');

            // Related record
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();

            // Additional context
            $table->jsonb('metadata')->nullable();

            // Optional link to the audit event
            $table->unsignedBigInteger('audit_log_id')->nullable();

            $table->timestamp('occurred_at');

            $table->timestamps();

            $table->foreign('company_id')
                ->references('id')
                ->on('companies')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'audit_log_id'])
                ->references(['company_id', 'id'])
                ->on('audit_logs')
                ->restrictOnDelete();

            $table->index(['company_id', 'occurred_at']);
            $table->index(['company_id', 'module', 'occurred_at']);
            $table->index(['company_id', 'user_id', 'occurred_at']);
            $table->index(['company_id', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};