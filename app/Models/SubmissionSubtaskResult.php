<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubmissionSubtaskResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'submission_id',
        'subtask_id',
        'verdict',
        'earned_points',
        'max_time_ms',
        'max_memory_kb',
        'case_results',
    ];

    protected function casts(): array
    {
        return [
            'earned_points' => 'integer',
            'max_time_ms' => 'integer',
            'max_memory_kb' => 'integer',
            'case_results' => 'array',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function subtask(): BelongsTo
    {
        return $this->belongsTo(Subtask::class);
    }
}
