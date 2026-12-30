<?php

namespace App\Services\AiDetection;

use App\Enums\SessionMode;
use App\Models\AiDetectionReport;
use App\Models\Submission;
use Throwable;

class SubmissionAiReporter
{
    public function __construct(private readonly AiUsageAnalyzer $analyzer) {}

    /**
     * Never throws: a detection failure must not cost a student their submission.
     */
    public function record(Submission $submission, mixed $rawTelemetry): void
    {
        if (! config('ai_detection.enabled')) {
            return;
        }

        try {
            $telemetry = EditorTelemetry::sanitize($rawTelemetry);
            $result = $this->analyzer->analyze(
                $submission->source_code,
                $telemetry,
                self::knownTexts($submission),
                $submission->labSession->mode === SessionMode::Exam,
            );

            AiDetectionReport::create([
                'submission_id' => $submission->id,
                ...$result,
                'telemetry' => $telemetry,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Text students are given, which may legitimately appear in their code.
     *
     * @return array<int, string|null>
     */
    public static function knownTexts(Submission $submission): array
    {
        $problem = $submission->problem;

        return [
            $problem->starter_code,
            $submission->language->starter_template,
            $problem->statement_md,
            $problem->input_format_md,
            $problem->output_format_md,
            $problem->constraints_md,
        ];
    }
}
