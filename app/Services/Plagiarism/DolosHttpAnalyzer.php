<?php

namespace App\Services\Plagiarism;

use Illuminate\Support\Facades\Http;

class DolosHttpAnalyzer implements PlagiarismAnalyzerInterface
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $authToken,
        private readonly int $timeoutSeconds,
        private readonly TokenWinnowingAnalyzer $fragmentExtractor,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            baseUrl: (string) config('plagiarism.dolos.base_url'),
            authToken: (string) config('plagiarism.dolos.token', ''),
            timeoutSeconds: (int) config('plagiarism.dolos.timeout_seconds', 90),
            fragmentExtractor: new TokenWinnowingAnalyzer,
        );
    }

    public function engineName(): string
    {
        return 'dolos';
    }

    public function analyze(
        array $submissions,
        string $language = 'cpp',
        ?string $boilerplate = null,
        float $threshold = 0.60,
    ): array {
        $request = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeoutSeconds);

        if ($this->authToken !== '') {
            $request = $request->withHeaders(['X-Dolos-Token' => $this->authToken]);
        }

        $response = $request->post('/analyze', [
            'language' => $language,
            'boilerplate' => (string) ($boilerplate ?? ''),
            'threshold' => $threshold,
            'submissions' => $submissions,
        ])->throw()->json();

        $codeById = [];
        foreach ($submissions as $sub) {
            $codeById[(int) $sub['submission_id']] = (string) $sub['source_code'];
        }

        $pairs = [];
        foreach (($response['pairs'] ?? []) as $pair) {
            $idA = (int) $pair['submission_a_id'];
            $idB = (int) $pair['submission_b_id'];
            $fragments = $pair['matched_fragments'] ?? [];

            if ($fragments === [] && isset($codeById[$idA], $codeById[$idB])) {
                $fragments = $this->fragmentExtractor->extractMatchedFragments(
                    $codeById[$idA],
                    $codeById[$idB],
                    $boilerplate,
                );
            }

            $pairs[] = [
                'submission_a_id' => $idA,
                'submission_b_id' => $idB,
                'similarity_score' => round((float) $pair['similarity_score'], 4),
                'longest_fragment' => (int) ($pair['longest_fragment'] ?? 0),
                'total_overlap' => (int) ($pair['total_overlap'] ?? 0),
                'matched_fragments' => $fragments,
            ];
        }

        usort($pairs, static fn (array $x, array $y): int => $y['similarity_score'] <=> $x['similarity_score']);

        return $pairs;
    }
}
