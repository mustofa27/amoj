<?php

namespace App\Services\Plagiarism;

use App\Models\PlagiarismRun;
use App\Models\Submission;

class PlagiarismRunner
{
    public function __construct(
        private readonly PlagiarismAnalyzerInterface $analyzer,
    ) {}

    public function execute(PlagiarismRun $run): PlagiarismRun
    {
        $run->load(['labSession', 'problem']);

        $run->forceFill([
            'engine' => $this->analyzer->engineName(),
            'status' => 'running',
        ])->save();

        // Pick each student's best-scoring (or latest) submission for (session, problem)
        $allSubs = Submission::query()
            ->where('lab_session_id', $run->lab_session_id)
            ->where('problem_id', $run->problem_id)
            ->with(['user:id,nim,name', 'language:id,slug'])
            ->orderByDesc('total_score')
            ->orderByDesc('submitted_at')
            ->get();

        $bestByUser = [];
        foreach ($allSubs as $sub) {
            if (! isset($bestByUser[$sub->user_id])) {
                $bestByUser[$sub->user_id] = $sub;
            }
        }

        $selected = array_values($bestByUser);

        if (count($selected) < 2) {
            $run->forceFill([
                'status' => 'completed',
                'submissions_analyzed' => count($selected),
                'flagged_pairs_count' => 0,
                'summary_json' => [
                    'clusters' => [],
                    'boilerplate_excluded' => trim((string) $run->problem->starter_code) !== '',
                    'note' => 'At least 2 distinct students must submit before plagiarism comparison can run.',
                ],
                'completed_at' => now(),
            ])->save();

            return $run->fresh(['pairs']);
        }

        $payload = array_map(static function (Submission $sub): array {
            return [
                'submission_id' => $sub->id,
                'label' => trim(($sub->user->nim ? $sub->user->nim.' - ' : '').$sub->user->name),
                'source_code' => $sub->source_code,
            ];
        }, $selected);

        $firstLangSlug = $selected[0]->language?->slug ?? 'cpp-gpp';
        $dolosLang = $firstLangSlug === 'c-gcc' ? 'c' : 'cpp';

        $pairs = $this->analyzer->analyze(
            submissions: $payload,
            language: $dolosLang,
            boilerplate: $run->problem->starter_code,
            threshold: (float) $run->min_similarity_threshold,
        );

        $run->pairs()->delete();

        foreach ($pairs as $pair) {
            $run->pairs()->create([
                'submission_a_id' => $pair['submission_a_id'],
                'submission_b_id' => $pair['submission_b_id'],
                'similarity_score' => $pair['similarity_score'],
                'longest_fragment' => $pair['longest_fragment'],
                'total_overlap' => $pair['total_overlap'],
                'matched_fragments' => $pair['matched_fragments'],
                'review_status' => 'unreviewed',
            ]);
        }

        $clusters = $this->computeClusters($pairs, $selected);

        $run->forceFill([
            'status' => 'completed',
            'submissions_analyzed' => count($selected),
            'flagged_pairs_count' => count($pairs),
            'summary_json' => [
                'clusters' => $clusters,
                'boilerplate_excluded' => trim((string) $run->problem->starter_code) !== '',
                'max_similarity' => $pairs !== [] ? $pairs[0]['similarity_score'] : 0.0,
            ],
            'completed_at' => now(),
        ])->save();

        return $run->fresh(['pairs']);
    }

    /**
     * Group suspicious pairs into connected student clusters (spots 1-to-many copying rings).
     *
     * @param  array<int, array<string, mixed>>  $pairs
     * @param  array<int, Submission>  $submissions
     * @return array<int, array{cluster_id: int, size: int, max_similarity: float, students: array<int, array{nim: ?string, name: string, submission_id: int}>}>
     */
    private function computeClusters(array $pairs, array $submissions): array
    {
        if ($pairs === []) {
            return [];
        }

        $bySubId = [];
        foreach ($submissions as $sub) {
            $bySubId[$sub->id] = $sub;
        }

        $adj = [];
        $edgeSim = [];
        foreach ($pairs as $pair) {
            $a = (int) $pair['submission_a_id'];
            $b = (int) $pair['submission_b_id'];
            $sim = (float) $pair['similarity_score'];
            $adj[$a][] = $b;
            $adj[$b][] = $a;
            $edgeSim["{$a}:{$b}"] = $sim;
            $edgeSim["{$b}:{$a}"] = $sim;
        }

        $visited = [];
        $clusters = [];
        $clusterNum = 1;

        foreach (array_keys($adj) as $startNode) {
            if (isset($visited[$startNode])) {
                continue;
            }

            $queue = [$startNode];
            $visited[$startNode] = true;
            $component = [];

            while ($queue !== []) {
                $node = array_shift($queue);
                $component[] = $node;

                foreach ($adj[$node] ?? [] as $neighbor) {
                    if (! isset($visited[$neighbor])) {
                        $visited[$neighbor] = true;
                        $queue[] = $neighbor;
                    }
                }
            }

            $maxSim = 0.0;
            foreach ($component as $u) {
                foreach ($component as $v) {
                    if (isset($edgeSim["{$u}:{$v}"])) {
                        $maxSim = max($maxSim, $edgeSim["{$u}:{$v}"]);
                    }
                }
            }

            $students = array_values(array_filter(array_map(static function (int $subId) use ($bySubId): ?array {
                $sub = $bySubId[$subId] ?? null;
                if (! $sub) {
                    return null;
                }

                return [
                    'nim' => $sub->user->nim,
                    'name' => $sub->user->name,
                    'submission_id' => $sub->id,
                ];
            }, $component)));

            $clusters[] = [
                'cluster_id' => $clusterNum++,
                'size' => count($students),
                'max_similarity' => round($maxSim, 4),
                'students' => $students,
            ];
        }

        usort($clusters, static fn (array $x, array $y): int => $y['size'] <=> $x['size'] ?: $y['max_similarity'] <=> $x['max_similarity']);

        return $clusters;
    }
}
