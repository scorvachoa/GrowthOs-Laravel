<?php

namespace App\Notifications;

use App\Models\TimeOff;
use App\Models\User;
use App\Models\Vacation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al solicitante cuando un manager aprueba o rechaza sus vacaciones o
 * permisos. Se entrega in-app (database) y por email.
 */
class AbsenceReviewedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public User $reviewedBy,
        public Vacation|TimeOff $absence,
        public string $absenceType,
        public string $status,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'absence_reviewed',
            'absence_type' => $this->absenceType,
            'absence_id' => $this->absence->id,
            'status' => $this->status,
            'actor_name' => $this->reviewedBy->name,
            'title' => $this->title(),
            'message' => $this->message(),
            'action_url' => $this->actionUrl(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting("Hola {$notifiable->name},")
            ->line($this->message())
            ->action('Ver solicitud', $this->actionUrl())
            ->line('Este aviso se envía desde GrowthOS.');
    }

    private function title(): string
    {
        $noun = $this->absenceType === 'vacation' ? 'Vacaciones' : 'Permiso';

        return $this->status === 'aprobado'
            ? "{$noun} aprobadas"
            : "{$noun} rechazadas";
    }

    private function message(): string
    {
        $noun = $this->absenceType === 'vacation' ? 'vacaciones' : 'permiso';
        $verb = $this->status === 'aprobado' ? 'aprobó' : 'rechazó';

        return "{$this->reviewedBy->name} {$verb} tus {$noun} {$this->period()}.";
    }

    private function period(): string
    {
        if ($this->absence instanceof Vacation) {
            return "del {$this->absence->start_date->format('Y-m-d')} al {$this->absence->end_date->format('Y-m-d')}";
        }

        $period = "del {$this->absence->date->format('Y-m-d')}";
        if ($this->absence->start_time && $this->absence->end_time) {
            $period .= " ({$this->absence->start_time}-{$this->absence->end_time})";
        }

        return $period;
    }

    private function actionUrl(): string
    {
        return $this->absenceType === 'vacation'
            ? route('vacations.index')
            : route('time-off.index');
    }
}
