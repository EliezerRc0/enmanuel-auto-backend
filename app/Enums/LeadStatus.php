<?php

declare(strict_types=1);

namespace App\Enums;

enum LeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Qualified = 'qualified';
    case AppointmentScheduled = 'appointment_scheduled';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    /**
     * Determine whether the lead may move to the given status.
     *
     * A won lead is terminal. A lost lead can be reactivated into `contacted`
     * when the seller resumes the conversation.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::New => [self::Contacted, self::Qualified, self::AppointmentScheduled, self::Lost],
            self::Contacted => [self::Qualified, self::AppointmentScheduled, self::Negotiation, self::Lost],
            self::Qualified => [self::Contacted, self::AppointmentScheduled, self::Negotiation, self::Lost],
            self::AppointmentScheduled => [self::Contacted, self::Qualified, self::Negotiation, self::Lost],
            self::Negotiation => [self::Qualified, self::Won, self::Lost],
            self::Won => [],
            self::Lost => [self::Contacted],
        }, strict: true);
    }
}
