<?php

namespace Tests\Feature;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\LabSession;
use App\Models\Language;
use App\Models\Problem;
use App\Models\User;
use App\Services\Judge0\Judge0Client;
use App\Services\Problems\TestCaseStorage;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SessionsAndJudgingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(LanguageSeeder::class);
    }

    public function test_lecturer_can_create_class_and_bulk_import_students_csv(): void
    {
        $lecturer = User::factory()->lecturer()->create();

        $this->actingAs($lecturer)
            ->post(route('staff.classes.store'), [
                'course_code' => 'IF202',
                'course_name' => 'Data Structures',
                'semester' => '2026/2027-Ganjil',
                'name' => 'IF-B',
            ])
            ->assertRedirect();

        $classroom = Classroom::where('name', 'IF-B')->firstOrFail();

        $csvContent = "nim,name,email\n25020001,Ani Wijaya,ani@student.local\n25020002,Dedi Kusuma,dedi@student.local\nbadrow\n";
        $csvFile = UploadedFile::fake()->createWithContent('students.csv', $csvContent);

        $this->actingAs($lecturer)
            ->post(route('staff.classes.students.csv', $classroom), [
                'csv_file' => $csvFile,
            ])
            ->assertRedirect();

        $this->assertCount(2, $classroom->students()->get());
        $this->assertDatabaseHas('users', ['nim' => '25020001', 'email' => 'ani@student.local']);
    }

    public function test_exam_pin_checkin_and_ip_cidr_guard_enforce_access(): void
    {
        $lecturer = User::factory()->lecturer()->create();
        $student = User::factory()->student()->create();
        $course = Course::create(['code' => 'IF301', 'name' => 'Algorithms']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'IF-A',
            'join_code' => 'TESTJOIN',
        ]);
        $classroom->members()->attach($student->id, ['role' => 'student']);

        $exam = $classroom->labSessions()->create([
            'title' => 'Locked Exam',
            'mode' => SessionMode::Exam,
            'starts_at' => now()->subMinutes(5),
            'ends_at' => now()->addHour(),
            'join_pin' => '998877',
            'allowed_ip_cidrs' => ['10.20.0.0/16'],
            'feedback_policy' => FeedbackPolicy::SampleOnly,
            'allow_custom_run' => false,
            'submission_cooldown_sec' => 0,
            'is_published' => true,
        ]);

        // Outside campus IP -> 403
        $this->actingAs($student)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->get(route('student.sessions.show', $exam))
            ->assertForbidden();

        // Inside campus IP without PIN -> redirected to check-in
        $this->actingAs($student)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.42'])
            ->get(route('student.sessions.show', $exam))
            ->assertRedirect(route('student.sessions.checkin', $exam));

        // Wrong PIN rejected
        $this->actingAs($student)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.42'])
            ->post(route('student.sessions.checkin.store', $exam), ['pin' => '000000'])
            ->assertSessionHasErrors('pin');

        // Correct PIN records attendance & unlocks session
        $this->actingAs($student)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.42'])
            ->post(route('student.sessions.checkin.store', $exam), ['pin' => '998877'])
            ->assertRedirect(route('student.sessions.show', $exam));

        $this->assertDatabaseHas('session_attendances', [
            'lab_session_id' => $exam->id,
            'user_id' => $student->id,
            'ip_address' => '10.20.1.42',
        ]);
    }

    public function test_subtask_judging_pipeline_scores_partial_ac_and_highest_single_submission(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $lecturer = User::factory()->lecturer()->create();
        $student = User::factory()->student()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $problem = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'subtask-score-test',
            'title' => 'Subtask Score Test',
            'statement_md' => 'Solve.',
            'difficulty' => 'intermediate',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);

        $storage = app(TestCaseStorage::class);
        $sSample = $problem->subtasks()->create(['order_index' => 1, 'name' => 'Sample', 'points' => 0, 'is_sample' => true]);
        $s1 = $problem->subtasks()->create(['order_index' => 2, 'name' => 'Subtask 1', 'points' => 40, 'is_sample' => false]);
        $s2 = $problem->subtasks()->create(['order_index' => 3, 'name' => 'Subtask 2', 'points' => 60, 'is_sample' => false]);

        $storage->storeCase($sSample, 's1', "1\n", "1\n");
        $storage->storeCase($s1, 'c1', "2\n", "2\n");
        $storage->storeCase($s2, 'c2', "3\n", "3\n");

        $course = Course::create(['code' => 'IF101', 'name' => 'Algo']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'A',
            'join_code' => 'CODE1234',
        ]);
        $classroom->members()->attach($student->id, ['role' => 'student']);

        $lab = $classroom->labSessions()->create([
            'title' => 'Lab 1',
            'mode' => SessionMode::Lab,
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHour(),
            'feedback_policy' => FeedbackPolicy::Full,
            'allow_custom_run' => true,
            'submission_cooldown_sec' => 0,
            'is_published' => true,
        ]);
        $lab->sessionProblems()->create(['problem_id' => $problem->id, 'label' => 'A', 'order_index' => 1, 'max_points' => 100]);

        // Submission 1: Passes Sample + Subtask 1 (40 pts), WA on Subtask 2 -> PA (40 pts)
        $batchCounter = 0;
        Http::fake(function ($request) use (&$batchCounter) {
            if ($request->method() === 'POST' && str_contains($request->url(), '/submissions/batch')) {
                $batchCounter++;

                return Http::response([['token' => "tok-{$batchCounter}"]], 201);
            }

            if (str_contains($request->url(), 'tokens=tok-1')) {
                return Http::response(['submissions' => [['token' => 'tok-1', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("1\n"), 'time' => '0.01', 'memory' => 2048]]]);
            }
            if (str_contains($request->url(), 'tokens=tok-2')) {
                return Http::response(['submissions' => [['token' => 'tok-2', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("2\n"), 'time' => '0.01', 'memory' => 2048]]]);
            }
            if (str_contains($request->url(), 'tokens=tok-3')) {
                return Http::response(['submissions' => [['token' => 'tok-3', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("999\n"), 'time' => '0.01', 'memory' => 2048]]]);
            }
            // Submission 2 (tokens 4, 5, 6): Full 100 AC
            if (str_contains($request->url(), 'tokens=tok-4')) {
                return Http::response(['submissions' => [['token' => 'tok-4', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("1\n"), 'time' => '0.01', 'memory' => 2048]]]);
            }
            if (str_contains($request->url(), 'tokens=tok-5')) {
                return Http::response(['submissions' => [['token' => 'tok-5', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("2\n"), 'time' => '0.01', 'memory' => 2048]]]);
            }
            if (str_contains($request->url(), 'tokens=tok-6')) {
                return Http::response(['submissions' => [['token' => 'tok-6', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("3\n"), 'time' => '0.01', 'memory' => 2048]]]);
            }
            // Submission 3 (token 7): Compile Error -> fast-fail on first batch!
            return Http::response(['submissions' => [['token' => 'tok-7', 'status' => ['id' => 6, 'description' => 'Compilation Error'], 'compile_output' => base64_encode('error: expected ;'), 'time' => '0', 'memory' => 0]]]);
        });

        $res1 = $this->actingAs($student)->postJson(route('student.ide.submit', [$lab, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main() { return 0; }',
        ])->assertCreated();

        $this->assertSame('PA', $res1->json('submission.verdict'));
        $this->assertSame(40, $res1->json('submission.total_score'));

        $res2 = $this->actingAs($student)->postJson(route('student.ide.submit', [$lab, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main() { /* optimal */ return 0; }',
        ])->assertCreated();

        $this->assertSame('AC', $res2->json('submission.verdict'));
        $this->assertSame(100, $res2->json('submission.total_score'));

        $res3 = $this->actingAs($student)->postJson(route('student.ide.submit', [$lab, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main() { broken }',
        ])->assertCreated();

        $this->assertSame('CE', $res3->json('submission.verdict'));
        $this->assertSame(0, $res3->json('submission.total_score'));
        $this->assertSame('error: expected ;', $res3->json('submission.compile_output'));
        // CE fast-fail stopped after 1 batch (total batches across 3 submissions = 3 + 3 + 1 = 7)
        $this->assertSame(7, $batchCounter);

        // Highest single submission score remains 100 despite later CE submission
        $best = $lab->computeBestScoresByUser();
        $this->assertSame(100, $best[$student->id][$problem->id]['score']);
        $this->assertSame(3, $best[$student->id][$problem->id]['attempts']);
    }

    public function test_exam_sample_only_policy_hides_hidden_scores_until_exam_ends(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $lecturer = User::factory()->lecturer()->create();
        $student = User::factory()->student()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $problem = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'exam-secret',
            'title' => 'Exam Secret',
            'statement_md' => 'Secret.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);

        $storage = app(TestCaseStorage::class);
        $sSample = $problem->subtasks()->create(['order_index' => 1, 'name' => 'Sample', 'points' => 0, 'is_sample' => true]);
        $sMain = $problem->subtasks()->create(['order_index' => 2, 'name' => 'Hidden', 'points' => 100, 'is_sample' => false]);
        $storage->storeCase($sSample, 's1', "1\n", "1\n");
        $storage->storeCase($sMain, 'h1', "2\n", "2\n");

        $course = Course::create(['code' => 'IF105', 'name' => 'Exam Course']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'A',
            'join_code' => 'EXAM1234',
        ]);
        $classroom->members()->attach($student->id, ['role' => 'student']);

        $exam = $classroom->labSessions()->create([
            'title' => 'Strict Exam',
            'mode' => SessionMode::Exam,
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHour(),
            'feedback_policy' => FeedbackPolicy::SampleOnly,
            'allow_custom_run' => false,
            'submission_cooldown_sec' => 0,
            'is_published' => true,
        ]);
        $exam->sessionProblems()->create(['problem_id' => $problem->id, 'label' => 'A', 'order_index' => 1, 'max_points' => 100]);

        $batchIdx = 0;
        Http::fake(function ($request) use (&$batchIdx) {
            if ($request->method() === 'POST') {
                $batchIdx++;

                return Http::response([['token' => "ex-{$batchIdx}"]], 201);
            }
            if (str_contains($request->url(), 'tokens=ex-1')) {
                return Http::response(['submissions' => [['token' => 'ex-1', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("1\n"), 'time' => '0.01', 'memory' => 2048]]]);
            }

            return Http::response(['submissions' => [['token' => 'ex-2', 'status' => ['id' => 3, 'description' => 'Accepted'], 'stdout' => base64_encode("2\n"), 'time' => '0.01', 'memory' => 2048]]]);
        });

        // Custom input runner must be blocked during exam
        $this->actingAs($student)->postJson(route('student.ide.run', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main(){}',
        ])->assertForbidden();

        // Submit during active exam: hidden score & hidden subtask must NOT leak!
        $res = $this->actingAs($student)->postJson(route('student.ide.submit', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main(){return 0;}',
        ])->assertCreated();

        $this->assertSame('SUBMITTED', $res->json('submission.verdict'));
        $this->assertNull($res->json('submission.total_score'));
        $this->assertCount(1, $res->json('submission.subtasks')); // Sample only!
        $this->assertTrue($res->json('submission.subtasks.0.is_sample'));

        // Once exam ends, polling reveals full AC + 100 points + both subtasks!
        $exam->update(['ends_at' => now()->subMinute()]);

        $after = $this->actingAs($student)
            ->getJson(route('student.ide.submissions', [$exam, $problem]))
            ->assertOk();

        $this->assertSame('AC', $after->json('submissions.0.verdict'));
        $this->assertSame(100, $after->json('submissions.0.total_score'));
        $this->assertCount(2, $after->json('submissions.0.subtasks'));
    }

    public function test_student_can_run_code_during_exam_when_enabled_and_lecturer_can_toggle_it(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $lecturer = User::factory()->lecturer()->create();
        $ta = User::factory()->ta()->create();
        $student = User::factory()->student()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $problem = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'exam-run-prob',
            'title' => 'Exam Run Problem',
            'statement_md' => 'Double the input.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);
        $unattached = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'other-prob',
            'title' => 'Other Problem',
            'statement_md' => 'Not in exam.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);

        $course = Course::create(['code' => 'IF205', 'name' => 'Exam Run Course']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'A',
            'join_code' => 'RUNEXAM1',
        ]);
        $classroom->members()->attach([
            $ta->id => ['role' => 'ta'],
            $student->id => ['role' => 'student'],
        ]);

        $exam = $classroom->labSessions()->create([
            'title' => 'Midterm With Run Code',
            'mode' => SessionMode::Exam,
            'starts_at' => now()->addMinutes(10),
            'ends_at' => now()->addHours(2),
            'feedback_policy' => FeedbackPolicy::SampleOnly,
            'allow_custom_run' => true,
            'submission_cooldown_sec' => 15,
            'is_published' => true,
        ]);
        $exam->sessionProblems()->create([
            'problem_id' => $problem->id,
            'label' => 'A',
            'order_index' => 1,
            'max_points' => 100,
        ]);

        Http::fake([
            'http://judge0-test:2358/submissions?base64_encoded=true&wait=true' => Http::response([
                'status' => ['id' => 3, 'description' => 'Accepted'],
                'stdout' => base64_encode("42\n"),
                'stderr' => null,
                'compile_output' => null,
                'time' => '0.012',
                'memory' => 2048,
            ], 200),
        ]);

        // Blocked before exam starts
        $this->actingAs($student)->postJson(route('student.ide.run', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main(){return 0;}',
            'stdin' => "21\n",
        ])->assertForbidden();

        // Start exam -> student can run code with custom input
        $exam->update(['starts_at' => now()->subMinutes(5)]);

        // Unattached problem returns 404
        $this->actingAs($student)->postJson(route('student.ide.run', [$exam, $unattached]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main(){return 0;}',
            'stdin' => "21\n",
        ])->assertNotFound();

        $this->actingAs($student)->postJson(route('student.ide.run', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => '#include <iostream>\nint main(){int x; std::cin>>x; std::cout<<x*2<<"\\n";}',
            'stdin' => "21\n",
        ])
            ->assertOk()
            ->assertJson([
                'verdict' => 'AC',
                'stdout' => "42\n",
            ]);

        // TA & student cannot toggle Run Code
        $this->actingAs($ta)->patch(route('staff.sessions.custom-run.toggle', $exam))->assertForbidden();
        $this->actingAs($student)->patch(route('staff.sessions.custom-run.toggle', $exam))->assertForbidden();

        // Lecturer disables Run Code -> student gets 403
        $this->actingAs($lecturer)->patch(route('staff.sessions.custom-run.toggle', $exam))->assertRedirect();
        $this->assertFalse($exam->fresh()->allow_custom_run);

        $this->actingAs($student)->postJson(route('student.ide.run', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main(){return 0;}',
        ])->assertForbidden();

        // Lecturer re-enables Run Code -> student can run code again
        $this->actingAs($lecturer)->patch(route('staff.sessions.custom-run.toggle', $exam))->assertRedirect();
        $this->assertTrue($exam->fresh()->allow_custom_run);

        $this->actingAs($student)->postJson(route('student.ide.run', [$exam, $problem]), [
            'language_id' => $cpp->id,
            'source_code' => 'int main(){return 0;}',
            'stdin' => "21\n",
        ])->assertOk();
    }
}
