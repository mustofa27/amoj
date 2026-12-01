<?php

namespace App\Services\Judge0;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Local-development-only C/C++ execution runner using the host's gcc/g++ compiler.
 * Strictly disabled in production — always use JUDGE_DRIVER=judge0 (isolate sandbox) for students.
 */
class LocalGccRunner implements CodeRunnerInterface
{
    /** @var array<string, Judge0Result> */
    private array $memoryResults = [];

    public function __construct(
        private readonly string $gccBinary = 'gcc',
        private readonly string $gppBinary = 'g++',
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            gccBinary: (string) config('judge0.local.gcc_bin', 'gcc'),
            gppBinary: (string) config('judge0.local.gpp_bin', 'g++'),
        );
    }

    public function about(): array
    {
        $this->assertNotProduction();

        $workDir = $this->createWorkDir();

        try {
            $process = $this->withWritableTempDir($workDir, function () use ($workDir): Process {
                $proc = new Process([$this->gppBinary, '--version'], $workDir, $this->buildProcessEnv($workDir));
                $proc->setTimeout(5);
                $proc->run();

                return $proc;
            });

            if (! $process->isSuccessful()) {
                throw new RuntimeException('Local g++ compiler is not available: '.$process->getErrorOutput());
            }

            $firstLine = trim(strtok($process->getOutput(), "\r\n") ?: 'g++');

            return [
                'version' => "local-dev ({$firstLine})",
                'driver' => 'local',
            ];
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    public function runSingle(
        int $languageId,
        string $sourceCode,
        string $stdin = '',
        ?float $cpuTimeLimit = 2.0,
        ?int $memoryLimitKb = 262144,
        ?string $compilerOptions = null,
    ): Judge0Result {
        $this->assertNotProduction();

        $workDir = $this->createWorkDir();

        try {
            $compile = $this->compile($workDir, $languageId, $sourceCode, $compilerOptions);
            if ($compile['error'] !== null) {
                return new Judge0Result(
                    token: 'local-'.Str::random(10),
                    statusId: 6,
                    statusDescription: 'Compilation Error',
                    verdict: 'CE',
                    stdout: null,
                    stderr: null,
                    compileOutput: $compile['error'],
                    timeMs: 0,
                    memoryKb: 0,
                );
            }

            return $this->executeBinary($compile['binary'], $stdin, $cpuTimeLimit ?? 2.0);
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    public function submitBatch(array $submissions): array
    {
        $this->assertNotProduction();

        if ($submissions === []) {
            return [];
        }

        // Compile once per unique (language_id, source_code, compiler_options) in the batch
        $workDir = $this->createWorkDir();
        $compiledCache = [];
        $tokens = [];

        try {
            foreach ($submissions as $index => $item) {
                $token = 'local-'.Str::uuid()->toString();
                $tokens[] = $token;

                $languageId = (int) $item['language_id'];
                $sourceCode = (string) $item['source_code'];
                $compilerOptions = isset($item['compiler_options']) ? (string) $item['compiler_options'] : null;
                $stdin = (string) ($item['stdin'] ?? '');
                $cpuTimeLimit = isset($item['cpu_time_limit']) ? (float) $item['cpu_time_limit'] : 2.0;

                $cacheKey = hash('sha256', $languageId."\0".$sourceCode."\0".($compilerOptions ?? ''));

                if (! isset($compiledCache[$cacheKey])) {
                    $subDir = $workDir.DIRECTORY_SEPARATOR.'b_'.$index;
                    File::ensureDirectoryExists($subDir);
                    $compiledCache[$cacheKey] = $this->compile($subDir, $languageId, $sourceCode, $compilerOptions);
                }

                $compiled = $compiledCache[$cacheKey];

                if ($compiled['error'] !== null) {
                    $result = new Judge0Result(
                        token: $token,
                        statusId: 6,
                        statusDescription: 'Compilation Error',
                        verdict: 'CE',
                        stdout: null,
                        stderr: null,
                        compileOutput: $compiled['error'],
                        timeMs: 0,
                        memoryKb: 0,
                    );
                } else {
                    $result = $this->executeBinary($compiled['binary'], $stdin, $cpuTimeLimit, $token);
                }

                $this->memoryResults[$token] = $result;
                Cache::put("amoj_local_run:{$token}", [
                    'token' => $result->token,
                    'status' => ['id' => $result->statusId, 'description' => $result->statusDescription],
                    'stdout' => $result->stdout,
                    'stderr' => $result->stderr,
                    'compile_output' => $result->compileOutput,
                    'time' => $result->timeMs !== null ? (string) ($result->timeMs / 1000) : null,
                    'memory' => $result->memoryKb,
                ], now()->addMinutes(5));
            }
        } finally {
            File::deleteDirectory($workDir);
        }

        return $tokens;
    }

    public function fetchBatch(array $tokens): array
    {
        $this->assertNotProduction();

        $results = [];
        foreach ($tokens as $token) {
            if (isset($this->memoryResults[$token])) {
                $results[] = $this->memoryResults[$token];

                continue;
            }

            $cached = Cache::get("amoj_local_run:{$token}");
            if (is_array($cached)) {
                $results[] = Judge0Result::fromApiPayload($cached, base64Encoded: false);

                continue;
            }

            $results[] = new Judge0Result(
                token: $token,
                statusId: 13,
                statusDescription: 'Internal Error (Local token expired)',
                verdict: 'IE',
                stdout: null,
                stderr: null,
                compileOutput: null,
                timeMs: null,
                memoryKb: null,
            );
        }

        return $results;
    }

    private function assertNotProduction(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Local GCC runner cannot be used in production. Set JUDGE_DRIVER=judge0.');
        }
    }

    private function createWorkDir(): string
    {
        $dir = storage_path('app/private/local_runner/'.Str::uuid()->toString());
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    private function persistentTempDir(): string
    {
        $dir = storage_path('app/private/local_runner/_tmp');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    /**
     * Ensure GCC/MinGW always has a writable TEMP/TMP/TMPDIR even under XAMPP/Apache or stripped Windows shells.
     *
     * @return array<string, string>
     */
    private function buildProcessEnv(string $workDir): array
    {
        $env = getenv();
        if (! is_array($env)) {
            $env = [];
        }

        $tmpDir = $this->persistentTempDir();

        // Preserve PATH / SystemRoot and force compiler scratch files into our persistent writable temp dir
        $env['TEMP'] = $tmpDir;
        $env['TMP'] = $tmpDir;
        $env['TMPDIR'] = $tmpDir;

        return $env;
    }

    /**
     * Point PHP's TEMP/TMP/TMPDIR to a persistent writable directory so Symfony WindowsPipes & GCC never write to C:\WINDOWS.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withWritableTempDir(string $workDir, callable $callback): mixed
    {
        $tmpDir = $this->persistentTempDir();

        putenv("TEMP={$tmpDir}");
        putenv("TMP={$tmpDir}");
        putenv("TMPDIR={$tmpDir}");

        return $callback();
    }

    /**
     * @return array{binary: string, error: ?string}
     */
    private function compile(string $workDir, int $languageId, string $sourceCode, ?string $compilerOptions): array
    {
        $isC = $languageId === 50;
        $isCpp = $languageId === 54;

        if (! $isC && ! $isCpp) {
            return [
                'binary' => '',
                'error' => "Local dev runner currently supports C (#50) and C++ (#54). Start Judge0 CE via Docker for language #{$languageId}.",
            ];
        }

        $ext = $isC ? 'c' : 'cpp';
        $compiler = $isC ? $this->gccBinary : $this->gppBinary;
        $sourcePath = $workDir.DIRECTORY_SEPARATOR."main.{$ext}";
        $binaryPath = $workDir.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'main.exe' : 'main');

        File::put($sourcePath, $sourceCode);

        $flags = array_values(array_filter(
            preg_split('/\s+/', trim((string) ($compilerOptions ?? ''))) ?: [],
            static fn (string $flag): bool => str_starts_with($flag, '-') && ! str_contains($flag, '..')
        ));

        $command = array_merge([$compiler], $flags, [$sourcePath, '-o', $binaryPath]);

        $process = $this->withWritableTempDir($workDir, function () use ($command, $workDir): Process {
            $proc = new Process($command, $workDir, $this->buildProcessEnv($workDir));
            $proc->setTimeout(15);
            $proc->run();

            return $proc;
        });

        if (! $process->isSuccessful() || ! is_file($binaryPath)) {
            $err = trim($process->getErrorOutput() ?: $process->getOutput() ?: 'Compilation failed.');

            return ['binary' => '', 'error' => $err];
        }

        return ['binary' => $binaryPath, 'error' => null];
    }

    private function executeBinary(string $binaryPath, string $stdin, float $cpuTimeLimit, ?string $token = null): Judge0Result
    {
        $token ??= 'local-'.Str::random(10);
        $workDir = dirname($binaryPath);
        $process = new Process([$binaryPath], $workDir, $this->buildProcessEnv($workDir));
        $process->setInput($stdin);
        $process->setTimeout(max(1.0, $cpuTimeLimit + 0.5));

        $started = microtime(true);

        try {
            $this->withWritableTempDir($workDir, static function () use ($process): void {
                $process->run();
            });
            $elapsedMs = (int) round((microtime(true) - $started) * 1000);
        } catch (ProcessTimedOutException) {
            $elapsedMs = (int) round((microtime(true) - $started) * 1000);

            return new Judge0Result(
                token: $token,
                statusId: 5,
                statusDescription: 'Time Limit Exceeded',
                verdict: 'TLE',
                stdout: $process->getOutput(),
                stderr: $process->getErrorOutput(),
                compileOutput: null,
                timeMs: $elapsedMs,
                memoryKb: 0,
            );
        }

        if ($process->getExitCode() !== 0) {
            return new Judge0Result(
                token: $token,
                statusId: 11,
                statusDescription: 'Runtime Error (NZEC)',
                verdict: 'RE',
                stdout: $process->getOutput(),
                stderr: $process->getErrorOutput(),
                compileOutput: null,
                timeMs: $elapsedMs,
                memoryKb: 0,
            );
        }

        return new Judge0Result(
            token: $token,
            statusId: 3,
            statusDescription: 'Accepted',
            verdict: 'AC',
            stdout: $process->getOutput(),
            stderr: $process->getErrorOutput(),
            compileOutput: null,
            timeMs: $elapsedMs,
            memoryKb: 2048,
        );
    }
}
