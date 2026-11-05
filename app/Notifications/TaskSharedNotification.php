<?php

namespace App\Notifications;

use App\Models\ExtraTask;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\VideoTask;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaskSharedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public User $sharedBy,
        public VideoTask|ExtraTask $task,
        public string $taskType,
        public ?TaskShare $taskShare = null,
    ) {}

    /**
     * In-app (database) + email. El correo sólo se envía al destinatario del
     * share; el remitente no recibe copia.
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toArray(object $notifiable): array
    {
        $typeName = $this->taskType === 'video_task' ? 'tarea de video' : 'tarea extra';

        return [
            'type' => 'task_shared',
            'actor_name' => $this->sharedBy->name,
            'shared_by_user_id' => $this->sharedBy->id,
            'shared_by_user_name' => $this->sharedBy->name,
            'task_type' => $this->taskType,
            'task_id' => $this->task->id,
            'task_title' => $this->task->title ?? 'Sin título',
            'task_date' => $this->task->task_date?->format('Y-m-d'),
            'task_share_id' => $this->taskShare?->id,
            'message' => "{$this->sharedBy->name} compartió una {$typeName} contigo: {$this->task->title}",
            'action_url' => route('planning.index'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $typeName = $this->taskType === 'video_task' ? 'tarea de video' : 'tarea extra';

        return (new MailMessage)
            ->subject("Compartieron una {$typeName} contigo")
            ->greeting("Hola {$notifiable->name},")
            ->line("{$this->sharedBy->name} compartió una {$typeName} contigo: {$this->task->title}")
            ->when(
                $this->task->task_date,
                fn (MailMessage $mail) => $mail->line('Fecha: '.$this->task->task_date->format('Y-m-d'))
            )
            ->action('Ver en Planificación', $this->toArray($notifiable)['action_url'])
            ->line('Puedes aceptar o rechazar la tarea desde la campana de notificaciones.');
    }
}
