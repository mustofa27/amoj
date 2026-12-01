<?php

namespace App\Enums;

enum FeedbackPolicy: string
{
    case Full = 'full';
    case SubtaskOnly = 'subtask_only';
    case SampleOnly = 'sample_only';
    case Deferred = 'deferred';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Full Subtask & Case Feedback',
            self::SubtaskOnly => 'Subtask Scores Only',
            self::SampleOnly => 'Sample & Compile Errors Only (Until Exam Ends)',
            self::Deferred => 'Deferred (Hidden Until Exam Ends)',
        };
    }
}
