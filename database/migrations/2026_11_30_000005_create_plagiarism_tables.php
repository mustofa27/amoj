<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plagiarism_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_session_id')->constrained('lab_sessions')->cascadeOnDelete();
            $table->foreignId('problem_id')->constrained('problems')->cascadeOnDelete();
            $table->foreignId('triggered_by')->constrained('users')->restrictOnDelete();
            $table->string('engine', 24)->default('token');
            $table->string('status', 24)->default('queued')->index();
            $table->decimal('min_similarity_threshold', 4, 3)->default(0.600);
            $table->unsignedInteger('submissions_analyzed')->default(0);
            $table->unsignedInteger('flagged_pairs_count')->default(0);
            $table->json('summary_json')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['lab_session_id', 'problem_id', 'created_at']);
        });

        Schema::create('plagiarism_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plagiarism_run_id')->constrained('plagiarism_runs')->cascadeOnDelete();
            $table->foreignId('submission_a_id')->constrained('submissions')->cascadeOnDelete();
            $table->foreignId('submission_b_id')->constrained('submissions')->cascadeOnDelete();
            $table->decimal('similarity_score', 5, 4)->index();
            $table->unsignedInteger('longest_fragment')->default(0);
            $table->unsignedInteger('total_overlap')->default(0);
            $table->json('matched_fragments')->nullable();
            $table->string('review_status', 24)->default('unreviewed')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reviewer_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['plagiarism_run_id', 'similarity_score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plagiarism_pairs');
        Schema::dropIfExists('plagiarism_runs');
    }
};
