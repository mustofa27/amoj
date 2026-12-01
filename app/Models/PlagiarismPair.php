<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlagiarismPair extends Model
{
    use HasFactory;

    protected $fillable = [
        'plagiarism_run_id',
        'submission_a_id',
        'submission_b_id',
        'similarity_score',
        'longest_fragment',
        'total_overlap',
        'matched_fragments',
        'review_status',
        'reviewed_by',
        'reviewer_notes',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'similarity_score' => 'float',
            'longest_fragment' => 'integer',
            'total_overlap' => 'integer',
            'matched_fragments' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PlagiarismRun::class, 'plagiarism_run_id');
    }

    public function submissionA(): BelongsTo
    {
        return $this->belongsTo(Submission::class, 'submission_a_id');
    }

    public function submissionB(): BelongsTo
    {
        return $this->belongsTo(Submission::class, 'submission_b_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
