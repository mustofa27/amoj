<?php

namespace App\Services\Plagiarism;

/**
 * Lexical-normalized C/C++ Winnowing / k-gram plagiarism analyzer.
 *
 * Strips comments, preprocessor includes, and formatting; normalizes user identifiers to `ID`,
 * numbers to `NUM`, and strings to `STR` so variable renaming cannot defeat detection.
 * Excludes k-grams appearing in problem starter/boilerplate code and maps matched token spans
 * back to exact 1-indexed line ranges for side-by-side diff highlighting.
 */
class TokenWinnowingAnalyzer implements PlagiarismAnalyzerInterface
{
    private const K_GRAM_SIZE = 6;

    /** @var array<string, true> */
    private const CPP_KEYWORDS = [
        'auto' => true, 'bool' => true, 'break' => true, 'case' => true, 'char' => true,
        'class' => true, 'const' => true, 'continue' => true, 'default' => true, 'do' => true,
        'double' => true, 'else' => true, 'enum' => true, 'false' => true, 'float' => true,
        'for' => true, 'if' => true, 'int' => true, 'long' => true, 'namespace' => true,
        'new' => true, 'nullptr' => true, 'return' => true, 'short' => true, 'signed' => true,
        'sizeof' => true, 'static' => true, 'struct' => true, 'switch' => true, 'template' => true,
        'true' => true, 'typedef' => true, 'typename' => true, 'unsigned' => true, 'using' => true,
        'void' => true, 'while' => true,
        // Common STL / I/O primitives preserved structurally
        'std' => true, 'cin' => true, 'cout' => true, 'endl' => true, 'scanf' => true,
        'printf' => true, 'vector' => true, 'string' => true, 'pair' => true, 'map' => true,
        'set' => true, 'queue' => true, 'stack' => true, 'sort' => true, 'max' => true,
        'min' => true, 'push_back' => true, 'size' => true, 'main' => true, 'ios' => true,
        'sync_with_stdio' => true, 'tie' => true,
    ];

    public function engineName(): string
    {
        return 'token';
    }

    public function analyze(
        array $submissions,
        string $language = 'cpp',
        ?string $boilerplate = null,
        float $threshold = 0.60,
    ): array {
        $boilerplateHashes = $this->extractBoilerplateHashes($boilerplate);

        $prepared = [];
        foreach ($submissions as $sub) {
            $tokens = $this->tokenize((string) $sub['source_code']);
            $kgrams = $this->buildKgrams($tokens, $boilerplateHashes);
            $prepared[] = [
                'submission_id' => (int) $sub['submission_id'],
                'tokens' => $tokens,
                'kgrams' => $kgrams,
            ];
        }

        $pairs = [];
        $count = count($prepared);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $prepared[$i];
                $b = $prepared[$j];

                $comparison = $this->comparePrepared($a['tokens'], $a['kgrams'], $b['tokens'], $b['kgrams']);

                if ($comparison['similarity_score'] >= $threshold) {
                    $pairs[] = [
                        'submission_a_id' => $a['submission_id'],
                        'submission_b_id' => $b['submission_id'],
                        ...$comparison,
                    ];
                }
            }
        }

        usort($pairs, static fn (array $x, array $y): int => $y['similarity_score'] <=> $x['similarity_score']);

        return $pairs;
    }

    /**
     * Extract highlighted matched line fragments between two raw source files (also used to enrich Dolos pairs).
     *
     * @return array<int, array{a_start_line: int, a_end_line: int, b_start_line: int, b_end_line: int, token_count: int}>
     */
    public function extractMatchedFragments(string $sourceA, string $sourceB, ?string $boilerplate = null): array
    {
        $boilerplateHashes = $this->extractBoilerplateHashes($boilerplate);
        $tokensA = $this->tokenize($sourceA);
        $tokensB = $this->tokenize($sourceB);
        $kgramsA = $this->buildKgrams($tokensA, $boilerplateHashes);
        $kgramsB = $this->buildKgrams($tokensB, $boilerplateHashes);

        return $this->comparePrepared($tokensA, $kgramsA, $tokensB, $kgramsB)['matched_fragments'];
    }

    /**
     * @return array<string, true>
     */
    private function extractBoilerplateHashes(?string $boilerplate): array
    {
        $defaultBoilerplate = "#include <iostream>\n#include <stdio.h>\nusing namespace std;\nint main() {\n    ios::sync_with_stdio(false);\n    cin.tie(nullptr);\n    return 0;\n}\n";
        $combined = trim($defaultBoilerplate."\n".(string) $boilerplate);

        $tokens = $this->tokenize($combined);
        $hashes = [];
        $n = count($tokens);
        for ($i = 0; $i <= $n - self::K_GRAM_SIZE; $i++) {
            $hashes[$this->hashWindow($tokens, $i)] = true;
        }

        return $hashes;
    }

    /**
     * Tokenize C/C++ code into normalized tokens while retaining exact 1-indexed line numbers.
     *
     * @return array<int, array{token: string, line: int}>
     */
    public function tokenize(string $source): array
    {
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        $len = strlen($source);
        $tokens = [];
        $line = 1;
        $i = 0;

        while ($i < $len) {
            $ch = $source[$i];

            if ($ch === "\n") {
                $line++;
                $i++;

                continue;
            }

            if (ctype_space($ch)) {
                $i++;

                continue;
            }

            // Preprocessor directive (#include, #define, etc.): skip to end of line
            if ($ch === '#') {
                while ($i < $len && $source[$i] !== "\n") {
                    $i++;
                }

                continue;
            }

            // Single-line comment //
            if ($ch === '/' && $i + 1 < $len && $source[$i + 1] === '/') {
                $i += 2;
                while ($i < $len && $source[$i] !== "\n") {
                    $i++;
                }

                continue;
            }

            // Block comment /* ... */
            if ($ch === '/' && $i + 1 < $len && $source[$i + 1] === '*') {
                $i += 2;
                while ($i + 1 < $len && ! ($source[$i] === '*' && $source[$i + 1] === '/')) {
                    if ($source[$i] === "\n") {
                        $line++;
                    }
                    $i++;
                }
                $i += 2;

                continue;
            }

            // String or char literal
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $startLine = $line;
                $i++;
                while ($i < $len && $source[$i] !== $quote) {
                    if ($source[$i] === '\\' && $i + 1 < $len) {
                        $i += 2;

                        continue;
                    }
                    if ($source[$i] === "\n") {
                        $line++;
                    }
                    $i++;
                }
                $i++;
                $tokens[] = ['token' => 'STR', 'line' => $startLine];

                continue;
            }

            // Numeric literal
            if (ctype_digit($ch)) {
                $startLine = $line;
                while ($i < $len && (ctype_alnum($source[$i]) || $source[$i] === '.')) {
                    $i++;
                }
                $tokens[] = ['token' => 'NUM', 'line' => $startLine];

                continue;
            }

            // Identifier or keyword
            if (ctype_alpha($ch) || $ch === '_') {
                $startLine = $line;
                $start = $i;
                while ($i < $len && (ctype_alnum($source[$i]) || $source[$i] === '_')) {
                    $i++;
                }
                $word = substr($source, $start, $i - $start);
                $normalized = isset(self::CPP_KEYWORDS[$word]) ? $word : 'ID';
                $tokens[] = ['token' => $normalized, 'line' => $startLine];

                continue;
            }

            // Two-char operators
            if ($i + 1 < $len) {
                $two = substr($source, $i, 2);
                if (in_array($two, ['==', '!=', '<=', '>=', '&&', '||', '++', '--', '<<', '>>', '+=', '-=', '*=', '/=', '::', '->'], true)) {
                    $tokens[] = ['token' => $two, 'line' => $line];
                    $i += 2;

                    continue;
                }
            }

            $tokens[] = ['token' => $ch, 'line' => $line];
            $i++;
        }

        return $tokens;
    }

    /**
     * @param  array<int, array{token: string, line: int}>  $tokens
     * @param  array<string, true>  $boilerplateHashes
     * @return array<int, array{hash: string, pos: int}>
     */
    private function buildKgrams(array $tokens, array $boilerplateHashes): array
    {
        $kgrams = [];
        $n = count($tokens);
        for ($i = 0; $i <= $n - self::K_GRAM_SIZE; $i++) {
            $hash = $this->hashWindow($tokens, $i);
            if (isset($boilerplateHashes[$hash])) {
                continue;
            }
            $kgrams[] = ['hash' => $hash, 'pos' => $i];
        }

        return $kgrams;
    }

    /**
     * @param  array<int, array{token: string, line: int}>  $tokens
     */
    private function hashWindow(array $tokens, int $start): string
    {
        $parts = [];
        for ($k = 0; $k < self::K_GRAM_SIZE; $k++) {
            $parts[] = $tokens[$start + $k]['token'];
        }

        return hash('xxh64', implode(' ', $parts));
    }

    /**
     * @param  array<int, array{token: string, line: int}>  $tokensA
     * @param  array<int, array{hash: string, pos: int}>  $kgramsA
     * @param  array<int, array{token: string, line: int}>  $tokensB
     * @param  array<int, array{hash: string, pos: int}>  $kgramsB
     * @return array{
     *     similarity_score: float,
     *     longest_fragment: int,
     *     total_overlap: int,
     *     matched_fragments: array<int, array{a_start_line: int, a_end_line: int, b_start_line: int, b_end_line: int, token_count: int}>
     * }
     */
    private function comparePrepared(array $tokensA, array $kgramsA, array $tokensB, array $kgramsB): array
    {
        if ($kgramsA === [] || $kgramsB === []) {
            return [
                'similarity_score' => 0.0,
                'longest_fragment' => 0,
                'total_overlap' => 0,
                'matched_fragments' => [],
            ];
        }

        $bIndex = [];
        foreach ($kgramsB as $kg) {
            $bIndex[$kg['hash']][] = $kg['pos'];
        }

        $aHashes = [];
        foreach ($kgramsA as $kg) {
            $aHashes[$kg['hash']] = true;
        }
        $bHashes = array_keys($bIndex);

        $sharedHashCount = 0;
        foreach ($bHashes as $h) {
            if (isset($aHashes[$h])) {
                $sharedHashCount++;
            }
        }

        $totalUnique = count($aHashes) + count($bHashes);
        $similarity = $totalUnique > 0 ? round((2 * $sharedHashCount) / $totalUnique, 4) : 0.0;

        // Extend contiguous token matches (diagonal grouping: posA - posB)
        $diagonals = [];
        foreach ($kgramsA as $kgA) {
            $hash = $kgA['hash'];
            if (! isset($bIndex[$hash])) {
                continue;
            }
            foreach ($bIndex[$hash] as $posB) {
                $diag = $kgA['pos'] - $posB;
                $diagonals[$diag][] = [$kgA['pos'], $posB];
            }
        }

        $rawSpans = [];
        foreach ($diagonals as $pairs) {
            usort($pairs, static fn (array $x, array $y): int => $x[0] <=> $y[0]);

            $curAStart = $pairs[0][0];
            $curAEnd = $pairs[0][0] + self::K_GRAM_SIZE - 1;
            $curBStart = $pairs[0][1];
            $curBEnd = $pairs[0][1] + self::K_GRAM_SIZE - 1;

            for ($idx = 1, $total = count($pairs); $idx < $total; $idx++) {
                [$posA, $posB] = $pairs[$idx];
                if ($posA <= $curAEnd + 1 && $posB <= $curBEnd + 1) {
                    $curAEnd = max($curAEnd, $posA + self::K_GRAM_SIZE - 1);
                    $curBEnd = max($curBEnd, $posB + self::K_GRAM_SIZE - 1);
                } else {
                    $rawSpans[] = [$curAStart, $curAEnd, $curBStart, $curBEnd];
                    $curAStart = $posA;
                    $curAEnd = $posA + self::K_GRAM_SIZE - 1;
                    $curBStart = $posB;
                    $curBEnd = $posB + self::K_GRAM_SIZE - 1;
                }
            }
            $rawSpans[] = [$curAStart, $curAEnd, $curBStart, $curBEnd];
        }

        // Deduplicate & sort longest token spans first (keep top non-overlapping blocks)
        usort($rawSpans, static fn (array $x, array $y): int => ($y[1] - $y[0]) <=> ($x[1] - $x[0]));

        $selected = [];
        $usedA = [];
        $usedB = [];
        $longestFragment = 0;
        $totalOverlap = 0;

        foreach ($rawSpans as [$aStart, $aEnd, $bStart, $bEnd]) {
            $overlapExists = false;
            for ($p = $aStart; $p <= $aEnd; $p++) {
                if (isset($usedA[$p])) {
                    $overlapExists = true;
                    break;
                }
            }
            if ($overlapExists) {
                continue;
            }
            for ($p = $bStart; $p <= $bEnd; $p++) {
                if (isset($usedB[$p])) {
                    $overlapExists = true;
                    break;
                }
            }
            if ($overlapExists) {
                continue;
            }

            for ($p = $aStart; $p <= $aEnd; $p++) {
                $usedA[$p] = true;
            }
            for ($p = $bStart; $p <= $bEnd; $p++) {
                $usedB[$p] = true;
            }

            $tokenLen = ($aEnd - $aStart) + 1;
            $longestFragment = max($longestFragment, $tokenLen);
            $totalOverlap += $tokenLen;

            $selected[] = [
                'a_start_line' => $tokensA[$aStart]['line'],
                'a_end_line' => $tokensA[$aEnd]['line'],
                'b_start_line' => $tokensB[$bStart]['line'],
                'b_end_line' => $tokensB[$bEnd]['line'],
                'token_count' => $tokenLen,
            ];

            if (count($selected) >= 15) {
                break;
            }
        }

        usort($selected, static fn (array $x, array $y): int => $x['a_start_line'] <=> $y['a_start_line']);

        return [
            'similarity_score' => $similarity,
            'longest_fragment' => $longestFragment,
            'total_overlap' => $totalOverlap,
            'matched_fragments' => $selected,
        ];
    }
}
