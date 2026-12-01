<?php

namespace App\Console\Commands;

use App\Services\Judge0\CodeRunnerInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AmojHealthCommand extends Command
{
    protected $signature = 'amoj:health {--strict : Exit non-zero if Judge0 or Dolos is unreachable}';

    protected $description = 'Run pre-exam operational health checks across DB, storage, Judge0 CE, and Dolos';

    public function handle(CodeRunnerInterface $judge0): int
    {
        $this->info('AMOJ Pre-Exam Operational Health Check');
        $hasCriticalFailure = false;
        $hasExternalFailure = false;

        // 1. Database
        try {
            DB::select('SELECT 1');
            $driver = config('database.default');
            $this->components->twoColumnDetail('Database', "<fg=green>OK</> ({$driver})");
        } catch (Throwable $e) {
            $this->components->twoColumnDetail('Database', '<fg=red>FAIL</> '.$e->getMessage());
            $hasCriticalFailure = true;
        }

        // 2. Test-case storage writability
        try {
            $probe = 'testcases/.health_probe';
            Storage::disk('local')->put($probe, 'ok');
            Storage::disk('local')->delete($probe);
            $this->components->twoColumnDetail('Test Case Storage', '<fg=green>WRITABLE</>');
        } catch (Throwable $e) {
            $this->components->twoColumnDetail('Test Case Storage', '<fg=red>FAIL</> '.$e->getMessage());
            $hasCriticalFailure = true;
        }

        // 3. Queue & Cache drivers
        $this->components->twoColumnDetail(
            'Queue / Cache',
            config('queue.default').' / '.config('cache.default')
        );

        // 4. Judge0 CE
        try {
            $about = $judge0->about();
            $version = $about['version'] ?? 'unknown';
            $this->components->twoColumnDetail('Judge0 CE Sandbox', "<fg=green>ONLINE</> (v{$version})");
        } catch (Throwable $e) {
            $this->components->twoColumnDetail('Judge0 CE Sandbox', '<fg=yellow>UNREACHABLE</> ('.config('judge0.base_url').')');
            $hasExternalFailure = true;
        }

        // 5. Plagiarism Engine
        $plagDriver = (string) config('plagiarism.driver', 'token');
        if ($plagDriver === 'dolos') {
            try {
                $resp = Http::baseUrl((string) config('plagiarism.dolos.base_url'))
                    ->timeout(5)
                    ->get('/health')
                    ->throw()
                    ->json();
                $status = $resp['status'] ?? 'ok';
                $this->components->twoColumnDetail('Plagiarism (Dolos AST)', "<fg=green>ONLINE</> ({$status})");
            } catch (Throwable $e) {
                $this->components->twoColumnDetail('Plagiarism (Dolos AST)', '<fg=yellow>UNREACHABLE</> ('.config('plagiarism.dolos.base_url').')');
                $hasExternalFailure = true;
            }
        } else {
            $this->components->twoColumnDetail('Plagiarism Engine', '<fg=green>READY</> (Built-in C/C++ Winnowing)');
        }

        if ($hasCriticalFailure || ($this->option('strict') && $hasExternalFailure)) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
