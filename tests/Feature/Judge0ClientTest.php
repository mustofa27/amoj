<?php

namespace Tests\Feature;

use App\Services\Judge0\Judge0Client;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Judge0ClientTest extends TestCase
{
    public function test_run_single_encodes_base64_and_decodes_result(): void
    {
        config([
            'judge0.base_url' => 'http://judge0-test:2358',
            'judge0.auth_header' => 'X-Auth-Token',
            'judge0.auth_token' => 'test-secret',
        ]);

        Http::fake([
            'http://judge0-test:2358/submissions*' => Http::response([
                'token' => 'tok-123',
                'status' => ['id' => 3, 'description' => 'Accepted'],
                'stdout' => base64_encode("42\n"),
                'stderr' => null,
                'compile_output' => null,
                'time' => '0.014',
                'memory' => 3480,
            ], 200),
        ]);

        $client = Judge0Client::fromConfig();
        $result = $client->runSingle(54, 'int main(){}', "19 23\n");

        $this->assertTrue($result->isAccepted());
        $this->assertSame('AC', $result->verdict);
        $this->assertSame("42\n", $result->stdout);
        $this->assertSame(14, $result->timeMs);
        $this->assertSame(3480, $result->memoryKb);

        Http::assertSent(function ($request) {
            return $request->hasHeader('X-Auth-Token', 'test-secret')
                && $request['language_id'] === 54
                && $request['source_code'] === base64_encode('int main(){}')
                && $request['stdin'] === base64_encode("19 23\n");
        });
    }

    public function test_batch_submission_and_fetch_work_end_to_end(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);

        Http::fake([
            'http://judge0-test:2358/submissions/batch?base64_encoded=true' => Http::response([
                ['token' => 't1'],
                ['token' => 't2'],
            ], 201),
            'http://judge0-test:2358/submissions/batch?tokens=t1%2Ct2*' => Http::response([
                'submissions' => [
                    [
                        'token' => 't1',
                        'status' => ['id' => 3, 'description' => 'Accepted'],
                        'stdout' => base64_encode("10\n"),
                        'time' => '0.010',
                        'memory' => 2048,
                    ],
                    [
                        'token' => 't2',
                        'status' => ['id' => 5, 'description' => 'Time Limit Exceeded'],
                        'stdout' => null,
                        'time' => '2.001',
                        'memory' => 4096,
                    ],
                ],
            ], 200),
        ]);

        $client = Judge0Client::fromConfig();
        $tokens = $client->submitBatch([
            ['language_id' => 54, 'source_code' => 'code', 'stdin' => "5 5\n"],
            ['language_id' => 54, 'source_code' => 'code', 'stdin' => "9 9\n"],
        ]);

        $this->assertSame(['t1', 't2'], $tokens);

        $results = $client->fetchBatch($tokens);
        $this->assertCount(2, $results);
        $this->assertSame('AC', $results[0]->verdict);
        $this->assertSame('TLE', $results[1]->verdict);
    }

    public function test_output_normalization_handles_crlf_and_trailing_spaces(): void
    {
        $this->assertTrue(Judge0Client::outputsMatch("10 20   \r\n30\t\r\n\r\n", "10 20\n30\n"));
        $this->assertFalse(Judge0Client::outputsMatch("10 20\n31", "10 20\n30"));
    }

    public function test_judge0_ping_command_runs_smoke_test(): void
    {
        config(['judge0.base_url' => 'http://judge0-test:2358']);
        $this->app->singleton(Judge0Client::class, fn () => Judge0Client::fromConfig());

        Http::fake([
            'http://judge0-test:2358/about' => Http::response(['version' => '1.13.1'], 200),
            'http://judge0-test:2358/submissions*' => Http::response([
                'token' => 'smoke-1',
                'status' => ['id' => 3, 'description' => 'Accepted'],
                'stdout' => base64_encode("42\n"),
                'time' => '0.012',
                'memory' => 3200,
            ], 200),
        ]);

        $this->artisan('judge0:ping --smoke-test')
            ->assertExitCode(0);
    }
}
