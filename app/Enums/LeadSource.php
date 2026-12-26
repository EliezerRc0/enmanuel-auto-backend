<?php

declare(strict_types=1);

namespace App\Enums;

enum LeadSource: string
{
    case Website = 'website';
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case Tiktok = 'tiktok';
    case Whatsapp = 'whatsapp';
    case Referral = 'referral';
    case QrCode = 'qr_code';
    case Other = 'other';
}
