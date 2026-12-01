<?php

namespace Tests\Feature;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Language;
use App\Models\PlagiarismPair;
use App\Models\PlagiarismRun;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use App\Services\Plagiarism\DolosHttpAnalyzer;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlagiarismAndGradebookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
    }

    public function test_token_plagiarism_scan_detects_variable_renamed_copy_and_exports_gradebook_csv(): void
    {
        config(['plagiarism.driver' => 'token']);

        $lecturer = User::factory()->lecturer()->create();
        $studentA = User::factory()->student()->create(['nim' => '2501001', 'name' => 'Alice']);
        $studentB = User::factory()->student()->create(['nim' => '2501002', 'name' => 'Bob']);
        $studentC = User::factory()->student()->create(['nim' => '2501003', 'name' => 'Charlie']);
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $problem = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'kadane-plag-test',
            'title' => 'Kadane Test',
            'statement_md' => 'Find max subarray.',
            'difficulty' => 'intermediate',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
            'starter_code' => "#include <iostream>\nusing namespace std;\nint main() {\n    ios::sync_with_stdio(false);\n    cin.tie(nullptr);\n    return 0;\n}\n",
        ]);

        $course = Course::create(['code' => 'IF101', 'name' => 'Algorithms']);
        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $lecturer->id,
            'semester' => '2026',
            'name' => 'IF-A',
            'join_code' => 'PLAG1234',
        ]);
        $classroom->members()->attach([
            $studentA->id => ['role' => 'student'],
            $studentB->id => ['role' => 'student'],
            $studentC->id => ['role' => 'student'],
        ]);

        $session = $classroom->labSessions()->create([
            'title' => 'Lab Plagiarism Check',
            'mode' => SessionMode::Lab,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'feedback_policy' => FeedbackPolicy::Full,
            'is_published' => true,
        ]);
        $session->sessionProblems()->create([
            'problem_id' => $problem->id,
            'label' => 'A',
            'order_index' => 1,
            'max_points' => 100,
        ]);

        $codeA = <<<'CPP'
#include <iostream>
#include <vector>
using namespace std;
int main() {
    int n;
    cin >> n;
    vector<long long> a(n);
    for (int i = 0; i < n; i++) cin >> a[i];
    long long cur = a[0], best = a[0];
    for (int i = 1; i < n; i++) {
        if (cur + a[i] > a[i]) cur = cur + a[i];
        else cur = a[i];
        if (cur > best) best = cur;
    }
    cout << best << "\n";
    return 0;
}
CPP;

        // Same algorithm & structure with renamed identifiers and added comments
        $codeB = <<<'CPP'
#include <iostream>
#include <vector>
using namespace std;
// Totally original code
int main() {
    int len;
    cin >> len;
    vector<long long> vals(len);
    for (int k = 0; k < len; k++) cin >> vals[k];
    long long sumNow = vals[0], maxSoFar = vals[0];
    for (int k = 1; k < len; k++) {
        if (sumNow + vals[k] > vals[k]) sumNow = sumNow + vals[k];
        else sumNow = vals[k];
        if (sumNow > maxSoFar) maxSoFar = sumNow;
    }
    cout << maxSoFar << "\n";
    return 0;
}
CPP;

        // Completely independent prefix-sum C implementation
        $codeC = <<<'CPP'
#include <cstdio>
#include <climits>
int main() {
    int m;
    scanf("%d", &m);
    long long pref = 0, low = 0, ans = LLONG_MIN;
    while (m--) {
        long long x;
        scanf("%lld", &x);
        pref += x;
        if (pref - low > ans) ans = pref - low;
        if (pref < low) low = pref;
    }
    printf("%lld\n", ans);
    return 0;
}
CPP;

        foreach ([[$studentA, $codeA, 100], [$studentB, $codeB, 100], [$studentC, $codeC, 80]] as [$stu, $src, $score]) {
            $session->attendances()->create([
                'user_id' => $stu->id,
                'checked_in_at' => now()->subMinutes(30),
                'ip_address' => '10.10.0.10',
                'status' => 'present',
            ]);
            Submission::create([
                'lab_session_id' => $session->id,
                'problem_id' => $problem->id,
                'user_id' => $stu->id,
                'language_id' => $cpp->id,
                'source_code' => $src,
                'source_sha256' => hash('sha256', $src),
                'status' => 'completed',
                'verdict' => $score === 100 ? 'AC' : 'PA',
                'total_score' => $score,
                'submitted_at' => now()->subMinutes(10),
                'judged_at' => now()->subMinutes(9),
            ]);
        }

        // Students must be blocked from plagiarism & gradebook endpoints
        $this->actingAs($studentA)->get(route('staff.sessions.plagiarism.index', $session))->assertForbidden();
        $this->actingAs($studentA)->get(route('staff.sessions.gradebook.csv', $session))->assertForbidden();

        // Lecturer triggers plagiarism scan
        $this->actingAs($lecturer)
            ->post(route('staff.sessions.plagiarism.run', $session), [
                'problem_id' => $problem->id,
                'threshold_percent' => 65,
            ])
            ->assertRedirect();

        $run = PlagiarismRun::firstOrFail();
        $this->assertSame('completed', $run->status);
        $this->assertSame(3, $run->submissions_analyzed);
        $this->assertSame(1, $run->flagged_pairs_count);

        /** @var PlagiarismPair $pair */
        $pair = $run->pairs()->firstOrFail();
        $this->assertGreaterThanOrEqual(0.85, $pair->similarity_score);
        $this->assertNotEmpty($pair->matched_fragments);

        // Side-by-side compare page renders & lecturer confirms plagiarism
        $this->actingAs($lecturer)
            ->get(route('staff.sessions.plagiarism.compare', [$session, $pair]))
            ->assertOk();

        $this->actingAs($lecturer)
            ->patch(route('staff.sessions.plagiarism.review', [$session, $pair]), [
                'review_status' => 'confirmed',
                'reviewer_notes' => 'Identical control flow with renamed variables.',
            ])
            ->assertRedirect();

        $this->assertSame('confirmed', $pair->fresh()->review_status);

        // Gradebook CSV export includes NIMs, scores, attendance, and confirmed plagiarism count
        $csvResponse = $this->actingAs($lecturer)
            ->get(route('staff.sessions.gradebook.csv', $session))
            ->assertOk();

        $csv = $csvResponse->getContent();
        $this->assertStringContainsString('NIM,"Student Name",Email,Attendance', $csv);
        $this->assertStringContainsString('2501001,Alice', $csv);
        $this->assertStringContainsString('2501002,Bob', $csv);
        $this->assertStringContainsString('2501003,Charlie', $csv);
        // Alice & Bob have 1 confirmed plagiarism incident; Charlie has 0
        $this->assertMatchesRegularExpression('/2501001,Alice.*100,100,100\.0,1,0/', $csv);
        $this->assertMatchesRegularExpression('/2501003,Charlie.*80,100,80\.0,0,0/', $csv);
    }

    public function test_dolos_http_analyzer_calls_sidecar_and_enriches_matched_fragments(): void
    {
        config([
            'plagiarism.dolos.base_url' => 'http://dolos-test:3005',
            'plagiarism.dolos.token' => 'secret-dolos',
        ]);

        Http::fake([
            'http://dolos-test:3005/analyze' => Http::response([
                'engine' => 'dolos',
                'pairs' => [
                    [
                        'submission_a_id' => 10,
                        'submission_b_id' => 20,
                        'similarity_score' => 0.9315,
                        'longest_fragment' => 28,
                        'total_overlap' => 42,
                        'matched_fragments' => [],
                    ],
                ],
            ], 200),
        ]);

        $analyzer = DolosHttpAnalyzer::fromConfig();
        $pairs = $analyzer->analyze([
            ['submission_id' => 10, 'label' => 'A', 'source_code' => "int main(){ int x=0; for(int i=0;i<10;i++) x+=i; return x; }\n"],
            ['submission_id' => 20, 'label' => 'B', 'source_code' => "int main(){ int y=0; for(int j=0;j<10;j++) y+=j; return y; }\n"],
        ], 'cpp', '', 0.60);

        $this->assertCount(1, $pairs);
        $this->assertSame(0.9315, $pairs[0]['similarity_score']);
        $this->assertNotEmpty($pairs[0]['matched_fragments']);

        Http::assertSent(fn ($req) => $req->hasHeader('X-Dolos-Token', 'secret-dolos'));
    }
}
