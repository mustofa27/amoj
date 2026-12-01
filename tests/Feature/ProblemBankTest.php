<?php

namespace Tests\Feature;

use App\Enums\ValidationStatus;
use App\Models\Language;
use App\Models\Problem;
use App\Models\User;
use App\Services\Judge0\Judge0Client;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ProblemBankTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(LanguageSeeder::class);
    }

    public function test_students_cannot_access_staff_problem_bank(): void
    {
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get(route('staff.problems.index'))
            ->assertForbidden();
    }

    public function test_lecturer_can_create_problem_and_import_zip_test_cases(): void
    {
        $lecturer = User::factory()->lecturer()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $response = $this->actingAs($lecturer)->post(route('staff.problems.store'), [
            'title' => 'Two Sum Practicum',
            'difficulty' => 'basic',
            'topic_tags' => 'Loops, Arrays',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
            'statement_md' => 'Given $A$ and $B$, print $A + B$.',
            'reference_language_id' => $cpp->id,
            'reference_code' => "#include <iostream>\nint main(){return 0;}",
        ]);

        $problem = Problem::where('slug', 'two-sum-practicum')->firstOrFail();
        $response->assertRedirect(route('staff.problems.show', $problem));

        // Auto-scaffolded Sample + Main subtask
        $this->assertCount(2, $problem->subtasks);
        $mainSubtask = $problem->subtasks()->where('is_sample', false)->firstOrFail();

        // Build a real ZIP archive with .in/.out, .in/.ans, __MACOSX noise, and an orphan .in
        $zipPath = tempnam(sys_get_temp_dir(), 'amoj_tc_').'.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('02.in', "10 20\n");
        $zip->addFromString('02.ans', "30\n");
        $zip->addFromString('01.in', "1 2\n");
        $zip->addFromString('01.out', "3\n");
        $zip->addFromString('03.in', "orphan\n");
        $zip->addFromString('__MACOSX/._01.in', 'junk');
        $zip->close();

        $upload = new UploadedFile($zipPath, 'cases.zip', 'application/zip', null, true);

        $this->actingAs($lecturer)
            ->post(route('staff.problems.subtasks.test-cases.zip', [$problem, $mainSubtask]), [
                'zip_file' => $upload,
                'replace_existing' => false,
            ])
            ->assertRedirect();

        @unlink($zipPath);

        $cases = $mainSubtask->fresh()->testCases;
        $this->assertCount(2, $cases);
        // Natural sort order: 01 before 02
        $this->assertSame('01', $cases[0]->name);
        $this->assertSame('02', $cases[1]->name);
        $this->assertSame("1 2\n", $cases[0]->readInput());
        $this->assertSame("30\n", $cases[1]->readExpectedOutput());
    }

    public function test_reference_validator_marks_problem_valid_and_enables_publish(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $lecturer = User::factory()->lecturer()->create();
        $ta = User::factory()->ta()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $problem = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'validate-me',
            'title' => 'Validate Me',
            'statement_md' => 'Add two numbers.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
            'validation_status' => ValidationStatus::Unverified,
            'is_published' => false,
        ]);

        $subtask = $problem->subtasks()->create([
            'order_index' => 1,
            'name' => 'Subtask 1',
            'points' => 100,
            'is_sample' => false,
        ]);

        // Add manual case via controller
        $this->actingAs($lecturer)->post(
            route('staff.problems.subtasks.test-cases.store', [$problem, $subtask]),
            [
                'name' => 'case_1',
                'input' => "7 8\n",
                'expected_output' => "15\n",
            ]
        )->assertRedirect();

        // Cannot publish before validation succeeds
        $this->actingAs($lecturer)
            ->patch(route('staff.problems.publish', $problem))
            ->assertSessionHas('error');
        $this->assertFalse($problem->fresh()->is_published);

        // Mock Judge0 batch AC response
        Http::fake([
            'http://judge0-test:2358/submissions/batch?base64_encoded=true' => Http::response([
                ['token' => 'val-tok-1'],
            ], 201),
            'http://judge0-test:2358/submissions/batch?tokens=val-tok-1*' => Http::response([
                'submissions' => [
                    [
                        'token' => 'val-tok-1',
                        'status' => ['id' => 3, 'description' => 'Accepted'],
                        'stdout' => base64_encode("15\n"),
                        'time' => '0.025',
                        'memory' => 3072,
                    ],
                ],
            ], 200),
        ]);

        // TA is allowed to run reference validation
        $this->actingAs($ta)
            ->post(route('staff.problems.validate', $problem), [
                'reference_language_id' => $cpp->id,
                'reference_code' => "#include <iostream>\nint main(){int a,b;std::cin>>a>>b;std::cout<<a+b;}\n",
            ])
            ->assertRedirect();

        $problem->refresh();
        $this->assertSame(ValidationStatus::Valid, $problem->validation_status);
        $this->assertTrue($problem->validation_report['all_passed']);
        $this->assertSame(25, $problem->validation_report['max_time_ms']);
        $this->assertEquals(40.0, $problem->validation_report['safety_margin']);

        // TA cannot publish or delete (Lecturer-only via ProblemPolicy)
        $this->actingAs($ta)->patch(route('staff.problems.publish', $problem))->assertForbidden();
        $this->actingAs($ta)->delete(route('staff.problems.destroy', $problem))->assertForbidden();

        // Lecturer can publish once valid
        $this->actingAs($lecturer)
            ->patch(route('staff.problems.publish', $problem))
            ->assertSessionHas('success');
        $this->assertTrue($problem->fresh()->is_published);

        // Adding another test case automatically invalidates verification status
        $this->actingAs($lecturer)->post(
            route('staff.problems.subtasks.test-cases.store', [$problem, $subtask]),
            [
                'name' => 'case_2',
                'input' => "1 1\n",
                'expected_output' => "2\n",
            ]
        )->assertRedirect();

        $this->assertSame(ValidationStatus::Unverified, $problem->fresh()->validation_status);
    }

    public function test_reference_validator_records_wrong_answer_failure(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        $lecturer = User::factory()->lecturer()->create();
        $cpp = Language::where('slug', 'cpp-gpp')->firstOrFail();

        $problem = Problem::create([
            'author_id' => $lecturer->id,
            'slug' => 'bad-ref',
            'title' => 'Bad Ref',
            'statement_md' => 'Test WA.',
            'difficulty' => 'basic',
            'time_limit_ms' => 1000,
            'memory_limit_kb' => 262144,
        ]);

        $subtask = $problem->subtasks()->create([
            'order_index' => 1,
            'name' => 'Subtask 1',
            'points' => 100,
        ]);

        $this->actingAs($lecturer)->post(
            route('staff.problems.subtasks.test-cases.store', [$problem, $subtask]),
            [
                'name' => 'case_1',
                'input' => "2 2\n",
                'expected_output' => "4\n",
            ]
        );

        Http::fake([
            'http://judge0-test:2358/submissions/batch?base64_encoded=true' => Http::response([
                ['token' => 'wa-tok-1'],
            ], 201),
            'http://judge0-test:2358/submissions/batch?tokens=wa-tok-1*' => Http::response([
                'submissions' => [
                    [
                        'token' => 'wa-tok-1',
                        'status' => ['id' => 3, 'description' => 'Accepted'],
                        'stdout' => base64_encode("5\n"),
                        'time' => '0.010',
                        'memory' => 2048,
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($lecturer)->post(route('staff.problems.validate', $problem), [
            'reference_language_id' => $cpp->id,
            'reference_code' => "#include <iostream>\nint main(){std::cout<<5;}\n",
        ]);

        $problem->refresh();
        $this->assertSame(ValidationStatus::Failed, $problem->validation_status);
        $this->assertFalse($problem->validation_report['all_passed']);
        $this->assertSame('WA', $problem->validation_report['subtasks'][0]['cases'][0]['verdict']);
    }
}
