<?php

namespace App\Enums;

enum DtrScheduleStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Returned = 'returned';

    public function isLocked(): bool
    {
        return $this === self::Submitted;
    }

    public function canSubmit(): bool
    {
        return $this === self::Draft || $this === self::Returned;
    }
}