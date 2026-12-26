<?php

declare(strict_types=1);

namespace App\Enums;

enum AppointmentType: string
{
    case TestDrive = 'test_drive';
    case VehicleViewing = 'vehicle_viewing';
    case FinancingConsultation = 'financing_consultation';
    case GeneralConsultation = 'general_consultation';
}
