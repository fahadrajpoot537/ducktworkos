<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectStatus: string
{
    case Draft = 'draft';
    case Estimating = 'estimating';
    case Proposed = 'proposed';
    case Approved = 'approved';
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Canceled = 'canceled';
}
