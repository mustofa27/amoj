<?php

namespace App\Enums;

enum SessionMode: string
{
    case Lab = 'lab';
    case Exam = 'exam';

    public function label(): string
    {
        return match ($this) {
            self::Lab => 'Lab Practicum',
            self::Exam => 'Timed Exam',
        };
    }
}
