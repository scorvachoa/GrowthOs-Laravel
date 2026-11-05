<?php

namespace App\Services;

use App\Models\User;
use App\Models\VideoTask;
use App\Notifications\TaskSharedNotification;

class TaskShareService
{
    /**
     * Replace the shares owned by the current user on a task and notify the
     * recipients that did not already have access to it.
     *
     * @param  array<int, int|string>  $userIds
     * @param  array<int, string>  $roles
     */
    public function sync(object $task, array $userIds, array $roles = [], bool $existingScopedToAuthor = false): void
    {
        $currentUserId = (int) auth()->id();
        $orgId = auth()->user()?->activeOrganizationId();

        // Defensa en profundidad: los FormRequests ya acotan los ids a la
        // empresa activa, pero cualquier punto de escritura nuevo (o un id
        // colado entre la validación y el guardado) no debe poder compartir
        // una tarea con un usuario de otra empresa.
        $allowedIds = null;
        if ($orgId) {
            $allowedIds = User::query()
                ->where('organization_id', $orgId)
                ->whereIn('id', collect($userIds)->map(fn ($id) => (int) $id)->all())
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $existingQuery = $task->shares();
        if ($existingScopedToAuthor) {
            $existingQuery->where('shared_by_user_id', $currentUserId);
        }
        $existing = $existingQuery->pluck('shared_with_user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $task->shares()->where('shared_by_user_id', $currentUserId)->delete();

        $taskType = $task instanceof VideoTask ? 'video_task' : 'extra_task';

        foreach ($userIds as $idx => $userId) {
            $userId = (int) $userId;

            if ($userId === $currentUserId) {
                continue;
            }

            if ($allowedIds !== null && ! in_array($userId, $allowedIds, true)) {
                continue;
            }

            $share = $task->shares()->create([
                'shared_with_user_id' => $userId,
                'shared_by_user_id' => $currentUserId,
                'role' => $roles[$idx] ?? 'editor',
            ]);

            if (! in_array($userId, $existing, true)) {
                User::find($userId)?->notify(new TaskSharedNotification(
                    auth()->user(), $task, $taskType, $share
                ));
            }
        }
    }
}
