<?php

namespace App\Enums;

enum DtrChangeOffStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
