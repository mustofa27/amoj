<?php

namespace App\Services\Judge0;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class Judge0Client implements CodeRunnerInterface
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $authHeader,
        private readonly string $authToken,
        private readonly int $timeoutSeconds = 15,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            baseUrl: (string) config('judge0.base_url'),
            authHeader: (string) config('judge0.auth_header', 'X-Auth-Token'),
            authToken: (string) config('judge0.auth_token', ''),
            timeoutSeconds: (int) config('judge0.timeout_seconds', 15),
        );
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function about(): array
    {
        return $this->http()->get('/about')->throw()->json();
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws RequestException
     */
    public function languages(): array
    {
        return $this->http()->get('/languages')->throw()->json();
    }

    /**
     * Execute a single submission synchronously via Judge0 wait=true (ideal for custom input runs & smoke tests).
     *
     * @throws RequestException
     */
    public function runSingle(
        int $languageId,
        string $sourceCode,
        string $stdin = '',
        ?float $cpuTimeLimit = 2.0,
        ?int $memoryLimitKb = 262144,
        ?string $compilerOptions = null,
    ): Judge0Result {
        $payload = array_filter([
            'language_id' => $languageId,
            'source_code' => base64_encode($sourceCode),
            'stdin' => base64_encode($stdin),
            'cpu_time_limit' => $cpuTimeLimit,
            'memory_limit' => $memoryLimitKb,
            'compiler_options' => $compilerOptions,
        ], static fn ($value) => $value !== null && $value !== '');

        $response = $this->http()
            ->post('/submissions?base64_encoded=true&wait=true', $payload)
            ->throw()
            ->json();

        return Judge0Result::fromApiPayload($response, base64Encoded: true);
    }

    /**
     * Submit a batch of test cases asynchronously; returns Judge0 submission tokens.
     *
     * @param  array<int, array<string, mixed>>  $submissions
     * @return array<int, string>
     *
     * @throws RequestException
     */
    public function submitBatch(array $submissions): array
    {
        $encoded = array_map(static function (array $item): array {
            return array_filter([
                'language_id' => $item['language_id'],
                'source_code' => base64_encode((string) $item['source_code']),
                'stdin' => base64_encode((string) ($item['stdin'] ?? '')),
                'cpu_time_limit' => $item['cpu_time_limit'] ?? 2.0,
                'memory_limit' => $item['memory_limit'] ?? 262144,
                'compiler_options' => $item['compiler_options'] ?? null,
            ], static fn ($value) => $value !== null && $value !== '');
        }, $submissions);

        $response = $this->http()
            ->post('/submissions/batch?base64_encoded=true', ['submissions' => $encoded])
            ->throw()
            ->json();

        return array_values(array_map(
            static fn (array $entry): string => (string) $entry['token'],
            $response
        ));
    }

    /**
     * Fetch batch results for an array of Judge0 tokens.
     *
     * @param  array<int, string>  $tokens
     * @return array<int, Judge0Result>
     *
     * @throws RequestException
     */
    public function fetchBatch(array $tokens): array
    {
        $response = $this->http()
            ->get('/submissions/batch', [
                'tokens' => implode(',', $tokens),
                'base64_encoded' => 'true',
                'fields' => 'token,stdout,stderr,compile_output,time,memory,status',
            ])
            ->throw()
            ->json();

        $entries = $response['submissions'] ?? [];

        return array_map(
            static fn (array $entry): Judge0Result => Judge0Result::fromApiPayload($entry, base64Encoded: true),
            $entries
        );
    }

    /**
     * Normalize stdout/expected output using standard ICPC/IOI whitespace tolerance:
     * normalize CRLF -> LF, trim trailing whitespace per line, and drop trailing blank lines.
     */
    public static function normalizeOutput(?string $output): string
    {
        if ($output === null) {
            return '';
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $output);
        $lines = array_map(static fn (string $line): string => rtrim($line, " \t"), explode("\n", $normalized));

        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        return implode("\n", $lines);
    }

    public static function outputsMatch(?string $actual, ?string $expected): bool
    {
        return self::normalizeOutput($actual) === self::normalizeOutput($expected);
    }

    private function http(): PendingRequest
    {
        $request = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeoutSeconds);

        if ($this->authToken !== '') {
            $request = $request->withHeaders([
                $this->authHeader => $this->authToken,
            ]);
        }

        return $request;
    }
}
