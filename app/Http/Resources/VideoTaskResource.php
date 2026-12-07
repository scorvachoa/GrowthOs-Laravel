<?php

namespace App\Http\Resources;

use App\Enums\VideoTaskStatus;
use App\Http\Resources\Concerns\RendersShares;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VideoTaskResource extends JsonResource
{
    use RendersShares;

    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'task_date' => $this->task_date->format('Y-m-d'),
            'time_range' => $this->time_range,
            'title' => $this->title,
            'status' => $this->status,
            'status_label' => VideoTaskStatus::labelFor($this->status),
            'script' => $this->script,
            'copy' => $this->copy,
            'notes' => $this->notes,
            'key_phrases' => $this->key_phrases,
            'youtube_url' => $this->youtube_url,
            'locale' => $this->locale ?: 'es',
            'created_by' => $this->created_by,
            'work_group_id' => $this->work_group_id,
            'is_pending' => (bool) $this->is_pending,
        ];

        if ($this->relationLoaded('sessions')) {
            $data['sessions'] = $this->sessions->map(fn ($s) => [
                'id' => $s->id,
                'date' => $s->date->format('Y-m-d'),
                'time_range' => $s->time_range,
                'status' => $s->status,
                'locale' => $s->locale,
            ]);

            // Estado efectivo para la vista de la tarea: el `status` real NO se
            // toca (el flujo de trabajo sigue siendo el suyo), pero si la última
            // sesión quedó completada la tarea se pinta como "Completado" y se
            // indica con qué sesión, en vez de seguir mostrando "Pendiente".
            // Misma semántica que DashboardService::videoState().
            $latestSession = $this->sessions
                ->sortBy([['date', 'desc'], ['id', 'desc']])
                ->first();

            $completedBySession = ! in_array($this->status, ['published', 'cancelled'], true)
                && $latestSession?->status === 'completed';

            $data['display_status'] = $completedBySession ? 'completed' : $this->status;
            $data['display_status_label'] = $completedBySession
                ? 'Completado'
                : VideoTaskStatus::labelFor($this->status);
            $data['completed_session_date'] = $completedBySession
                ? $latestSession->date->format('Y-m-d')
                : null;
        }

        if ($this->relationLoaded('channel') && $this->channel) {
            $data['channel'] = [
                'id' => $this->channel->id,
                'name' => $this->channel->name,
                'color' => $this->channel->color,
                'locales' => $this->channel->locales ?: ['es'],
            ];
        }

        if ($this->relationLoaded('dependencies')) {
            $data['depends_on_ids'] = $this->dependencies->pluck('id')->values()->all();
        }

        return $this->withShares($request, $data);
    }
}
