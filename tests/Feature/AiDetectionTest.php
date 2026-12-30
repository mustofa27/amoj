<?php

namespace Tests\Feature;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Models\AiDetectionReport;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\LabSession;
use App\Models\Language;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use App\Services\AiDetection\AiUsageAnalyzer;
use App\Services\AiDetection\EditorTelemetry;
use App\Services\AiDetection\SubmissionHistoryAnalyzer;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AiDetectionTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = <<<'CPP'
#include <iostream>
using namespace std;
int main() {
    int count;
    cin >> count;
    long long total = 0;
    for (int i = 0; i < count; i++) {
        long long value;
        cin >> value;
        if (value % 2 == 0) total += value;
    }
    cout << total << endl;
    return 0;
}
CPP;

    private User $lecturer;

    private User $student;

    private LabSession $session;

    private Problem $problem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
        Queue::fake();

        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->student()->create(['nim' => '2501001', 'name' => 'Alice']);
        $this->problem = Problem::create([
            'author_id' => $this->lecturer->id,
            'slug' => 'even-sum',
            'title' => 'Even Sum',
            'statement_md' => 'Sum the even numbers.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);
        $classroom = Classroom::create([
            'course_id' => Course::create(['code' => 'IF101', 'name' => 'Algorithms'])->id,
            'lecturer_id' => $this->lecturer->id,
            'semester' => '2026',
            'name' => 'IF-A',
            'join_code' => 'AIDT1234',
        ]);
        $classroom->members()->attach($this->student->id, ['role' => 'student']);
        $this->session = $this->makeSession($classroom);
    }

    private function makeSession(Classroom $classroom): LabSession
    {
        $session = $classroom->labSessions()->create([
            'title' => 'Exam',
            'mode' => SessionMode::Exam,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'feedback_policy' => FeedbackPolicy::Full,
            'submission_cooldown_sec' => 0,
            'is_published' => true,
        ]);
        $session->sessionProblems()->create([
            'problem_id' => $this->problem->id,
            'label' => 'A',
            'order_index' => 1,
            'max_points' => 100,
        ]);

        return $session;
    }

    private function telemetry(array $overrides = []): array
    {
        return [
            'loaded_chars' => 0,
            'typed_chars' => 0,
            'internal_chars' => 0,
            'external_chars' => 0,
            'external_count' => 0,
            'active_ms' => 0,
            'away_count' => 0,
            'away_ms' => 0,
            'external_inserts' => [],
            ...$overrides,
        ];
    }

    private function pasted(string $text, ?int $afterReturn = 3): array
    {
        return $this->telemetry([
            'external_chars' => strlen($text),
            'external_count' => 1,
            'external_inserts' => [[
                'text' => $text,
                'chars' => strlen($text),
                'seconds_before_submit' => 30,
                'seconds_after_return' => $afterReturn,
            ]],
        ]);
    }

    private function submit(mixed $telemetry, string $code = self::CODE)
    {
        return $this->actingAs($this->student)->postJson(
            route('student.ide.submit', [$this->session, $this->problem]),
            [
                'language_id' => Language::where('slug', 'cpp-gpp')->value('id'),
                'source_code' => $code,
                'telemetry' => $telemetry,
            ],
        );
    }

    private function analyze(?array $telemetry, string $code = self::CODE, array $known = []): array
    {
        return (new AiUsageAnalyzer)->analyze($code, EditorTelemetry::sanitize($telemetry), $known);
    }

    public function test_typed_solution_scores_zero(): void
    {
        $result = $this->analyze($this->telemetry(['typed_chars' => 330, 'active_ms' => 240000]));

        $this->assertSame(0, $result['score']);
        $this->assertSame([], $result['signals']);
    }

    public function test_solution_pasted_after_returning_scores_high(): void
    {
        $result = $this->analyze($this->pasted(self::CODE));

        $this->assertSame('high', $result['level']);
        $this->assertSame(['external_insert', 'insert_after_return'], array_column($result['signals'], 'key'));
    }

    public function test_renaming_variables_does_not_hide_a_paste(): void
    {
        $edited = str_replace(['count', 'total', 'value'], ['n', 'sum', 'x'], self::CODE);
        $result = $this->analyze([...$this->pasted(self::CODE), 'typed_chars' => 20], $edited);

        $this->assertContains('external_insert', array_column($result['signals'], 'key'));
        $this->assertNotSame('low', $result['level']);
    }

    public function test_pasting_provided_text_is_ignored(): void
    {
        $result = $this->analyze($this->pasted(self::CODE), self::CODE, [self::CODE]);

        $this->assertSame(0, $result['score']);
    }

    public function test_chatbot_wording_is_found_even_if_removed_before_submitting(): void
    {
        $result = $this->analyze($this->pasted("Here's the complete solution:\n```cpp\n".self::CODE."\n```"));

        $this->assertContains('chat_residue', array_column($result['signals'], 'key'));
    }

    public function test_code_without_matching_activity_and_robotic_typing_are_reported(): void
    {
        $unexplained = $this->analyze($this->telemetry(['typed_chars' => 5, 'active_ms' => 1000]));
        $this->assertSame(['unexplained_code'], array_column($unexplained['signals'], 'key'));

        $fast = $this->analyze($this->telemetry(['typed_chars' => 400, 'active_ms' => 4000]));
        $this->assertSame(['typing_speed'], array_column($fast['signals'], 'key'));
    }

    public function test_submission_is_scored_without_revealing_it_to_the_student(): void
    {
        $response = $this->submit($this->pasted(self::CODE))->assertCreated();

        $this->assertSame('high', AiDetectionReport::firstOrFail()->level);
        $this->assertStringNotContainsString('external_insert', $response->getContent());
        $this->assertArrayNotHasKey('ai_detection_report', $response->json('submission'));
    }

    public function test_missing_or_malformed_activity_never_blocks_a_submission(): void
    {
        foreach ([null, 'garbage', ['typed_chars' => ['x'], 'active_ms' => -5, 'external_inserts' => [1, ['text' => []]]]] as $bad) {
            $this->submit($bad)->assertCreated();
        }

        $this->assertSame(3, AiDetectionReport::count());
        $this->assertSame('no_activity', AiDetectionReport::firstOrFail()->signals[0]['key']);
    }

    public function test_detection_can_be_disabled(): void
    {
        config(['ai_detection.enabled' => false]);

        $this->submit($this->pasted(self::CODE))->assertCreated();
        $this->assertSame(0, AiDetectionReport::count());
    }

    public function test_staff_review_flow_and_gradebook(): void
    {
        $this->submit($this->telemetry(['typed_chars' => 330, 'active_ms' => 240000]))->assertCreated();
        $this->submit($this->pasted(self::CODE))->assertCreated();
        $report = AiDetectionReport::where('level', 'high')->firstOrFail();

        $this->actingAs($this->lecturer)
            ->get(route('staff.sessions.ai-detection.index', $this->session))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Staff/AiDetection/Index')
                ->has('rows', 1)
                ->where('rows.0.id', $report->id)
                ->where('rows.0.attempts', 2));

        $this->get(route('staff.sessions.ai-detection.show', [$this->session, $report]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Staff/AiDetection/Show')
                ->where('report.external_lines', [4, 5, 6, 7, 8, 9, 10, 12])
                ->has('attempts', 2));

        // An automatic score alone must not reach the gradebook
        $csv = $this->get(route('staff.sessions.gradebook.csv', $this->session))->getContent();
        $this->assertMatchesRegularExpression('/2501001,Alice.*,0,0,0,0\s/', $csv);

        $this->patch(route('staff.sessions.ai-detection.review', [$this->session, $report]), [
            'review_status' => 'confirmed',
            'reviewer_notes' => 'Could not explain the loop.',
        ])->assertRedirect();

        $this->assertSame($this->lecturer->id, $report->fresh()->reviewed_by);
        $csv = $this->get(route('staff.sessions.gradebook.csv', $this->session))->getContent();
        $this->assertMatchesRegularExpression('/2501001,Alice.*,0,0,1,0\s/', $csv);
    }

    private function stored(User $user, string $code, int $minute, int $score = 100, ?Problem $problem = null): Submission
    {
        return Submission::create([
            'lab_session_id' => $this->session->id,
            'problem_id' => ($problem ?? $this->problem)->id,
            'user_id' => $user->id,
            'language_id' => Language::where('slug', 'cpp-gpp')->value('id'),
            'source_code' => $code,
            'source_sha256' => hash('sha256', $code),
            'status' => 'completed',
            'verdict' => $score === 100 ? 'AC' : 'WA',
            'total_score' => $score,
            'submitted_at' => $this->session->starts_at->copy()->addMinutes($minute),
        ]);
    }

    private function scan(): void
    {
        $this->actingAs($this->lecturer)
            ->post(route('staff.sessions.ai-detection.scan', $this->session))
            ->assertRedirect();
    }

    private function signalKeys(Submission $submission): array
    {
        return array_column(AiDetectionReport::where('submission_id', $submission->id)->firstOrFail()->signals, 'key');
    }

    public function test_past_exam_can_be_checked_without_penalising_missing_activity(): void
    {
        $normal = $this->stored($this->student, self::CODE, 30);
        $this->scan();

        $report = AiDetectionReport::firstOrFail();
        $this->assertSame($normal->id, $report->submission_id);
        $this->assertSame(0, $report->score);
    }

    public function test_past_exam_evidence_is_found_and_decisions_survive_a_new_check(): void
    {
        $modern = <<<'CPP'
#include <iostream>
#include <vector>
#include <numeric>
int main() {
    size_t count = 0;
    std::cin >> count;
    std::vector<long long> values(count);
    for (auto& value : values) std::cin >> value;
    const auto addEven = [](long long sum, long long value) { return value % 2 == 0 ? sum + value : sum; };
    std::cout << std::accumulate(values.begin(), values.end(), 0LL, addEven);
}
CPP;
        $failed = "int main(){\nint a,b,c;\ncin>>a>>b;\nc=a+b;\nif(c%2==0){\ncout<<c;\n}\nfor(int i=0;i<a;i++){\nc=c+i*b;\nif(c>1000) c=c-1000;\ncout<<c<<endl;\n}\n}";
        for ($i = 0; $i < 6; $i++) {
            $peer = User::factory()->student()->create();
            $this->stored($peer, self::CODE, 20, 0);
            $this->stored($peer, self::CODE, 30);
        }
        $this->stored($this->student, $failed, 2, 0);
        $suspect = $this->stored($this->student, $modern, 3);

        $this->scan();

        $this->assertEqualsCanonicalizing(['fast_solution', 'sudden_rewrite', 'rare_constructs'], $this->signalKeys($suspect));
        $report = AiDetectionReport::where('submission_id', $suspect->id)->firstOrFail();
        $this->assertSame('high', $report->level);
        $this->assertSame(1, AiDetectionReport::where('level', '!=', 'low')->count());

        $report->update(['review_status' => 'cleared', 'reviewer_notes' => 'Explained it well.']);
        $this->scan();
        $this->assertSame('cleared', $report->fresh()->review_status);
        $this->assertSame('Explained it well.', $report->fresh()->reviewer_notes);
        $this->assertSame(14, AiDetectionReport::count());
    }

    public function test_submitting_several_finished_problems_at_once_is_not_fast(): void
    {
        $second = Problem::create([...$this->problem->only(['author_id', 'statement_md', 'time_limit_ms', 'memory_limit_kb']), 'difficulty' => 'basic', 'slug' => 'two', 'title' => 'Two']);
        $this->stored($this->student, self::CODE, 40);
        $last = $this->stored($this->student, str_replace(['total', 'value'], ['answer', 'item'], self::CODE), 40, 100, $second);
        $this->scan();

        $this->assertSame([], $this->signalKeys($last));
    }

    public function test_recorded_activity_still_counts_after_a_check(): void
    {
        $this->submit($this->pasted(self::CODE))->assertCreated();
        $this->submit(null)->assertCreated();
        $this->scan();

        [$pasted, $silent] = Submission::orderBy('id')->get()->all();
        $this->assertContains('external_insert', $this->signalKeys($pasted));
        $this->assertContains('no_activity', $this->signalKeys($silent));
    }

    public function test_style_first_try_and_comment_criteria(): void
    {
        $history = new SubmissionHistoryAnalyzer;
        $usual = "int main()\n{\n\tint a, b;\n\ta=1;\n\tb=a;\n\tcout << a << endl;\n}";
        $different = "int solve() {\n    int counter = 0;\n    int maximum = counter;\n    std::cout << maximum;\n}";

        $this->assertSame('style_shift', $history->styleShift($different, [$usual, $usual], [])['key']);
        $this->assertNull($history->styleShift($usual, [$usual, $usual], []));
        $this->assertNull($history->styleShift($different, [$usual], []));

        $this->assertSame('first_try_full', $history->firstTry(true, [false, false, false, false, true])['key']);
        $this->assertNull($history->firstTry(true, [true, true, false, false, false]));
        $this->assertNull($history->firstTry(true, [false, false]));

        $commented = "// Function to add numbers\n// Time complexity: O(n)\n".self::CODE;
        $this->assertSame(['tutorial_comments'], array_column($this->analyze(
            $this->telemetry(['typed_chars' => 400, 'active_ms' => 240000]), $commented)['signals'], 'key'));
    }

    public function test_reports_are_limited_to_staff_of_the_class(): void
    {
        $this->submit($this->pasted(self::CODE))->assertCreated();
        $report = AiDetectionReport::firstOrFail();
        $urls = [
            route('staff.sessions.ai-detection.index', $this->session),
            route('staff.sessions.ai-detection.show', [$this->session, $report]),
        ];

        foreach ([$this->student, User::factory()->create(['role' => 'ta'])] as $outsider) {
            foreach ($urls as $url) {
                $this->actingAs($outsider)->get($url)->assertForbidden();
            }
            $this->post(route('staff.sessions.ai-detection.scan', $this->session))->assertForbidden();
            $this->patch(route('staff.sessions.ai-detection.review', [$this->session, $report]), ['review_status' => 'cleared'])
                ->assertForbidden();
        }

        $other = $this->makeSession($this->session->classroom);
        $this->actingAs($this->lecturer)
            ->get(route('staff.sessions.ai-detection.show', [$other, $report]))
            ->assertNotFound();
    }
}
