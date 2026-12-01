<?php

namespace Tests\Feature;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Language;
use App\Models\Problem;
use App\Models\User;
use App\Services\Judge0\Judge0Client;
use App\Services\Problems\TestCaseStorage;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExamHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(LanguageSeeder::class);
    }

    public function test_security_headers_are_attached_to_web_responses(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_exam_enforces_deadline_cooldown_max_attempts_and_enrollment_isolation(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $lecturer = User::factory()->lecturer()->create();
        $enrolledStudent = User::factory()->student()->create();
        $outsiderStudent = User::factory()->student()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $problem = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'hardening-prob',
            'title' => 'Hardening Problem',
            'statement_md' => 'Solve.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);
        $subtask = $problem->subtasks()->create(['order_index' => 1, 'name' => 'Main', 'points' => 100]);
        app(TestCaseStorage::class)->storeCase($subtask, '01', "1\n", "1\n");

        $course = Course::create(['code' => 'IF401', 'name' => 'Security']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'A',
            'join_code' => 'HARD1234',
        ]);
        $classroom->members()->attach($enrolledStudent->id, ['role' => 'student']);

        $exam = $classroom->labSessions()->create([
            'title' => 'Hardened Exam',
            'mode' => SessionMode::Exam,
            'starts_at' => now()->subMinutes(5),
            'ends_at' => now()->addHour(),
            'grace_seconds' => 10,
            'feedback_policy' => FeedbackPolicy::Deferred,
            'allow_custom_run' => false,
            'submission_cooldown_sec' => 30,
            'max_submissions_per_problem' => 1,
            'is_published' => true,
        ]);
        $exam->sessionProblems()->create(['problem_id' => $problem->id, 'label' => 'A', 'order_index' => 1, 'max_points' => 100]);

        // Outsider student cannot access session or IDE
        $this->actingAs($outsiderStudent)->get(route('student.sessions.show', $exam))->assertForbidden();
        $this->actingAs($outsiderStudent)->get(route('student.ide.solve', [$exam, $problem]))->assertForbidden();

        Http::fake([
            'http://judge0-test:2358/submissions/batch?base64_encoded=true' => Http::response([['token' => 'h-1']], 201),
            'http://judge0-test:2358/submissions/batch?tokens=h-1*' => Http::response([
                'submissions' => [[
                    'token' => 'h-1',
                    'status' => ['id' => 6, 'description' => 'Compilation Error'],
                    'compile_output' => base64_encode('syntax error'),
                    'time' => '0',
                    'memory' => 0,
                ]],
            ], 200),
        ]);

        // Submission 1 succeeds; Deferred policy hides even CE output while exam is live!
        $res1 = $this->actingAs($enrolledStudent)->postJson(route('student.ide.submit', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main() { bad }',
        ])->assertCreated();

        $this->assertSame('SUBMITTED', $res1->json('submission.verdict'));
        $this->assertNull($res1->json('submission.compile_output'));
        $this->assertNull($res1->json('submission.total_score'));

        // Submission 2 blocked by max_submissions_per_problem = 1
        $this->actingAs($enrolledStudent)->postJson(route('student.ide.submit', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main() { return 0; }',
        ])->assertStatus(422);

        // Increase max submissions -> still blocked immediately by 30s cooldown!
        $exam->update(['max_submissions_per_problem' => 5]);
        $this->actingAs($enrolledStudent)->postJson(route('student.ide.submit', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main() { return 0; }',
        ])->assertStatus(422);

        // After exam ends (+ beyond grace window), submissions are rejected AND CE feedback unlocks!
        $exam->update(['ends_at' => now()->subMinutes(5)]);
        $this->actingAs($enrolledStudent)->postJson(route('student.ide.submit', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main() { return 0; }',
        ])->assertStatus(422);

        $poll = $this->actingAs($enrolledStudent)
            ->getJson(route('student.ide.submissions', [$exam, $problem]))
            ->assertOk();

        $this->assertSame('CE', $poll->json('submissions.0.verdict'));
        $this->assertSame('syntax error', $poll->json('submissions.0.compile_output'));
    }

    public function test_health_and_load_test_artisan_commands_succeed(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358', 'plagiarism.driver' => 'token']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        Http::fake([
            'http://judge0-test:2358/about' => Http::response(['version' => '1.13.1'], 200),
            'http://judge0-test:2358/submissions/batch?base64_encoded=true' => Http::response([
                ['token' => 'lt-1'],
                ['token' => 'lt-2'],
                ['token' => 'lt-3'],
                ['token' => 'lt-4'],
                ['token' => 'lt-5'],
            ], 201),
            'http://judge0-test:2358/submissions/batch?tokens=*' => Http::response([
                'submissions' => [
                    ['token' => 'lt-1', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("3\n"), 'time' => '0.011', 'memory' => 2048],
                    ['token' => 'lt-2', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("6\n"), 'time' => '0.012', 'memory' => 2048],
                    ['token' => 'lt-3', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("9\n"), 'time' => '0.015', 'memory' => 2048],
                    ['token' => 'lt-4', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("12\n"), 'time' => '0.013', 'memory' => 2048],
                    ['token' => 'lt-5', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("15\n"), 'time' => '0.014', 'memory' => 2048],
                ],
            ], 200),
        ]);

        $this->artisan('amoj:health --strict')->assertExitCode(0);
        $this->artisan('amoj:load-test --count=5 --batch-size=5')->assertExitCode(0);
    }
}
