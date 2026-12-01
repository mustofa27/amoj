<?php

namespace App\Enums;

enum ValidationStatus: string
{
    case Unverified = 'unverified';
    case Running = 'running';
    case Valid = 'valid';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Unverified => 'Unverified',
            self::Running => 'Validating...',
            self::Valid => 'Verified',
            self::Failed => 'Validation Failed',
        };
    }
}
