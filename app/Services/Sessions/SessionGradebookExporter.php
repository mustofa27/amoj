<?php

namespace App\Services\Sessions;

use App\Models\AiDetectionReport;
use App\Models\LabSession;
use App\Models\PlagiarismPair;

class SessionGradebookExporter
{
    /**
     * Build a UTF-8 BOM CSV string containing attendance, per-problem highest-single-submission
     * scores, total/percentage, and staff-reviewed plagiarism and AI use indicators.
     */
    public function toCsv(LabSession $session): string
    {
        $session->load([
            'classroom.students:id,nim,name,email',
            'sessionProblems.problem:id,title',
            'attendances',
        ]);

        $bestScores = $session->computeBestScoresByUser();
        $attendanceMap = $session->attendances->keyBy('user_id');

        // Count confirmed & flagged plagiarism incidents per student across this session
        $pairs = PlagiarismPair::query()
            ->whereHas('run', fn ($q) => $q->where('lab_session_id', $session->id))
            ->whereIn('review_status', ['confirmed', 'flagged'])
            ->with(['submissionA:id,user_id', 'submissionB:id,user_id'])
            ->get();

        $confirmedByUser = [];
        $flaggedByUser = [];

        foreach ($pairs as $pair) {
            foreach ([$pair->submissionA?->user_id, $pair->submissionB?->user_id] as $uid) {
                if (! $uid) {
                    continue;
                }
                if ($pair->review_status === 'confirmed') {
                    $confirmedByUser[$uid] = ($confirmedByUser[$uid] ?? 0) + 1;
                } else {
                    $flaggedByUser[$uid] = ($flaggedByUser[$uid] ?? 0) + 1;
                }
            }
        }

        // Only staff decisions are exported, counted once per problem; automatic scores are not.
        $aiByUser = AiDetectionReport::query()
            ->join('submissions', 'submissions.id', '=', 'ai_detection_reports.submission_id')
            ->where('submissions.lab_session_id', $session->id)
            ->whereIn('ai_detection_reports.review_status', ['confirmed', 'flagged'])
            ->get(['submissions.user_id', 'submissions.problem_id', 'ai_detection_reports.review_status'])
            ->groupBy('user_id')
            ->map(function ($reports) {
                $confirmed = $reports->where('review_status', 'confirmed')->pluck('problem_id')->unique();
                $flagged = $reports->where('review_status', 'flagged')->pluck('problem_id')->unique()->diff($confirmed);

                return ['confirmed' => $confirmed->count(), 'flagged' => $flagged->count()];
            });

        $maxTotalPoints = max(1, (int) $session->sessionProblems->sum('max_points'));

        $stream = fopen('php://temp', 'r+b');
        // UTF-8 BOM for seamless Excel compatibility
        fwrite($stream, "\xEF\xBB\xBF");

        $headers = ['NIM', 'Student Name', 'Email', 'Attendance', 'Check-In Time', 'Check-In IP'];
        foreach ($session->sessionProblems as $sp) {
            $headers[] = "{$sp->label}: {$sp->problem->title} ({$sp->max_points})";
        }
        $headers[] = 'Total Score';
        $headers[] = 'Max Score';
        $headers[] = 'Percentage (%)';
        $headers[] = 'Confirmed Plagiarism';
        $headers[] = 'Flagged Plagiarism';
        $headers[] = 'Confirmed AI Use';
        $headers[] = 'Flagged AI Use';

        fputcsv($stream, $headers);

        foreach ($session->classroom->students->sortBy('nim') as $student) {
            $attendance = $attendanceMap->get($student->id);

            $row = [
                $student->nim ?? '',
                $student->name,
                $student->email,
                $attendance ? ucfirst($attendance->status) : 'Absent',
                $attendance?->checked_in_at?->toDateTimeString() ?? '',
                $attendance?->ip_address ?? '',
            ];

            $total = 0;
            foreach ($session->sessionProblems as $sp) {
                $score = $bestScores[$student->id][$sp->problem_id]['score'] ?? 0;
                $total += $score;
                $row[] = $score;
            }

            $row[] = $total;
            $row[] = $maxTotalPoints;
            $row[] = number_format(($total / $maxTotalPoints) * 100, 1);
            $row[] = $confirmedByUser[$student->id] ?? 0;
            $row[] = $flaggedByUser[$student->id] ?? 0;
            $row[] = $aiByUser[$student->id]['confirmed'] ?? 0;
            $row[] = $aiByUser[$student->id]['flagged'] ?? 0;

            fputcsv($stream, $row);
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }
}
