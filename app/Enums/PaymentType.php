<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentType: string
{
    case Cash = 'cash';
    case Finance = 'finance';
    case Lease = 'lease';
}
