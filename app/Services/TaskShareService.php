<?php

namespace App\Services;

use App\Models\User;
use App\Models\VideoTask;
use App\Notifications\TaskSharedNotification;

class TaskShareService
{
    /**
     * Synchronize the shares owned by the current user on a task and notify the
     * recipients that did not already have access to it.
     *
     * Existing shares are updated in place (preserving their id and
     * accepted_at) instead of being deleted and recreated, so saving the panel
     * again does not reset accepted shares to pending nor invalidate the
     * task_share_id referenced by old notifications.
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

        $existingShares = $task->shares()
            ->where('shared_by_user_id', $currentUserId)
            ->get()
            ->keyBy(fn ($share) => (int) $share->shared_with_user_id);

        $desired = [];
        foreach ($userIds as $idx => $userId) {
            $userId = (int) $userId;

            if ($userId === $currentUserId) {
                continue;
            }

            if ($allowedIds !== null && ! in_array($userId, $allowedIds, true)) {
                continue;
            }

            if (array_key_exists($userId, $desired)) {
                continue;
            }

            $role = $roles[$idx] ?? 'editor';
            $desired[$userId] = in_array($role, ['reader', 'editor'], true) ? $role : 'editor';
        }

        // Quitar sólo los shares de este autor que ya no están seleccionados.
        $toRemove = $existingShares->keys()
            ->map(fn ($id) => (int) $id)
            ->diff(array_keys($desired))
            ->all();

        if ($toRemove !== []) {
            $task->shares()
                ->where('shared_by_user_id', $currentUserId)
                ->whereIn('shared_with_user_id', $toRemove)
                ->delete();
        }

        $taskType = $task instanceof VideoTask ? 'video_task' : 'extra_task';

        foreach ($desired as $userId => $role) {
            $share = $existingShares->get($userId);

            if ($share) {
                if ($share->role !== $role) {
                    $share->update(['role' => $role]);
                }

                continue;
            }

            $share = $task->shares()->create([
                'shared_with_user_id' => $userId,
                'shared_by_user_id' => $currentUserId,
                'role' => $role,
            ]);

            User::find($userId)?->notify(new TaskSharedNotification(
                auth()->user(), $task, $taskType, $share
            ));
        }
    }
}
