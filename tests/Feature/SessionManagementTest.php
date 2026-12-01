<?php

namespace Tests\Feature;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Problem;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
    }

    public function test_lecturer_can_edit_detach_problem_and_delete_lab_session(): void
    {
        $lecturer = User::factory()->lecturer()->create();
        $course = Course::create(['code' => 'IF101', 'name' => 'Algorithms']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'IF-A',
            'join_code' => 'EDITLAB1',
        ]);

        $p1 = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'prob-one',
            'title' => 'Problem One',
            'statement_md' => 'First.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);
        $p2 = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'prob-two',
            'title' => 'Problem Two',
            'statement_md' => 'Second.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);

        $session = $classroom->labSessions()->create([
            'title' => 'Original Lab 1',
            'mode' => SessionMode::Lab,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(2),
            'grace_seconds' => 30,
            'feedback_policy' => FeedbackPolicy::Full,
            'allow_custom_run' => true,
            'submission_cooldown_sec' => 5,
            'is_published' => true,
        ]);
        $session->sessionProblems()->create(['problem_id' => $p1->id, 'label' => 'A', 'order_index' => 1, 'max_points' => 100]);

        // Edit page renders
        $this->actingAs($lecturer)
            ->get(route('staff.sessions.edit', $session))
            ->assertOk();

        // Update session details & swap/add problems
        $this->actingAs($lecturer)
            ->put(route('staff.sessions.update', $session), [
                'title' => 'Updated Midterm Exam',
                'description' => 'Updated rules',
                'mode' => 'exam',
                'starts_at' => now()->subMinutes(10)->format('Y-m-d\TH:i'),
                'ends_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
                'grace_seconds' => 60,
                'join_pin' => '554433',
                'allowed_ip_cidrs' => '10.10.0.0/16',
                'feedback_policy' => 'sample_only',
                'allow_custom_run' => false,
                'submission_cooldown_sec' => 20,
                'max_submissions_per_problem' => 10,
                'is_published' => true,
                'problem_ids' => [$p1->id, $p2->id],
            ])
            ->assertRedirect(route('staff.sessions.show', $session));

        $session->refresh();
        $this->assertSame('Updated Midterm Exam', $session->title);
        $this->assertSame(SessionMode::Exam, $session->mode);
        $this->assertSame('554433', $session->join_pin);
        $this->assertSame(['10.10.0.0/16'], $session->allowed_ip_cidrs);
        $this->assertCount(2, $session->sessionProblems);

        // Detach problem p2
        $this->actingAs($lecturer)
            ->delete(route('staff.sessions.problems.detach', [$session, $p2]))
            ->assertRedirect();

        $this->assertCount(1, $session->fresh()->sessionProblems);

        // Delete session -> redirects back to class
        $this->actingAs($lecturer)
            ->delete(route('staff.sessions.destroy', $session))
            ->assertRedirect(route('staff.classes.show', $classroom->id));

        $this->assertDatabaseMissing('lab_sessions', ['id' => $session->id]);
    }

    public function test_ta_and_student_cannot_edit_or_delete_lab_session(): void
    {
        $lecturer = User::factory()->lecturer()->create();
        $ta = User::factory()->ta()->create();
        $student = User::factory()->student()->create();
        $course = Course::create(['code' => 'IF102', 'name' => 'Data Structures']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'IF-B',
            'join_code' => 'LOCKLAB2',
        ]);
        $classroom->members()->attach([
            $ta->id => ['role' => 'ta'],
            $student->id => ['role' => 'student'],
        ]);

        $session = $classroom->labSessions()->create([
            'title' => 'Protected Lab',
            'mode' => SessionMode::Lab,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'feedback_policy' => FeedbackPolicy::Full,
            'is_published' => true,
        ]);

        // TA cannot edit, update, or delete
        $this->actingAs($ta)->get(route('staff.sessions.edit', $session))->assertForbidden();
        $this->actingAs($ta)->delete(route('staff.sessions.destroy', $session))->assertForbidden();

        // Student cannot edit or delete
        $this->actingAs($student)->get(route('staff.sessions.edit', $session))->assertForbidden();
        $this->actingAs($student)->delete(route('staff.sessions.destroy', $session))->assertForbidden();

        $this->assertDatabaseHas('lab_sessions', ['id' => $session->id]);
    }
}
