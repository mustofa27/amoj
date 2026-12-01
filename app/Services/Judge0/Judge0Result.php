<?php

namespace App\Services\Judge0;

readonly class Judge0Result
{
    public function __construct(
        public ?string $token,
        public int $statusId,
        public string $statusDescription,
        public string $verdict,
        public ?string $stdout,
        public ?string $stderr,
        public ?string $compileOutput,
        public ?int $timeMs,
        public ?int $memoryKb,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromApiPayload(array $payload, bool $base64Encoded = true): self
    {
        $statusId = (int) ($payload['status']['id'] ?? 13);
        $statusDescription = (string) ($payload['status']['description'] ?? 'Internal Error');

        $decode = static function (?string $value) use ($base64Encoded): ?string {
            if ($value === null) {
                return null;
            }

            if (! $base64Encoded) {
                return $value;
            }

            $decoded = base64_decode($value, true);

            return $decoded === false ? $value : $decoded;
        };

        $timeSeconds = isset($payload['time']) && is_numeric($payload['time'])
            ? (float) $payload['time']
            : null;

        return new self(
            token: isset($payload['token']) ? (string) $payload['token'] : null,
            statusId: $statusId,
            statusDescription: $statusDescription,
            verdict: self::mapStatusToVerdict($statusId),
            stdout: $decode(isset($payload['stdout']) ? (string) $payload['stdout'] : null),
            stderr: $decode(isset($payload['stderr']) ? (string) $payload['stderr'] : null),
            compileOutput: $decode(isset($payload['compile_output']) ? (string) $payload['compile_output'] : null),
            timeMs: $timeSeconds !== null ? (int) round($timeSeconds * 1000) : null,
            memoryKb: isset($payload['memory']) && is_numeric($payload['memory']) ? (int) $payload['memory'] : null,
        );
    }

    public function isPending(): bool
    {
        return in_array($this->statusId, [1, 2], true);
    }

    public function isAccepted(): bool
    {
        return $this->verdict === 'AC';
    }

    public static function mapStatusToVerdict(int $statusId): string
    {
        return match ($statusId) {
            1, 2 => 'PENDING',
            3 => 'AC',
            4 => 'WA',
            5 => 'TLE',
            6 => 'CE',
            7, 8, 9, 10, 11, 12 => 'RE',
            default => 'IE',
        };
    }
}
