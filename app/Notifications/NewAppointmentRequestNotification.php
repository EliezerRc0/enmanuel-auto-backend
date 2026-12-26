<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\AppointmentType;
use App\Models\Appointment;
use App\Support\PublicSeller;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class NewAppointmentRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly Appointment $appointment)
    {
        $this->locale('es');
    }

    /**
     * Seconds to wait before each retry when the mail server fails.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->appointment->loadMissing(['customer', 'seller.dealership', 'vehicle.vehicleModel.brand']);

        $customer = $this->appointment->customer;
        $customerName = trim($customer->first_name.' '.$customer->last_name);
        $vehicle = $this->appointment->vehicle;
        $frontend = config('app.frontend_url');

        // The email is written in Markdown, so the notes are kept in one line:
        // a blank line would end the HTML block that shows them literally.
        $message = (new MailMessage)
            ->subject("Nueva solicitud de cita: {$customerName}")
            ->markdown('mail.appointments.requested', [
                'details' => array_filter([
                    'Cliente' => $customerName,
                    'Correo' => $customer->email,
                    'Teléfono' => $customer->phone,
                    'Tipo de cita' => $this->typeLabel(),
                    'Fecha y hora' => $this->appointment->start_at
                        ->setTimezone(PublicSeller::timezoneOf($this->appointment->seller))
                        ->locale('es')
                        ->isoFormat('dddd D [de] MMMM [de] YYYY, h:mm A (z)'),
                    'Vehículo' => $vehicle === null
                        ? null
                        : trim("{$vehicle->year} {$vehicle->vehicleModel->brand->name} {$vehicle->vehicleModel->name}"),
                    'Vendedor' => $this->appointment->seller->display_name,
                    'Notas' => Str::squish((string) $this->appointment->customer_notes),
                ]),
                'url' => $frontend ? rtrim($frontend, '/').'/admin/agenda/'.$this->appointment->getKey() : null,
            ]);

        return $customer->email === null ? $message : $message->replyTo($customer->email, $customerName);
    }

    private function typeLabel(): string
    {
        return match ($this->appointment->appointment_type) {
            AppointmentType::TestDrive => 'Prueba de manejo',
            AppointmentType::VehicleViewing => 'Ver el vehículo',
            AppointmentType::FinancingConsultation => 'Consulta de financiamiento',
            AppointmentType::GeneralConsultation => 'Consulta general',
        };
    }
}
