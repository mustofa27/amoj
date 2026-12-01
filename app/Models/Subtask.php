<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subtask extends Model
{
    use HasFactory;

    protected $fillable = [
        'problem_id',
        'order_index',
        'name',
        'points',
        'is_sample',
        'time_limit_ms',
        'memory_limit_kb',
    ];

    protected function casts(): array
    {
        return [
            'order_index' => 'integer',
            'points' => 'integer',
            'is_sample' => 'boolean',
            'time_limit_ms' => 'integer',
            'memory_limit_kb' => 'integer',
        ];
    }

    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class)->orderBy('order_index')->orderBy('id');
    }

    public function effectiveTimeLimitMs(): int
    {
        return $this->time_limit_ms ?? $this->problem->time_limit_ms;
    }

    public function effectiveMemoryLimitKb(): int
    {
        return $this->memory_limit_kb ?? $this->problem->memory_limit_kb;
    }
}
