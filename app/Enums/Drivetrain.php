<?php

declare(strict_types=1);

namespace App\Enums;

enum Drivetrain: string
{
    case Fwd = 'fwd';
    case Rwd = 'rwd';
    case Awd = 'awd';
    case FourWheelDrive = '4wd';
}
