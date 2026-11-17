<?php

namespace App\Services\YouTube;

use App\Enums\VideoTaskStatus;
use App\Models\VideoTask;
use App\Services\AI\AiRequestContext;
use App\Services\PlanningCalendarService;

class AutoPublishService
{
    public function __construct(protected AiRequestContext $context) {}

    public function publishLiveScheduled(): int
    {
        $tasks = VideoTask::query()
            ->withoutGlobalScope('organization')
            ->where('status', VideoTaskStatus::Scheduled->value)
            ->whereNotNull('youtube_url')
            ->get();

        $tasksByOrganization = [];

        foreach ($tasks as $task) {
            $videoId = YouTubeService::extractVideoId($task->youtube_url);

            if ($videoId) {
                $tasksByOrganization[$task->organization_id][$videoId][] = $task;
            }
        }

        if ($tasksByOrganization === []) {
            return 0;
        }

        $published = 0;

        // Cada empresa puede tener su propia clave de YouTube: se resuelve por
        // grupo con el contexto de consola en vez de la clave global del .env.
        foreach ($tasksByOrganization as $organizationId => $taskIdsByVideo) {
            $this->context->set((int) $organizationId);

            try {
                $youtube = app(YouTubeService::class);
                $liveVideoIds = $youtube->available()
                    ? $youtube->liveVideoIds(array_keys($taskIdsByVideo))
                    : [];
            } finally {
                $this->context->forget();
            }

            foreach ($liveVideoIds as $videoId) {
                foreach ($taskIdsByVideo[$videoId] ?? [] as $task) {
                    $task->update(['status' => VideoTaskStatus::Published->value]);
                    $task->activities()->latest()->first()?->update(['description' => 'Publicado automáticamente']);
                    $published++;
                }
            }
        }

        if ($published > 0) {
            PlanningCalendarService::bustCache();
        }

        return $published;
    }
}
