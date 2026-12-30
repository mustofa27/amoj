<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiDetectionReport extends Model
{
    protected $fillable = [
        'submission_id',
        'score',
        'level',
        'signals',
        'telemetry',
        'review_status',
        'reviewed_by',
        'reviewer_notes',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'signals' => 'array',
            'telemetry' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
