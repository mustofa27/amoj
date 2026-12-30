<?php

namespace App\Services\AiDetection;

/**
 * Normalizes the editor activity sent by the student's browser. The payload is untrusted and
 * optional, so bad values are clamped or dropped instead of rejecting the submission.
 */
class EditorTelemetry
{
    private const MAX_INSERTS = 20;

    private const MAX_INSERT_CHARS = 6000;

    private const COUNTERS = [
        'loaded_chars',
        'typed_chars',
        'internal_chars',
        'external_chars',
        'external_count',
        'active_ms',
        'away_count',
        'away_ms',
    ];

    /**
     * @return array<string, mixed>|null null when the browser sent no usable activity
     */
    public static function sanitize(mixed $raw): ?array
    {
        if (! is_array($raw) || ! isset($raw['typed_chars'], $raw['active_ms'])) {
            return null;
        }

        $clean = [];
        foreach (self::COUNTERS as $key) {
            $clean[$key] = self::int($raw[$key] ?? 0);
        }

        $inserts = is_array($raw['external_inserts'] ?? null) ? $raw['external_inserts'] : [];
        $clean['external_inserts'] = [];
        foreach (array_slice(array_values($inserts), 0, self::MAX_INSERTS) as $insert) {
            if (! is_array($insert) || ! is_string($insert['text'] ?? null)) {
                continue;
            }
            $clean['external_inserts'][] = [
                'text' => str_replace("\0", '', mb_substr($insert['text'], 0, self::MAX_INSERT_CHARS)),
                'chars' => self::int($insert['chars'] ?? 0),
                'seconds_before_submit' => self::int($insert['seconds_before_submit'] ?? 0),
                'seconds_after_return' => isset($insert['seconds_after_return'])
                    ? self::int($insert['seconds_after_return'])
                    : null,
            ];
        }

        return $clean;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) max(0, min(1_000_000_000, (float) $value)) : 0;
    }
}
