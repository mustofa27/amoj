<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionProblem extends Model
{
    use HasFactory;

    protected $fillable = [
        'lab_session_id',
        'problem_id',
        'label',
        'order_index',
        'max_points',
    ];

    protected function casts(): array
    {
        return [
            'order_index' => 'integer',
            'max_points' => 'integer',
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
}
