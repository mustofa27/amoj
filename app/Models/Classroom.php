<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classroom extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'lecturer_id',
        'semester',
        'name',
        'join_code',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'class_enrollments')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function students(): BelongsToMany
    {
        return $this->members()->wherePivot('role', 'student');
    }

    public function teachingAssistants(): BelongsToMany
    {
        return $this->members()->wherePivot('role', 'ta');
    }

    public function labSessions(): HasMany
    {
        return $this->hasMany(LabSession::class)->orderByDesc('starts_at');
    }

    public function hasStaffAccess(User $user): bool
    {
        if ($user->isLecturer()) {
            return true;
        }

        if ($user->isTa()) {
            return $this->teachingAssistants()->where('users.id', $user->id)->exists();
        }

        return false;
    }

    public function hasStudent(User $user): bool
    {
        return $this->students()->where('users.id', $user->id)->exists();
    }
}
