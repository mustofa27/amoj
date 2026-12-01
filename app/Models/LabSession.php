<?php

namespace App\Models;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'classroom_id',
        'title',
        'description',
        'mode',
        'starts_at',
        'ends_at',
        'grace_seconds',
        'join_pin',
        'allowed_ip_cidrs',
        'feedback_policy',
        'allow_custom_run',
        'submission_cooldown_sec',
        'max_submissions_per_problem',
        'scoring_rule',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'mode' => SessionMode::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'grace_seconds' => 'integer',
            'allowed_ip_cidrs' => 'array',
            'feedback_policy' => FeedbackPolicy::class,
            'allow_custom_run' => 'boolean',
            'submission_cooldown_sec' => 'integer',
            'max_submissions_per_problem' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function sessionProblems(): HasMany
    {
        return $this->hasMany(SessionProblem::class)->orderBy('order_index')->orderBy('label');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function isUpcoming(): bool
    {
        return now()->lessThan($this->starts_at);
    }

    public function isEnded(): bool
    {
        return now()->greaterThan($this->ends_at);
    }

    public function isAcceptingSubmissions(): bool
    {
        $now = now();

        return $now->greaterThanOrEqualTo($this->starts_at)
            && $now->lessThanOrEqualTo($this->ends_at->copy()->addSeconds($this->grace_seconds));
    }

    public function isActiveNow(): bool
    {
        $now = now();

        return $now->greaterThanOrEqualTo($this->starts_at)
            && $now->lessThanOrEqualTo($this->ends_at);
    }

    public function requiresPin(): bool
    {
        return trim((string) $this->join_pin) !== '';
    }

    /**
     * Highest-single-submission best scores keyed by [user_id][problem_id].
     *
     * @return array<int, array<int, array{score: int, verdict: string, submission_id: int, attempts: int}>>
     */
    public function computeBestScoresByUser(): array
    {
        $submissions = $this->submissions()
            ->where('status', 'completed')
            ->orderBy('submitted_at')
            ->get(['id', 'user_id', 'problem_id', 'total_score', 'verdict', 'submitted_at']);

        $matrix = [];

        foreach ($submissions as $sub) {
            $uid = $sub->user_id;
            $pid = $sub->problem_id;

            if (! isset($matrix[$uid][$pid])) {
                $matrix[$uid][$pid] = [
                    'score' => (int) $sub->total_score,
                    'verdict' => $sub->verdict,
                    'submission_id' => $sub->id,
                    'attempts' => 1,
                ];

                continue;
            }

            $matrix[$uid][$pid]['attempts']++;

            // Strictly higher score replaces best (earliest submission wins ties)
            if ((int) $sub->total_score > $matrix[$uid][$pid]['score']) {
                $matrix[$uid][$pid]['score'] = (int) $sub->total_score;
                $matrix[$uid][$pid]['verdict'] = $sub->verdict;
                $matrix[$uid][$pid]['submission_id'] = $sub->id;
            }
        }

        return $matrix;
    }
}
