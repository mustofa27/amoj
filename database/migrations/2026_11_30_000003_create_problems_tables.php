<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('title', 180);
            $table->longText('statement_md');
            $table->text('input_format_md')->nullable();
            $table->text('output_format_md')->nullable();
            $table->text('constraints_md')->nullable();
            $table->string('difficulty', 20)->default('basic')->index();
            $table->json('topic_tags')->nullable();
            $table->unsignedInteger('time_limit_ms')->default(1000);
            $table->unsignedInteger('memory_limit_kb')->default(262144);
            $table->longText('starter_code')->nullable();
            $table->foreignId('reference_language_id')->nullable()->constrained('languages')->nullOnDelete();
            $table->longText('reference_code')->nullable();
            $table->string('validation_status', 20)->default('unverified')->index();
            $table->json('validation_report')->nullable();
            $table->timestamp('last_validated_at')->nullable();
            $table->boolean('is_published')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('subtasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('problem_id')->constrained('problems')->cascadeOnDelete();
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->string('name', 120);
            $table->unsignedSmallInteger('points')->default(0);
            $table->boolean('is_sample')->default(false);
            $table->unsignedInteger('time_limit_ms')->nullable();
            $table->unsignedInteger('memory_limit_kb')->nullable();
            $table->timestamps();

            $table->index(['problem_id', 'order_index']);
        });

        Schema::create('test_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subtask_id')->constrained('subtasks')->cascadeOnDelete();
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->string('name', 100);
            $table->string('input_path', 255);
            $table->string('expected_output_path', 255);
            $table->unsignedInteger('input_size_bytes')->default(0);
            $table->unsignedInteger('expected_output_size_bytes')->default(0);
            $table->string('sha256_hash', 64);
            $table->text('sample_input_preview')->nullable();
            $table->text('sample_output_preview')->nullable();
            $table->timestamps();

            $table->index(['subtask_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_cases');
        Schema::dropIfExists('subtasks');
        Schema::dropIfExists('problems');
    }
};
