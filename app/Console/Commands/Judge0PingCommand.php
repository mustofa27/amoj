<?php

namespace App\Console\Commands;

use App\Services\Judge0\CodeRunnerInterface;
use App\Services\Judge0\Judge0Client;
use Illuminate\Console\Command;
use Throwable;

class Judge0PingCommand extends Command
{
    protected $signature = 'judge0:ping {--smoke-test : Compile and run a C++ A+B sanity check}';

    protected $description = 'Verify connectivity and optional C++ execution against the configured code runner';

    public function handle(CodeRunnerInterface $judge0): int
    {
        $driver = (string) config('judge0.driver', 'judge0');
        $target = $driver === 'local' ? 'local GCC/G++ runner' : config('judge0.base_url');
        $this->info("Checking code runner ({$driver}) at {$target} ...");

        try {
            $about = $judge0->about();
            $version = $about['version'] ?? 'unknown';
            $this->components->twoColumnDetail('Judge0 Connectivity', "<fg=green>ONLINE</> (v{$version})");
        } catch (Throwable $e) {
            $this->components->twoColumnDetail('Judge0 Connectivity', '<fg=red>UNREACHABLE</>');
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $this->option('smoke-test')) {
            return self::SUCCESS;
        }

        $this->info('Running C++ (GCC) A+B smoke test...');

        try {
            $source = "#include <iostream>\nusing namespace std;\nint main(){ long long a,b; if(cin>>a>>b) cout<<(a+b)<<\"\\n\"; return 0; }\n";
            $result = $judge0->runSingle(
                languageId: 54,
                sourceCode: $source,
                stdin: "19 23\n",
                cpuTimeLimit: 2.0,
                memoryLimitKb: 262144,
                compilerOptions: '-O2 -std=c++17',
            );

            $matched = $result->isAccepted() && Judge0Client::outputsMatch($result->stdout, '42');
            $statusColor = $matched ? 'green' : 'red';
            $this->components->twoColumnDetail('Smoke Test Verdict', "<fg={$statusColor}>{$result->verdict}</> ({$result->statusDescription})");
            $this->components->twoColumnDetail('Runtime / Memory', ($result->timeMs ?? 0).' ms / '.($result->memoryKb ?? 0).' KB');

            if (! $matched) {
                $this->error('Expected stdout "42", got: '.json_encode($result->stdout));
                if ($result->compileOutput) {
                    $this->line($result->compileOutput);
                }

                return self::FAILURE;
            }

            $this->info('Judge0 CE sandbox compiled and executed C++ successfully.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Smoke test failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
