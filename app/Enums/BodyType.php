<?php

declare(strict_types=1);

namespace App\Enums;

enum BodyType: string
{
    case Sedan = 'sedan';
    case Suv = 'suv';
    case Truck = 'truck';
    case Coupe = 'coupe';
    case Convertible = 'convertible';
    case Hatchback = 'hatchback';
    case Wagon = 'wagon';
    case Minivan = 'minivan';
    case Van = 'van';
}
