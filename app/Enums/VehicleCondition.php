<?php

declare(strict_types=1);

namespace App\Enums;

enum VehicleCondition: string
{
    case New = 'new';
    case Used = 'used';
    case CertifiedPreOwned = 'certified_pre_owned';
}
