<?php

namespace App\Services\AiDetection;

use App\Enums\SessionMode;
use App\Models\AiDetectionReport;
use App\Models\LabSession;
use App\Models\Submission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Scores every submission in a session with all available evidence. Safe to repeat: scores are
 * refreshed while staff decisions and notes are kept.
 */
class SessionAiScanner
{
    public function __construct(
        private readonly AiUsageAnalyzer $analyzer,
        private readonly SubmissionHistoryAnalyzer $history,
    ) {}

    public function scan(LabSession $session): int
    {
        $submissions = $session->submissions()
            ->with(['problem', 'language'])
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();
        if ($submissions->isEmpty()) {
            return 0;
        }

        $reports = AiDetectionReport::query()
            ->whereIn('submission_id', $session->submissions()->select('id'))
            ->get()
            ->keyBy('submission_id');
        $maxPoints = $session->sessionProblems()->pluck('max_points', 'problem_id');
        $checkIns = $session->attendances()->get()->keyBy('user_id');
        $otherWork = $this->latestCodeByUserAndProblem($submissions);

        $isFull = fn (Submission $s) => $s->status === 'completed'
            && $s->total_score >= ($maxPoints[$s->problem_id] ?? 100);

        // [problem_id][user_id] => value
        $firstTryFull = [];
        $codes = [];
        foreach ($submissions as $s) {
            $firstTryFull[$s->problem_id][$s->user_id] ??= $isFull($s);
            $codes[$s->problem_id][$s->user_id][] = $s->source_code;
        }

        DB::transaction(function () use ($session, $submissions, $reports, $checkIns, $otherWork, $isFull, $firstTryFull, $codes) {
            foreach ($submissions->groupBy('user_id') as $userId => $own) {
                $startedAt = $session->starts_at;
                $checkedInAt = $checkIns->get($userId)?->checked_in_at;
                if ($checkedInAt?->between($startedAt, $own->first()->submitted_at)) {
                    $startedAt = $checkedInAt;
                }

                $seenLines = [];
                $newChars = 0;
                $previous = [];

                foreach ($own as $s) {
                    $knownTexts = SubmissionAiReporter::knownTexts($s);
                    $known = AiUsageAnalyzer::knownLines($knownTexts);
                    $pid = $s->problem_id;

                    foreach (AiUsageAnalyzer::meaningfulLines($s->source_code, $known) as $line) {
                        if (! isset($seenLines[$line])) {
                            $seenLines[$line] = true;
                            $newChars += strlen($line);
                        }
                    }

                    $ownOther = array_values(array_diff_key($otherWork[$userId] ?? [], [$pid => true]));
                    $last = $previous[$pid] ?? null;
                    $signals = array_values(array_filter([
                        $this->history->pace($newChars, (int) $startedAt->diffInSeconds($s->submitted_at, true)),
                        $last ? $this->history->rewrite(
                            $last->source_code,
                            $s->source_code,
                            (int) $last->submitted_at->diffInSeconds($s->submitted_at, true),
                            $isFull($last),
                            $isFull($s),
                            $known,
                        ) : null,
                        $this->history->firstTry(! $last && $isFull($s), array_diff_key($firstTryFull[$pid], [$userId => true])),
                        $this->history->rareConstructs($s->source_code, array_diff_key($codes[$pid], [$userId => true]), $ownOther, $known),
                        $this->history->styleShift($s->source_code, $ownOther, $known),
                    ]));
                    $previous[$pid] = $s;

                    $report = $reports->get($s->id) ?? new AiDetectionReport(['submission_id' => $s->id]);
                    // Submissions from before activity was recorded must not be penalised for lacking it.
                    $activityWasExpected = $report->telemetry !== null
                        || in_array('no_activity', array_column($report->signals ?? [], 'key'), true);

                    $report->fill($this->analyzer->analyze(
                        $s->source_code,
                        $report->telemetry,
                        $knownTexts,
                        $session->mode === SessionMode::Exam,
                        $signals,
                        $activityWasExpected,
                    ))->save();
                }
            }
        });

        return $submissions->count();
    }

    /**
     * Each student's most recent code per problem, across all sessions.
     *
     * @param  Collection<int, Submission>  $submissions
     * @return array<int, array<int, string>>
     */
    private function latestCodeByUserAndProblem(Collection $submissions): array
    {
        $latestIds = Submission::query()
            ->whereIn('user_id', $submissions->pluck('user_id')->unique())
            ->groupBy('user_id', 'problem_id')
            ->selectRaw('max(id)');

        $map = [];
        foreach (Submission::query()->whereIn('id', $latestIds)->get(['id', 'user_id', 'problem_id', 'source_code']) as $s) {
            $map[$s->user_id][$s->problem_id] = $s->source_code;
        }

        return $map;
    }
}
