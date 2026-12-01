<?php

namespace App\Enums;

enum ProblemDifficulty: string
{
    case Basic = 'basic';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    public function label(): string
    {
        return match ($this) {
            self::Basic => 'Basic',
            self::Intermediate => 'Intermediate',
            self::Advanced => 'Advanced',
        };
    }
}
