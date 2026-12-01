<?php

namespace App\Enums;

enum UserRole: string
{
    case Lecturer = 'lecturer';
    case Ta = 'ta';
    case Student = 'student';

    public function label(): string
    {
        return match ($this) {
            self::Lecturer => 'Lecturer',
            self::Ta => 'Teaching Assistant',
            self::Student => 'Student',
        };
    }

    public function isStaff(): bool
    {
        return $this === self::Lecturer || $this === self::Ta;
    }
}
