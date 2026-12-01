<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Submission extends Model
{
    use HasFactory;

    protected $fillable = [
        'lab_session_id',
        'problem_id',
        'user_id',
        'language_id',
        'source_code',
        'source_sha256',
        'status',
        'verdict',
        'total_score',
        'max_time_ms',
        'max_memory_kb',
        'compile_output',
        'submitted_at',
        'judged_at',
    ];

    protected function casts(): array
    {
        return [
            'total_score' => 'integer',
            'max_time_ms' => 'integer',
            'max_memory_kb' => 'integer',
            'submitted_at' => 'datetime',
            'judged_at' => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    public function subtaskResults(): HasMany
    {
        return $this->hasMany(SubmissionSubtaskResult::class)->orderBy('id');
    }
}
