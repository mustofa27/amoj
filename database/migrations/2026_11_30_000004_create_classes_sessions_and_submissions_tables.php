<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('lecturer_id')->constrained('users')->restrictOnDelete();
            $table->string('semester', 40);
            $table->string('name', 60);
            $table->string('join_code', 16)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['course_id', 'semester']);
        });

        Schema::create('class_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20)->default('student');
            $table->timestamps();

            $table->unique(['classroom_id', 'user_id']);
            $table->index(['user_id', 'role']);
        });

        Schema::create('lab_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('mode', 20)->default('lab')->index();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('grace_seconds')->default(30);
            $table->string('join_pin', 24)->nullable();
            $table->json('allowed_ip_cidrs')->nullable();
            $table->string('feedback_policy', 24)->default('full');
            $table->boolean('allow_custom_run')->default(true);
            $table->unsignedSmallInteger('submission_cooldown_sec')->default(5);
            $table->unsignedSmallInteger('max_submissions_per_problem')->nullable();
            $table->string('scoring_rule', 32)->default('best_single_submission');
            $table->boolean('is_published')->default(true)->index();
            $table->timestamps();

            $table->index(['classroom_id', 'starts_at', 'ends_at']);
        });

        Schema::create('session_problems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_session_id')->constrained('lab_sessions')->cascadeOnDelete();
            $table->foreignId('problem_id')->constrained('problems')->restrictOnDelete();
            $table->string('label', 8);
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->unsignedSmallInteger('max_points')->default(100);
            $table->timestamps();

            $table->unique(['lab_session_id', 'problem_id']);
            $table->unique(['lab_session_id', 'label']);
        });

        Schema::create('session_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_session_id')->constrained('lab_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('checked_in_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('status', 20)->default('present');
            $table->timestamps();

            $table->unique(['lab_session_id', 'user_id']);
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_session_id')->constrained('lab_sessions')->cascadeOnDelete();
            $table->foreignId('problem_id')->constrained('problems')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('language_id')->constrained('languages')->restrictOnDelete();
            $table->longText('source_code');
            $table->string('source_sha256', 64)->index();
            $table->string('status', 24)->default('queued')->index();
            $table->string('verdict', 16)->default('PENDING')->index();
            $table->unsignedSmallInteger('total_score')->default(0);
            $table->unsignedInteger('max_time_ms')->nullable();
            $table->unsignedInteger('max_memory_kb')->nullable();
            $table->longText('compile_output')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('judged_at')->nullable();
            $table->timestamps();

            $table->index(['lab_session_id', 'problem_id', 'user_id', 'total_score'], 'submissions_best_score_idx');
            $table->index(['lab_session_id', 'user_id', 'submitted_at'], 'submissions_user_recent_idx');
        });

        Schema::create('submission_subtask_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('submissions')->cascadeOnDelete();
            $table->foreignId('subtask_id')->constrained('subtasks')->cascadeOnDelete();
            $table->string('verdict', 16);
            $table->unsignedSmallInteger('earned_points')->default(0);
            $table->unsignedInteger('max_time_ms')->nullable();
            $table->unsignedInteger('max_memory_kb')->nullable();
            $table->json('case_results')->nullable();
            $table->timestamps();

            $table->unique(['submission_id', 'subtask_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_subtask_results');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('session_attendances');
        Schema::dropIfExists('session_problems');
        Schema::dropIfExists('lab_sessions');
        Schema::dropIfExists('class_enrollments');
        Schema::dropIfExists('classrooms');
        Schema::dropIfExists('courses');
    }
};
