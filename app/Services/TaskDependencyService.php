<?php

namespace App\Services;

use App\Enums\VideoTaskStatus;
use App\Models\VideoTask;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dependencias / bloqueos entre tareas de video.
 *
 * Reglas:
 * - Una tarea no puede depender de sí misma.
 * - Sólo se aceptan tareas de la empresa activa (el global scope de VideoTask
 *   filtra la búsqueda y se compara el total encontrado).
 * - Sólo se aceptan tareas visibles para el usuario (`visibleTo()`): propias o
 *   compartidas, para no exponer tareas ajenas entre empleados.
 * - No se permiten ciclos (ni directos ni transitivos).
 * - Una tarea "bloqueada" no puede pasar a `published` hasta que sus
 *   dependencias estén `published` o `cancelled`.
 */
class TaskDependencyService
{
    /**
     * Estados que se consideran resueltos para desbloquear a los dependientes.
     *
     * @var array<int, string>
     */
    public const RESOLVED_STATUSES = [
        VideoTaskStatus::Published->value,
        VideoTaskStatus::Cancelled->value,
    ];

    /**
     * Reemplaza las dependencias de la tarea.
     *
     * @param  array<int, int|string>  $dependsOnIds
     */
    public function sync(VideoTask $task, array $dependsOnIds): void
    {
        $ids = collect($dependsOnIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->contains((int) $task->id)) {
            throw ValidationException::withMessages([
                'depends_on_ids' => 'Una tarea no puede depender de sí misma.',
            ]);
        }

        if ($ids->isEmpty()) {
            $task->dependencies()->detach();

            return;
        }

        // `visibleTo()` acota a la empresa activa (global scope) y a las tareas
        // que el usuario puede ver (propias o compartidas): un Employee no
        // puede enganchar su tarea a una ajena que no tiene compartida.
        $allowed = VideoTask::query()
            ->visibleTo()
            ->whereIn('id', $ids->all())
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        if ($allowed->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'depends_on_ids' => 'Alguna de las tareas seleccionadas no existe o no tienes acceso a ella.',
            ]);
        }

        foreach ($allowed as $dependencyId) {
            if ($this->wouldCreateCycle((int) $task->id, $dependencyId)) {
                throw ValidationException::withMessages([
                    'depends_on_ids' => 'La dependencia generaría un ciclo entre tareas.',
                ]);
            }
        }

        $task->dependencies()->syncWithPivotValues(
            $allowed->all(),
            ['created_by' => auth()->id()]
        );
    }

    /**
     * ¿Agregar `task -> dependency` cerraría un ciclo? Ocurre cuando la
     * dependencia ya depende (directa o transitivamente) de la tarea.
     */
    public function wouldCreateCycle(int $taskId, int $dependencyId): bool
    {
        $pending = [$dependencyId];
        $visited = [];

        while ($pending !== []) {
            $current = array_pop($pending);

            if ($current === $taskId) {
                return true;
            }

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;

            $next = DB::table('task_dependencies')
                ->where('task_id', $current)
                ->pluck('depends_on_task_id');

            foreach ($next as $id) {
                $pending[] = (int) $id;
            }
        }

        return false;
    }

    /**
     * Dependencias que todavía impiden publicar la tarea.
     */
    public function pendingBlockers(VideoTask $task): Collection
    {
        return $task->dependencies()
            ->whereNotIn('video_tasks.status', self::RESOLVED_STATUSES)
            ->orderBy('video_tasks.task_date')
            ->get(['video_tasks.id', 'video_tasks.title', 'video_tasks.status', 'video_tasks.task_date']);
    }

    public function isBlocked(VideoTask $task): bool
    {
        return $this->pendingBlockers($task)->isNotEmpty();
    }

    /**
     * Impide publicar una tarea cuyas dependencias siguen abiertas.
     */
    public function assertCanPublish(VideoTask $task, string $status): void
    {
        if ($status !== VideoTaskStatus::Published->value) {
            return;
        }

        $blockers = $this->pendingBlockers($task);

        if ($blockers->isEmpty()) {
            return;
        }

        $names = $blockers->take(3)->pluck('title')->implode(', ');
        $suffix = $blockers->count() > 3 ? ' y otras más' : '';

        throw ValidationException::withMessages([
            'status' => "No puedes publicar una tarea bloqueada. Pendiente de: {$names}{$suffix}.",
        ]);
    }

    /**
     * Tareas disponibles para elegir como dependencia (mismo tenant y visibles
     * para el usuario), excluyendo la propia tarea.
     */
    public function availableTasks(?int $exceptTaskId = null, int $limit = 200): Collection
    {
        return VideoTask::query()
            ->visibleTo()
            ->where('is_pending', false)
            ->when($exceptTaskId, fn ($q) => $q->where('id', '!=', $exceptTaskId))
            ->orderByDesc('task_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'title', 'task_date', 'status', 'channel_id', 'locale']);
    }
}
