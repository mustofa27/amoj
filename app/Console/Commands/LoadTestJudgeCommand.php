<?php

namespace App\Console\Commands;

use App\Services\Judge0\CodeRunnerInterface;
use Illuminate\Console\Command;
use Throwable;

class LoadTestJudgeCommand extends Command
{
    protected $signature = 'amoj:load-test
        {--count=80 : Number of simulated concurrent student C++ submissions}
        {--batch-size=20 : Judge0 batch chunk size (max 30)}';

    protected $description = 'Simulate a burst of concurrent student C++ submissions against Judge0 CE and report latency';

    public function handle(CodeRunnerInterface $judge0): int
    {
        $count = max(1, min(300, (int) $this->option('count')));
        $batchSize = max(1, min(30, (int) $this->option('batch-size')));

        $this->info("Simulating {$count} concurrent C++ submissions against ".config('judge0.base_url').' ...');

        $source = "#include <iostream>\nusing namespace std;\nint main(){ long long a,b; if(cin>>a>>b) cout<<(a+b)<<\"\\n\"; return 0; }\n";

        $startedAt = microtime(true);
        $tokens = [];

        try {
            $remaining = $count;
            $idx = 1;
            while ($remaining > 0) {
                $chunkSize = min($batchSize, $remaining);
                $payload = [];
                for ($k = 0; $k < $chunkSize; $k++) {
                    $a = $idx;
                    $b = $idx * 2;
                    $payload[] = [
                        'language_id' => 54,
                        'source_code' => $source,
                        'stdin' => "{$a} {$b}\n",
                        'cpu_time_limit' => 2.0,
                        'memory_limit' => 262144,
                        'compiler_options' => '-O2 -std=c++17',
                    ];
                    $idx++;
                }

                $tokens = array_merge($tokens, $judge0->submitBatch($payload));
                $remaining -= $chunkSize;
            }
        } catch (Throwable $e) {
            $this->error('Failed to submit load-test burst: '.$e->getMessage());

            return self::FAILURE;
        }

        $submitElapsed = round(microtime(true) - $startedAt, 2);
        $this->components->twoColumnDetail('Submissions Enqueued', count($tokens)." in {$submitElapsed}s");

        $passed = 0;
        $failed = 0;
        $runtimesMs = [];
        $pendingTokens = $tokens;
        $maxPolls = 120;

        for ($poll = 1; $poll <= $maxPolls && $pendingTokens !== []; $poll++) {
            $stillPending = [];

            foreach (array_chunk($pendingTokens, $batchSize) as $tokenChunk) {
                $results = $judge0->fetchBatch($tokenChunk);
                foreach ($results as $res) {
                    if ($res->isPending()) {
                        if ($res->token) {
                            $stillPending[] = $res->token;
                        }

                        continue;
                    }

                    if ($res->isAccepted()) {
                        $passed++;
                    } else {
                        $failed++;
                    }

                    if ($res->timeMs !== null) {
                        $runtimesMs[] = $res->timeMs;
                    }
                }
            }

            $pendingTokens = $stillPending;
            if ($pendingTokens !== []) {
                usleep(500_000);
            }
        }

        $totalElapsed = max(0.01, microtime(true) - $startedAt);
        sort($runtimesMs);
        $p95 = $runtimesMs !== [] ? $runtimesMs[(int) floor((count($runtimesMs) - 1) * 0.95)] : 0;
        $avgMs = $runtimesMs !== [] ? round(array_sum($runtimesMs) / count($runtimesMs), 1) : 0;

        $this->components->twoColumnDetail('Completed / Passed / Failed', ($passed + $failed)." / <fg=green>{$passed}</> / <fg=red>{$failed}</>");
        $this->components->twoColumnDetail('Wall Time / Throughput', round($totalElapsed, 2).'s ('.round(($passed + $failed) / $totalElapsed, 2).' sub/s)');
        $this->components->twoColumnDetail('Execution Runtime (Avg / P95)', "{$avgMs} ms / {$p95} ms");

        if ($pendingTokens !== [] || $failed > 0) {
            $this->warn('Some submissions failed or timed out in queue. Consider increasing COUNT in docker/judge0/judge0.conf.');

            return self::FAILURE;
        }

        $this->info('Load test passed with zero dropped jobs.');

        return self::SUCCESS;
    }
}
