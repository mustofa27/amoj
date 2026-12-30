<?php

namespace App\Services\AiDetection;

/**
 * Scores how strongly a submission's evidence suggests outside (e.g. AI) help, from 0 to 100.
 *
 * The score orders the staff review queue and is not proof of misconduct. It relies mainly on how
 * the code entered the editor; code style contributes little because short correct programs look alike.
 */
class AiUsageAnalyzer
{
    public const MEDIUM_SCORE = 30;

    public const HIGH_SCORE = 60;

    /** Outside text smaller than this (non-whitespace chars) is ignored. */
    private const MIN_EXTERNAL_CHARS = 80;

    private const RETURN_WINDOW_SEC = 20;

    /** Sustained characters per minute; about 140 words per minute. */
    private const MAX_PLAUSIBLE_CPM = 700;

    /** Lines too generic to say anything about where the code came from. */
    private const BOILERPLATE = ['usingnamespacestd;', 'intmain(){', 'intmain()', 'intmain(void){', 'intmain(void)', 'return0;', 'returnEXIT_SUCCESS;'];

    private const CHAT_RESIDUE = [
        '/```/',
        '/utm_source=(chatgpt|openai|copilot|perplexity|gemini|claude)/i',
        '/\bas an ai\b|\bai language model\b/i',
        '/\b(generated|written|created) (by|with|using) (chatgpt|gpt|copilot|gemini|claude|deepseek|ai)\b/i',
        '/\b(here\'s|here is) (the|a|an|your) ((complete|corrected|updated|optimized|full|fixed|working) )?(solution|code|program|implementation)\b/i',
        '/\b(certainly|sure)[!,] here/i',
        '/\bberikut (adalah|ini) (kode|solusi|program)/i',
    ];

    private const TUTORIAL_COMMENT = '~(?://|/\*|^\s*\*)\s*(?:step \d|langkah \d|function to |fungsi untuk |driver code|time complexity|space complexity|kompleksitas waktu|example usage|edge case|handle (?:the )?(?:edge|case|empty|input)|initialize (?:the |variables)|iterate (?:over|through))~im';

    /**
     * @param  array<string, mixed>|null  $telemetry  output of EditorTelemetry::sanitize()
     * @param  array<int, string|null>  $knownTexts  starter code and problem statement, never counted as outside text
     * @param  array<int, array{key: string, label: string, detail: string, points: int}>  $extraSignals
     * @param  bool  $activityExpected  false for submissions made before activity was recorded
     * @return array{score: int, level: string, signals: array<int, array{key: string, label: string, detail: string, points: int}>}
     */
    public function analyze(string $source, ?array $telemetry, array $knownTexts = [], bool $isExam = false, array $extraSignals = [], bool $activityExpected = true): array
    {
        $known = self::knownLines($knownTexts);

        $signals = match (true) {
            $telemetry !== null => $this->activitySignals($source, $telemetry, $known, $isExam),
            $activityExpected => [self::signal('no_activity', 'No editor activity received', 'The code arrived without the activity record the IDE normally sends. The page may have been open since before this feature was enabled, or the code was sent without using the editor.', 30)],
            default => [],
        };

        $signals = [...$signals, ...$extraSignals, ...$this->contentSignals($source, $telemetry, $known)];

        usort($signals, fn ($a, $b) => $b['points'] <=> $a['points']);
        $score = min(100, array_sum(array_column($signals, 'points')));

        return [
            'score' => $score,
            'level' => match (true) {
                $score >= self::HIGH_SCORE => 'high',
                $score >= self::MEDIUM_SCORE => 'medium',
                default => 'low',
            },
            'signals' => $signals,
        ];
    }

    /**
     * 1-based line numbers of $source that match text inserted from outside the editor.
     *
     * @param  array<string, mixed>|null  $telemetry
     * @param  array<int, string|null>  $knownTexts
     * @return array<int, int>
     */
    public function externalLineNumbers(string $source, ?array $telemetry, array $knownTexts = []): array
    {
        $known = self::knownLines($knownTexts);
        $external = $this->externalLines($telemetry, $known);

        $numbers = [];
        foreach (self::splitLines($source) as $i => $line) {
            if (isset($external[self::squash($line)])) {
                $numbers[] = $i + 1;
            }
        }

        return $numbers;
    }

    /**
     * @param  array<string, mixed>  $telemetry
     * @param  array<string, bool>  $known
     * @return array<int, array{key: string, label: string, detail: string, points: int}>
     */
    private function activitySignals(string $source, array $telemetry, array $known, bool $isExam): array
    {
        $signals = [];
        $external = $this->externalLines($telemetry, $known);

        $codeChars = 0;
        $survivingChars = 0;
        foreach (self::lines($source) as $line) {
            if (! self::isMeaningful($line, $known)) {
                continue;
            }
            $codeChars += strlen($line);
            if (isset($external[$line])) {
                $survivingChars += strlen($line);
            }
        }

        $externalChars = array_sum(array_map('strlen', array_map('strval', array_keys($external))));
        $share = 0.0;
        if ($codeChars > 0 && $externalChars >= self::MIN_EXTERNAL_CHARS) {
            // Renaming variables after a paste breaks exact line matches, so also compare how much
            // came from outside with how much the student typed.
            $typedShare = min(1, $telemetry['typed_chars'] / $codeChars);
            $share = max(
                $survivingChars / $codeChars,
                min(1, $externalChars / $codeChars) * (1 - $typedShare),
            );
        }

        if ($share >= 0.2) {
            $signals[] = self::signal(
                'external_insert',
                'Code inserted from outside the editor',
                sprintf('About %d%% of the solution came from text pasted or dropped in from elsewhere.', round($share * 100)),
                (int) round(45 * $share),
            );

            $afterReturn = collect($telemetry['external_inserts'])->contains(
                fn ($i) => $i['seconds_after_return'] !== null
                    && $i['seconds_after_return'] <= self::RETURN_WINDOW_SEC
                    && $this->externalLines(['external_inserts' => [$i]], $known) !== []
            );
            if ($afterReturn) {
                $signals[] = self::signal(
                    'insert_after_return',
                    'Inserted right after leaving the page',
                    sprintf('Outside text was inserted within %d seconds of returning from another tab or window.', self::RETURN_WINDOW_SEC),
                    20,
                );
            }
        }

        $accounted = $telemetry['loaded_chars'] + $telemetry['typed_chars'] + $telemetry['internal_chars'] + $telemetry['external_chars'];
        $unexplained = strlen(self::squash($source)) - $accounted;
        if ($codeChars > 0 && $unexplained >= 120 && $unexplained >= 0.4 * $codeChars) {
            $signals[] = self::signal(
                'unexplained_code',
                'Code with no matching editor activity',
                "About {$unexplained} characters were neither typed, pasted nor loaded in the recorded activity.",
                30,
            );
        }

        if ($telemetry['typed_chars'] >= 300 && $telemetry['active_ms'] > 0) {
            $cpm = (int) round($telemetry['typed_chars'] / ($telemetry['active_ms'] / 60000));
            if ($cpm > self::MAX_PLAUSIBLE_CPM) {
                $signals[] = self::signal(
                    'typing_speed',
                    'Implausibly fast typing',
                    "{$cpm} characters per minute while typing, which suggests automated input.",
                    20,
                );
            }
        }

        if ($telemetry['away_count'] >= 3 || $telemetry['away_ms'] >= 60000) {
            $signals[] = self::signal(
                'left_page',
                'Left the page while working',
                sprintf('Left %d time(s), %d seconds in total.', $telemetry['away_count'], round($telemetry['away_ms'] / 1000)),
                $isExam ? 10 : 0,
            );
        }

        return $signals;
    }

    /**
     * @param  array<string, mixed>|null  $telemetry
     * @param  array<string, bool>  $known
     * @return array<int, array{key: string, label: string, detail: string, points: int}>
     */
    private function contentSignals(string $source, ?array $telemetry, array $known): array
    {
        $signals = [];
        $ownLines = array_filter(self::splitLines($source), fn ($l) => ! isset($known[self::squash($l)]));
        $own = implode("\n", $ownLines);

        // Inserted text is checked too: chat wording is often deleted before submitting.
        $haystack = $own;
        foreach ($telemetry['external_inserts'] ?? [] as $insert) {
            $haystack .= "\n".implode("\n", array_filter(
                self::splitLines($insert['text']),
                fn ($l) => ! isset($known[self::squash($l)]),
            ));
        }
        foreach (self::CHAT_RESIDUE as $pattern) {
            if (preg_match($pattern, $haystack, $match) === 1) {
                $signals[] = self::signal(
                    'chat_residue',
                    'Chatbot wording found',
                    "The code or text inserted into the editor contains \"{$match[0]}\".",
                    50,
                );
                break;
            }
        }

        if (preg_match('/[\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{2026}\x{2192}\x{2705}]/u', $own) === 1) {
            $signals[] = self::signal(
                'typography',
                'Characters a code editor does not normally produce',
                'Contains typographic quotes, long dashes, arrows or invisible characters. Phone keyboards can also insert these.',
                10,
            );
        }

        $explanations = preg_match_all(self::TUTORIAL_COMMENT, $own);
        if ($explanations >= 2) {
            $signals[] = self::signal(
                'tutorial_comments',
                'Tutorial-style comments',
                "{$explanations} comments read like a written explanation, such as \"Step 1\", \"Function to...\" or \"Time complexity\".",
                15,
            );
        }

        $nonBlank = array_filter($ownLines, fn ($l) => trim($l) !== '');
        $comments = array_filter($nonBlank, fn ($l) => preg_match('~^\s*(//|/\*|\*)|\S.*//\s*\w~', $l) === 1);
        if (count($comments) >= 6 && count($comments) >= 0.35 * count($nonBlank)) {
            $signals[] = self::signal(
                'heavy_comments',
                'Unusually heavy commenting',
                sprintf('%d of %d lines carry comments. Weak evidence on its own.', count($comments), count($nonBlank)),
                5,
            );
        }

        return $signals;
    }

    /**
     * @param  array<string, mixed>|null  $telemetry
     * @param  array<string, bool>  $known
     * @return array<string, bool>
     */
    private function externalLines(?array $telemetry, array $known): array
    {
        $lines = [];
        foreach ($telemetry['external_inserts'] ?? [] as $insert) {
            foreach (self::lines($insert['text']) as $line) {
                if (self::isMeaningful($line, $known)) {
                    $lines[$line] = true;
                }
            }
        }

        return $lines;
    }

    /**
     * @param  array<int, string|null>  $knownTexts
     * @return array<string, bool>
     */
    public static function knownLines(array $knownTexts): array
    {
        $known = array_fill_keys(self::BOILERPLATE, true);
        foreach ($knownTexts as $text) {
            foreach (self::lines((string) $text) as $line) {
                $known[$line] = true;
            }
        }

        return $known;
    }

    /** @param  array<string, bool>  $known */
    private static function isMeaningful(string $line, array $known): bool
    {
        return strlen($line) >= 4 && ! isset($known[$line]) && ! str_starts_with($line, '#include');
    }

    /**
     * Distinct lines that are neither provided to students nor too generic, whitespace removed.
     *
     * @param  array<string, bool>  $known
     * @return array<int, string>
     */
    public static function meaningfulLines(string $code, array $known): array
    {
        return array_values(array_unique(array_filter(self::lines($code), fn ($l) => self::isMeaningful($l, $known))));
    }

    /** @return array<int, string> non-empty lines with all whitespace removed */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map(self::squash(...), self::splitLines($text)), fn ($l) => $l !== ''));
    }

    /** @return array<int, string> */
    public static function splitLines(string $text): array
    {
        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }

    public static function squash(string $text): string
    {
        return (string) preg_replace('/\s+/', '', $text);
    }

    /** @return array{key: string, label: string, detail: string, points: int} */
    public static function signal(string $key, string $label, string $detail, int $points): array
    {
        return compact('key', 'label', 'detail', 'points');
    }
}
