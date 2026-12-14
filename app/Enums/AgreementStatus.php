<?php

declare(strict_types=1);

namespace App\Enums;

enum AgreementStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case Canceled = 'canceled';
    case Renewed = 'renewed';
}
