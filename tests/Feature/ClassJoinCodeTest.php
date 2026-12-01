<?php

namespace Tests\Feature;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassJoinCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
    }

    public function test_student_can_enroll_using_join_code_case_insensitively_and_idempotently(): void
    {
        $lecturer = User::factory()->lecturer()->create();
        $student = User::factory()->student()->create();
        $course = Course::create(['code' => 'IF101', 'name' => 'Algorithms']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026/2027-Ganjil',
            'name' => 'IF-A',
            'join_code' => 'AB12CD34',
            'is_active' => true,
        ]);

        $classroom->labSessions()->create([
            'title' => 'Lab 1',
            'mode' => SessionMode::Lab,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'feedback_policy' => FeedbackPolicy::Full,
            'is_published' => true,
        ]);

        // Join with lowercase + spaces
        $this->actingAs($student)
            ->post(route('student.classes.join'), ['join_code' => '  ab12cd34 '])
            ->assertRedirect(route('student.sessions.index'))
            ->assertSessionHas('success');

        $this->assertTrue($classroom->hasStudent($student));

        // Joining again is idempotent (no duplicate row)
        $this->actingAs($student)
            ->post(route('student.classes.join'), ['join_code' => 'AB12CD34'])
            ->assertRedirect(route('student.sessions.index'))
            ->assertSessionHas('success');

        $this->assertSame(1, $classroom->students()->where('users.id', $student->id)->count());

        // Student sessions page loads cleanly with the enrolled class
        $this->actingAs($student)
            ->get(route('student.sessions.index'))
            ->assertOk();
    }

    public function test_invalid_or_inactive_join_code_is_rejected(): void
    {
        $lecturer = User::factory()->lecturer()->create();
        $student = User::factory()->student()->create();
        $course = Course::create(['code' => 'IF102', 'name' => 'Archived Course']);
        Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2025',
            'name' => 'OLD',
            'join_code' => 'INACTIVE',
            'is_active' => false,
        ]);

        $this->actingAs($student)
            ->post(route('student.classes.join'), ['join_code' => 'NOPE9999'])
            ->assertSessionHasErrors('join_code');

        $this->actingAs($student)
            ->post(route('student.classes.join'), ['join_code' => 'INACTIVE'])
            ->assertSessionHasErrors('join_code');
    }

    public function test_only_lecturer_can_rotate_join_code_and_old_code_stops_working(): void
    {
        $lecturer = User::factory()->lecturer()->create();
        $ta = User::factory()->ta()->create();
        $student = User::factory()->student()->create();
        $course = Course::create(['code' => 'IF103', 'name' => 'Programming']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'IF-B',
            'join_code' => 'OLDCODE1',
            'is_active' => true,
        ]);
        $classroom->members()->attach($ta->id, ['role' => 'ta']);

        // TA and Student cannot rotate join code
        $this->actingAs($ta)->post(route('staff.classes.join-code.regenerate', $classroom))->assertForbidden();
        $this->actingAs($student)->post(route('staff.classes.join-code.regenerate', $classroom))->assertForbidden();

        // Lecturer rotates join code
        $this->actingAs($lecturer)
            ->post(route('staff.classes.join-code.regenerate', $classroom))
            ->assertRedirect();

        $newCode = $classroom->fresh()->join_code;
        $this->assertNotSame('OLDCODE1', $newCode);

        // Old code rejected; new code works
        $this->actingAs($student)
            ->post(route('student.classes.join'), ['join_code' => 'OLDCODE1'])
            ->assertSessionHasErrors('join_code');

        $this->actingAs($student)
            ->post(route('student.classes.join'), ['join_code' => $newCode])
            ->assertRedirect(route('student.sessions.index'));

        $this->assertTrue($classroom->hasStudent($student));
    }
}
