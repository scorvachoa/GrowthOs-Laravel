<?php

namespace App\Http\Controllers;

use App\Enums\VideoTaskStatus;
use App\Models\Channel;
use App\Models\ExtraTask;
use App\Models\Idea;
use App\Models\User;
use App\Models\VideoTask;
use App\Support\FullTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Búsqueda global del command palette (Ctrl+K).
 *
 * Devuelve resultados agrupados por tipo y **sólo** los tipos que el usuario
 * puede ver según sus permisos. No hay `can:*` en la ruta porque la respuesta
 * es un conjunto heterogéneo: cada grupo se poda por permiso y, en el caso de
 * tareas y extras, por `visibleTo()` (propias + compartidas aceptadas).
 */
class SearchController extends Controller
{
    private const PER_GROUP = 5;

    public function index(Request $request)
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $user = $request->user();
        $q = trim($validated['q']);
        $like = '%'.addcslashes($q, '%_\\').'%';

        // Modo plataforma: sin empresa activa no hay contexto tenant que buscar.
        // (El Super Admin conserva acceso global en el modelo, así que sin este
        // corte la búsqueda devolvería datos de todas las empresas mezclados.)
        if ($user->hasRole('Super Admin') && ! $user->activeOrganizationId()) {
            return response()->json([
                'query' => $q,
                'groups' => [],
                'total' => 0,
            ]);
        }

        $groups = [];

        if ($user->can('view planning')) {
            $groups[] = $this->taskGroup($q, $like);
            $groups[] = $this->extraGroup($like);
        }

        if ($user->can('view ideas')) {
            $groups[] = $this->ideaGroup($q, $like);
        }

        if ($user->can('view users')) {
            $groups[] = $this->userGroup($user, $like);
        }

        if ($user->can('view empresa')) {
            $groups[] = $this->channelGroup($user, $like);
        }

        $groups = array_values(array_filter($groups, fn (array $group) => $group['items'] !== []));

        return response()->json([
            'query' => $q,
            'groups' => $groups,
            'total' => array_sum(array_map(fn (array $group) => count($group['items']), $groups)),
        ]);
    }

    private function taskGroup(string $q, string $like): array
    {
        $useFullText = FullTextSearch::applies($q);

        $tasks = VideoTask::query()
            ->visibleTo()
            ->where('is_pending', false)
            ->where(function (Builder $query) use ($like, $q, $useFullText) {
                if ($useFullText) {
                    $query->whereRaw(
                        'MATCH(title, script, copy, notes) AGAINST (? IN BOOLEAN MODE)',
                        [FullTextSearch::booleanTerm($q)]
                    );

                    return;
                }

                $query->where('title', 'like', $like)
                    ->orWhere('script', 'like', $like)
                    ->orWhere('copy', 'like', $like)
                    ->orWhere('notes', 'like', $like);
            })
            ->orderByDesc('task_date')
            ->orderBy('time_range')
            ->limit(self::PER_GROUP)
            ->get(['id', 'task_date', 'time_range', 'title', 'status']);

        return [
            'key' => 'tasks',
            'label' => 'Tareas',
            'items' => $tasks->map(fn (VideoTask $task) => [
                'id' => $task->id,
                'type' => 'task',
                'title' => $task->title,
                'subtitle' => $this->taskSubtitle($task->task_date?->format('d/m/Y'), $task->time_range),
                'status' => $task->status,
                'status_label' => VideoTaskStatus::labelFor($task->status),
                'url' => '/tasks/'.$task->id,
            ])->all(),
        ];
    }

    private function extraGroup(string $like): array
    {
        $extras = ExtraTask::query()
            ->visibleTo()
            ->where(function (Builder $query) use ($like) {
                $query->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->orderByDesc('task_date')
            ->orderBy('time_range')
            ->limit(self::PER_GROUP)
            ->get(['id', 'task_date', 'time_range', 'title', 'status']);

        return [
            'key' => 'extras',
            'label' => 'Tareas extra',
            'items' => $extras->map(fn (ExtraTask $extra) => [
                'id' => $extra->id,
                'type' => 'extra',
                'title' => $extra->title,
                'subtitle' => $this->taskSubtitle($extra->task_date?->format('d/m/Y'), $extra->time_range),
                'status' => $extra->status,
                'status_label' => VideoTaskStatus::labelFor((string) $extra->status),
                // Las extras no tienen ficha propia: se abre el calendario en su día.
                'url' => $extra->task_date
                    ? '/planning?date='.$extra->task_date->format('Y-m-d')
                    : '/planning',
            ])->all(),
        ];
    }

    private function ideaGroup(string $q, string $like): array
    {
        $ideas = Idea::query()
            ->where('content', 'like', $like)
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->limit(self::PER_GROUP)
            ->get(['id', 'channel_id', 'content']);

        $url = '/ideas?q='.urlencode($q);

        return [
            'key' => 'ideas',
            'label' => 'Ideas',
            'items' => $ideas->map(fn (Idea $idea) => [
                'id' => $idea->id,
                'type' => 'idea',
                'title' => Str::limit($idea->content, 90),
                'subtitle' => 'Idea',
                'url' => $idea->channel_id
                    ? $url.'&channel_id='.$idea->channel_id
                    : $url,
            ])->all(),
        ];
    }

    private function userGroup(User $user, string $like): array
    {
        $orgId = $user->activeOrganizationId();

        $users = User::query()
            ->when($orgId, fn (Builder $query) => $query->where('organization_id', $orgId))
            ->when(
                ! $user->hasRole('Super Admin'),
                fn (Builder $query) => $query->whereDoesntHave(
                    'roles',
                    fn (Builder $role) => $role->where('name', 'Super Admin')
                )
            )
            ->where(function (Builder $query) use ($like) {
                $query->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            })
            ->orderBy('name')
            ->limit(self::PER_GROUP)
            ->get(['id', 'name', 'email']);

        return [
            'key' => 'users',
            'label' => 'Usuarios',
            'items' => $users->map(fn (User $match) => [
                'id' => $match->id,
                'type' => 'user',
                'title' => $match->name,
                'subtitle' => $match->email,
                // No hay ficha de usuario: el listado filtrado por nombre es el
                // destino más cercano (y respeta el permiso de la ruta).
                'url' => '/users?search='.urlencode($match->name),
            ])->all(),
        ];
    }

    private function channelGroup(User $user, string $like): array
    {
        $channels = Channel::query()
            ->where('name', 'like', $like)
            ->orderBy('name')
            ->limit(self::PER_GROUP)
            ->get(['id', 'name', 'color']);

        $canPlan = $user->can('view planning');

        return [
            'key' => 'channels',
            'label' => 'Canales',
            'items' => $channels->map(fn (Channel $channel) => [
                'id' => $channel->id,
                'type' => 'channel',
                'title' => $channel->name,
                'subtitle' => 'Canal',
                'color' => $channel->color,
                // El calendario filtrado por canal es más útil que la página de
                // empresa, pero sólo si el usuario puede entrar a planificación.
                'url' => $canPlan
                    ? '/planning?channel_id='.$channel->id
                    : '/company',
            ])->all(),
        ];
    }

    private function taskSubtitle(?string $date, ?string $timeRange): string
    {
        return trim(implode(' · ', array_filter([$date, $timeRange])), ' ·');
    }
}
