<?php

namespace App\Models;

use App\Enums\ProblemDifficulty;
use App\Enums\ValidationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Problem extends Model
{
    use HasFactory;

    protected $fillable = [
        'author_id',
        'slug',
        'title',
        'statement_md',
        'input_format_md',
        'output_format_md',
        'constraints_md',
        'difficulty',
        'topic_tags',
        'time_limit_ms',
        'memory_limit_kb',
        'starter_code',
        'reference_language_id',
        'reference_code',
        'validation_status',
        'validation_report',
        'last_validated_at',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'difficulty' => ProblemDifficulty::class,
            'topic_tags' => 'array',
            'time_limit_ms' => 'integer',
            'memory_limit_kb' => 'integer',
            'validation_status' => ValidationStatus::class,
            'validation_report' => 'array',
            'last_validated_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function referenceLanguage(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'reference_language_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(Subtask::class)->orderBy('order_index')->orderBy('id');
    }

    public function testCases(): HasManyThrough
    {
        return $this->hasManyThrough(TestCase::class, Subtask::class);
    }

    public function markUnverified(): void
    {
        if ($this->validation_status !== ValidationStatus::Unverified) {
            $this->forceFill([
                'validation_status' => ValidationStatus::Unverified,
            ])->save();
        }
    }

    public function totalPoints(): int
    {
        return (int) $this->subtasks()->sum('points');
    }
}
