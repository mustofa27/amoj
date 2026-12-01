<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlagiarismRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'lab_session_id',
        'problem_id',
        'triggered_by',
        'engine',
        'status',
        'min_similarity_threshold',
        'submissions_analyzed',
        'flagged_pairs_count',
        'summary_json',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'min_similarity_threshold' => 'float',
            'submissions_analyzed' => 'integer',
            'flagged_pairs_count' => 'integer',
            'summary_json' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function labSession(): BelongsTo
    {
        return $this->belongsTo(LabSession::class);
    }

    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function pairs(): HasMany
    {
        return $this->hasMany(PlagiarismPair::class)->orderByDesc('similarity_score');
    }
}
