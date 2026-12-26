<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\AppointmentType;
use App\Models\Appointment;
use App\Notifications\Channels\WhatsAppChannel;
use App\Support\PublicSeller;
use App\Support\WhatsAppCloudGateway;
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
        $hasWhatsApp = WhatsAppCloudGateway::isConfigured()
            && WhatsAppChannel::recipientFor($notifiable) !== null;

        return $hasWhatsApp ? ['mail', WhatsAppChannel::class] : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->loadDetails();

        $customer = $this->appointment->customer;
        $customerName = $this->customerName();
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
                    'Fecha y hora' => $this->startsAt(),
                    'Vehículo' => $this->vehicleName(),
                    'Vendedor' => $this->appointment->seller->display_name,
                    'Notas' => Str::squish((string) $this->appointment->customer_notes),
                ]),
                'url' => $frontend ? rtrim($frontend, '/').'/admin/agenda/'.$this->appointment->getKey() : null,
            ]);

        return $customer->email === null ? $message : $message->replyTo($customer->email, $customerName);
    }

    /**
     * The variables of the approved template, described in docs/architecture.md.
     *
     * @return array{template: string, parameters: array<string, string>}
     */
    public function toWhatsApp(object $notifiable): array
    {
        $this->loadDetails();

        return [
            'template' => (string) config('services.whatsapp.templates.appointment_requested'),
            'parameters' => [
                'cliente' => $this->customerName(),
                'telefono' => $this->appointment->customer->phone ?? 'No indicado',
                'tipo' => $this->typeLabel(),
                'fecha' => $this->startsAt(),
                'vehiculo' => $this->vehicleName() ?? 'No indicado',
            ],
        ];
    }

    private function loadDetails(): void
    {
        $this->appointment->loadMissing(['customer', 'seller.dealership', 'vehicle.vehicleModel.brand']);
    }

    private function customerName(): string
    {
        return trim($this->appointment->customer->first_name.' '.$this->appointment->customer->last_name);
    }

    private function startsAt(): string
    {
        return $this->appointment->start_at
            ->setTimezone(PublicSeller::timezoneOf($this->appointment->seller))
            ->locale('es')
            ->isoFormat('dddd D [de] MMMM [de] YYYY, h:mm A (z)');
    }

    private function vehicleName(): ?string
    {
        $vehicle = $this->appointment->vehicle;

        return $vehicle === null
            ? null
            : "{$vehicle->year} {$vehicle->vehicleModel->brand->name} {$vehicle->vehicleModel->name}";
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
