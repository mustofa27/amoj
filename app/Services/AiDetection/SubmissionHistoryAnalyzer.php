<?php

namespace App\Services\AiDetection;

/**
 * Evidence available for any stored submission, including those made before editor activity was
 * recorded: timing, earlier attempts, the student's own style and what classmates wrote.
 *
 * Each signal is worth at most 25 points, so no single one can reach the medium level by itself.
 */
class SubmissionHistoryAnalyzer
{
    /** Classmates needed before comparing a submission with the class. */
    private const MIN_PEERS = 5;

    /** Average non-whitespace characters per minute since the student started, thinking time included. */
    private const FAST_CPM = 60;

    private const VERY_FAST_CPM = 100;

    private const CONSTRUCTS = [
        'lambda function' => '/\[[&=\w,\s]*\]\s*\([^)]*\)\s*(->\s*[\w:]+\s*)?\{/',
        'structured binding' => '/\bauto\s*&{0,2}\s*\[/',
        'range-based for' => '/\bfor\s*\([^;()]*[^:;()]:[^:;()][^;()]*\)/',
        'template' => '/\btemplate\s*</',
        'constexpr' => '/\bconstexpr\b/',
        'smart pointer' => '/\b(unique_ptr|shared_ptr|make_unique|make_shared)\b/',
        'numeric or algorithm helper' => '/\b(accumulate|transform|partial_sum|max_element|min_element|iota|all_of|any_of)\s*\(/',
        'C++ cast' => '/\b(static_cast|reinterpret_cast|const_cast)\s*</',
        'numeric_limits' => '/\bnumeric_limits\s*</',
        'emplace_back' => '/\bemplace_back\s*\(/',
        'size_t' => '/\bsize_t\b/',
        'const reference parameter' => '/\bconst\s+[\w:<>\s]+&\s*\w+/',
        'noexcept' => '/\bnoexcept\b/',
        'optional or tuple' => '/\b(optional|tuple|make_tuple)\b/',
        'compiler builtin' => '/\b__builtin_\w+/',
        'strtol family' => '/\b(strtol|strtoll|strtod)\s*\(/',
        'fgets or sscanf' => '/\b(fgets|sscanf)\s*\(/',
    ];

    /**
     * Unusually high output since the student started. It is cumulative on purpose: a student who
     * solves everything first and then submits several problems at once must not look fast.
     *
     * @return array{key: string, label: string, detail: string, points: int}|null
     */
    public function pace(int $newChars, int $secondsSinceStart): ?array
    {
        if ($newChars < 200) {
            return null;
        }
        $minutes = max(0.5, $secondsSinceStart / 60);
        $cpm = $newChars / $minutes;
        if ($cpm < self::FAST_CPM) {
            return null;
        }

        return AiUsageAnalyzer::signal(
            'fast_solution',
            'Solved unusually fast',
            sprintf('%d characters of new code within %.1f minutes of starting, thinking time included.', $newChars, $minutes),
            $cpm >= self::VERY_FAST_CPM ? 25 : 15,
        );
    }

    /**
     * A failed attempt replaced by almost entirely different, fully correct code in a short time.
     *
     * @param  array<string, bool>  $known
     * @return array{key: string, label: string, detail: string, points: int}|null
     */
    public function rewrite(string $previous, string $current, int $secondsBetween, bool $wasFull, bool $isFull, array $known): ?array
    {
        if ($wasFull || ! $isFull) {
            return null;
        }
        $before = AiUsageAnalyzer::meaningfulLines($previous, $known);
        $after = AiUsageAnalyzer::meaningfulLines($current, $known);
        $total = strlen(implode('', $after));
        $new = strlen(implode('', array_diff($after, $before)));

        if (strlen(implode('', $before)) < 100 || $new < 150 || $new < 0.75 * $total) {
            return null;
        }
        $minutes = max(0.5, $secondsBetween / 60);
        if ($new / $minutes < self::FAST_CPM) {
            return null;
        }

        return AiUsageAnalyzer::signal(
            'sudden_rewrite',
            'Failed attempt replaced by a full solution',
            sprintf('%d%% of the code is new compared with the previous attempt %.1f minutes earlier, and it scored full marks.', round(100 * $new / $total), $minutes),
            25,
        );
    }

    /**
     * Full marks on the first attempt where most classmates needed several.
     *
     * @param  array<int, bool>  $peerFirstTryFull  one entry per classmate who attempted the problem
     * @return array{key: string, label: string, detail: string, points: int}|null
     */
    public function firstTry(bool $isFirstTryFull, array $peerFirstTryFull): ?array
    {
        $peers = count($peerFirstTryFull);
        $full = count(array_filter($peerFirstTryFull));
        if (! $isFirstTryFull || $peers < self::MIN_PEERS || $full > 0.25 * $peers) {
            return null;
        }

        return AiUsageAnalyzer::signal(
            'first_try_full',
            'Full marks on the first attempt at a hard problem',
            "Only {$full} of {$peers} classmates did the same. A strong student can do this too.",
            10,
        );
    }

    /**
     * Language features that almost no classmate used here and the student did not use elsewhere.
     *
     * @param  array<int, array<int, string>>  $peerCodes  codes for this problem, grouped by classmate
     * @param  array<int, string>  $ownOtherCodes  the student's code for other problems
     * @param  array<string, bool>  $known
     * @return array{key: string, label: string, detail: string, points: int}|null
     */
    public function rareConstructs(string $code, array $peerCodes, array $ownOtherCodes, array $known): ?array
    {
        $peers = count($peerCodes);
        if ($peers < self::MIN_PEERS) {
            return null;
        }
        $used = self::constructs($code, $known);
        foreach ($ownOtherCodes as $other) {
            $used = array_diff($used, self::constructs($other, $known));
        }
        if ($used === []) {
            return null;
        }

        $peerUse = array_fill_keys($used, 0);
        foreach ($peerCodes as $codes) {
            foreach (array_intersect($used, self::constructs(implode("\n", $codes), $known)) as $name) {
                $peerUse[$name]++;
            }
        }
        $rare = array_keys(array_filter($peerUse, fn ($n) => $n <= 0.1 * $peers));
        if (count($rare) < 2) {
            return null;
        }

        return AiUsageAnalyzer::signal(
            'rare_constructs',
            'Techniques unusual for this class',
            'Used by at most 10% of classmates and not seen in this student\'s other work: '.implode(', ', $rare).'.',
            count($rare) >= 4 ? 25 : 15,
        );
    }

    /**
     * Formatting and naming habits that differ from the student's work on other problems.
     *
     * @param  array<int, string>  $ownOtherCodes  one code per other problem
     * @param  array<string, bool>  $known
     * @return array{key: string, label: string, detail: string, points: int}|null
     */
    public function styleShift(string $code, array $ownOtherCodes, array $known): ?array
    {
        if (count($ownOtherCodes) < 2) {
            return null;
        }
        $history = array_map(fn ($c) => self::style($c, $known), $ownOtherCodes);

        $changed = [];
        foreach (self::style($code, $known) as $feature => $value) {
            $past = array_filter(array_column($history, $feature), fn ($v) => $v !== null);
            if ($value === null || count($past) < 2) {
                continue;
            }
            $counts = array_count_values($past);
            arsort($counts);
            $usual = array_key_first($counts);
            if ($usual !== $value && $counts[$usual] >= 0.75 * count($past)) {
                $changed[] = "{$feature} ({$value}, usually {$usual})";
            }
        }
        if (count($changed) < 3) {
            return null;
        }

        return AiUsageAnalyzer::signal(
            'style_shift',
            'Different style from the student\'s other work',
            'Changed: '.implode(', ', $changed).'.',
            20,
        );
    }

    /**
     * @param  array<string, bool>  $known
     * @return array<int, string>
     */
    private static function constructs(string $code, array $known): array
    {
        $code = self::bareCode($code, $known);

        return array_keys(array_filter(self::CONSTRUCTS, fn ($pattern) => preg_match($pattern, $code) === 1));
    }

    /**
     * @param  array<string, bool>  $known
     * @return array<string, string|null> null when the code does not show the habit clearly
     */
    private static function style(string $code, array $known): array
    {
        $newlines = [str_contains($code, 'endl'), str_contains($code, '\n')];
        $code = self::bareCode($code, $known);

        $sameLine = preg_match_all('/\)\s*\{\s*$/m', $code);
        $ownLine = preg_match_all('/^\s*\{\s*$/m', $code);
        $spaced = preg_match_all('/\w = \w/', $code);
        $tight = preg_match_all('/\w=\w/', $code);

        preg_match_all('/^( +|\t+)\S/m', $code, $indents);
        $indent = null;
        if ($indents[1] !== []) {
            $indent = str_starts_with($indents[1][0], "\t")
                ? 'tabs'
                : min(array_map('strlen', $indents[1])).' spaces';
        }

        preg_match_all('/\b(?:int|long|double|float|char|string|bool|auto)\s+&?([a-z]\w*)\s*[=;,\[)]/', $code, $names);
        $names = array_unique($names[1]);
        $length = count($names) >= 2 ? array_sum(array_map('strlen', $names)) / count($names) : null;

        return [
            'brace position' => self::pick($sameLine, $ownLine, 'same line', 'own line'),
            'spaces around =' => self::pick($spaced, $tight, 'yes', 'no'),
            'indentation' => $indent,
            'variable names' => match (true) {
                $length === null => null,
                $length <= 2.5 => 'short',
                $length >= 4.5 => 'descriptive',
                default => null,
            },
            'std:: prefix' => match (true) {
                str_contains($code, 'std::') => 'yes',
                preg_match('/\b(cin|cout|vector)\b/', $code) === 1 => 'no',
                default => null,
            },
            'line ending' => match ($newlines) {
                [true, false] => 'endl',
                [false, true] => '\n',
                default => null,
            },
        ];
    }

    private static function pick(int $a, int $b, string $nameA, string $nameB): ?string
    {
        return match (true) {
            $a + $b === 0 => null,
            $a >= 3 * $b => $nameA,
            $b >= 3 * $a => $nameB,
            default => null,
        };
    }

    /**
     * Code without provided lines, strings and comments.
     *
     * @param  array<string, bool>  $known
     */
    private static function bareCode(string $code, array $known): string
    {
        $lines = array_filter(
            AiUsageAnalyzer::splitLines($code),
            fn ($l) => ! isset($known[AiUsageAnalyzer::squash($l)]) || in_array(trim($l), ['{', '}'], true),
        );

        return (string) preg_replace(
            ['~"(?:\\\\.|[^"\\\\\n])*"~', '~//[^\n]*~', '~/\*.*?\*/~s'],
            ['""', '', ''],
            implode("\n", $lines),
        );
    }
}
