<?php

namespace App\Services;

use App\Enums\VideoTaskStatus;
use App\Models\DayObservation;
use App\Models\ExtraTask;
use App\Models\TimeOff;
use App\Models\User;
use App\Models\Vacation;
use App\Models\VideoTask;
use App\Models\WorkSession;
use App\Support\WorkBlocks;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class PlanningCalendarService
{
    public function __construct(
        private PeruHolidayService $holidays,
    ) {}

    public static function bustCache(?int $orgId = null): void
    {
        $orgId = $orgId ?? Auth::user()?->activeOrganizationId();
        if ($orgId) {
            $key = "planning_bust_{$orgId}";
            Cache::put($key, now()->timestamp, 3600);
        }
    }

    public function snapshot(int $year, int $month, ?Carbon $weekStart = null, ?array $workBlocks = null, array $filters = []): array
    {
        $workBlocks ??= WorkBlocks::all();
        $weekStart = $weekStart ?? Carbon::today()->startOfWeek(Carbon::MONDAY);

        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $monthEnd = $monthStart->copy()->addMonth();

        $monthTasks = $this->loadMonthTasks($monthStart, $monthEnd, $filters);
        $monthExtraTasks = $this->loadMonthExtraTasks($monthStart, $monthEnd, $filters);
        $observationsMap = $this->loadObservationsMap($monthStart, $monthEnd);
        $absencesMap = $this->loadAbsencesMap($monthStart, $monthEnd, $filters);

        [$tasksCount, $blocksMap, $tasksDetailMap] = $this->buildMonthMaps($monthTasks, $workBlocks);
        $hasExtraTasksMap = $this->buildExtraTasksMap($monthExtraTasks);

        [$weekBlockMap, $weekTasksDetailMap, $weekExtraTasksDetailMap] = $this->buildWeekMaps($weekStart, $workBlocks, $filters);

        $pendingCount = VideoTask::visibleTo()->where('is_pending', true)->count();

        return [
            'year' => $year,
            'month' => $month,
            'today' => Carbon::today()->format('Y-m-d'),
            'week_start' => $weekStart->format('Y-m-d'),
            'tasks_count' => $tasksCount,
            'blocks_map' => $blocksMap,
            'week_blocks_map' => $weekBlockMap,
            'tasks_detail_map' => $tasksDetailMap,
            'has_extra_tasks_map' => $hasExtraTasksMap,
            'week_tasks_detail_map' => $weekTasksDetailMap,
            'week_extra_tasks_detail_map' => $weekExtraTasksDetailMap,
            'observations_map' => $observationsMap,
            'absences_map' => $absencesMap,
            'holidays_map' => $this->holidays->forYear($year),
            'work_blocks' => $workBlocks,
            'statuses' => VideoTaskStatus::options(),
            'pending_count' => $pendingCount,
        ];
    }

    /**
     * Aplica filtros opcionales (canal, estado, propiedad, alcance) a una query de tareas.
     * owner: 'mine' = creadas por mí, 'shared' = compartidas conmigo.
     */
    private function applyTaskFilters($query, array $filters, bool $hasChannelColumn = true): void
    {
        if ($hasChannelColumn && ! empty($filters['channel_id'])) {
            $query->where('channel_id', (int) $filters['channel_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $owner = $filters['owner'] ?? null;
        if ($owner === 'mine') {
            $query->where('created_by', Auth::id());
        } elseif ($owner === 'shared') {
            $query->whereHas('shares', fn ($q) => $q
                ->where('shared_with_user_id', Auth::id())
                ->whereNotNull('accepted_at'));
        }

        $this->applyScope($query, $filters);
    }

    /**
     * Alcance del calendario:
     * - mine: propias + compartidas aceptadas
     * - group: tareas del grupo de trabajo indicado
     * - global (o sin scope): todo lo visible (un Admin ve toda la empresa)
     */
    private function applyScope($query, array $filters): void
    {
        $scope = $filters['scope'] ?? null;

        if ($scope === 'group') {
            $query->where('work_group_id', (int) ($filters['group_id'] ?? 0));

            return;
        }

        if ($scope === 'mine') {
            $userId = Auth::id();

            $query->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)
                    ->orWhereHas('shares', fn ($sq) => $sq
                        ->where('shared_with_user_id', $userId)
                        ->whereNotNull('accepted_at'));
            });
        }
    }

    private function loadMonthTasks(Carbon $start, Carbon $end, array $filters = []): Collection
    {
        $tasks = VideoTask::query()
            ->visibleTo()
            ->with('channel', 'sessions', 'shares.sharedByUser')
            ->where('task_date', '>=', $start)
            ->where('task_date', '<', $end)
            ->where('is_pending', false)
            ->orderBy('task_date')
            ->orderBy('time_range')
            ->tap(fn ($q) => $this->applyTaskFilters($q, $filters))
            ->get();

        $map = [];

        foreach ($tasks as $task) {
            $primaryKey = $task->task_date->format('Y-m-d');
            $map[$primaryKey][] = $task;

            foreach ($task->sessions as $session) {
                $sessionKey = $session->date->format('Y-m-d');
                if ($sessionKey === $primaryKey) {
                    continue;
                }
                if ($sessionKey < $start->format('Y-m-d') || $sessionKey >= $end->format('Y-m-d')) {
                    continue;
                }
                $map[$sessionKey][] = (object) [
                    'id' => $task->id,
                    'task_date' => $session->date,
                    'time_range' => $session->time_range,
                    'title' => $task->title,
                    'status' => $session->status,
                    'channel_id' => $task->channel_id,
                    'created_by' => $task->created_by,
                    'channel' => $task->channel,
                    'sessions' => collect(),
                    'is_session' => true,
                ];
            }
        }

        $orphanSessions = WorkSession::where('date', '>=', $start)
            ->where('date', '<', $end)
            ->with('videoTask.channel')
            ->whereHas('videoTask', function ($q) use ($start, $end, $filters) {
                $q->visibleTo()
                    ->where(fn ($qq) => $qq->where('task_date', '<', $start)->orWhere('task_date', '>=', $end));
                $this->applyTaskFilters($q, $filters);
            })
            ->get();

        foreach ($orphanSessions as $session) {
            $sessionKey = $session->date->format('Y-m-d');
            $task = $session->videoTask;
            if (! isset($map[$sessionKey])) {
                $map[$sessionKey] = [];
            }
            $map[$sessionKey][] = (object) [
                'id' => $task->id,
                'task_date' => $session->date,
                'time_range' => $session->time_range,
                'title' => $task->title,
                'status' => $session->status,
                'channel_id' => $task->channel_id,
                'created_by' => $task->created_by,
                'channel' => $task->channel,
                'sessions' => collect(),
                'is_session' => true,
            ];
        }

        return collect($map)->map(fn ($day) => collect($day));
    }

    private function loadMonthExtraTasks(Carbon $start, Carbon $end, array $filters = []): Collection
    {
        return ExtraTask::query()
            ->visibleTo()
            ->with('shares.sharedByUser')
            ->where('task_date', '>=', $start)
            ->where('task_date', '<', $end)
            ->tap(function ($q) use ($filters) {
                // ExtraTask no tiene canal: se excluyen al filtrar por canal.
                if (! empty($filters['channel_id'])) {
                    $q->whereRaw('1 = 0');
                }
                $this->applyTaskFilters($q, $filters, false);
            })
            ->get()
            ->groupBy(fn (ExtraTask $task) => $task->task_date->format('Y-m-d'));
    }

    private function loadAbsencesMap(Carbon $start, Carbon $end, array $filters = []): array
    {
        $user = Auth::user();
        $scope = $filters['scope'] ?? ($user->hasRole(['Super Admin', 'Admin']) ? 'global' : 'mine');

        $userIds = match ($scope) {
            'mine' => collect([$user->id]),
            'group' => User::where('organization_id', $user->activeOrganizationId())
                ->where('work_group_id', (int) ($filters['group_id'] ?? 0))
                ->pluck('id'),
            default => User::where('organization_id', $user->activeOrganizationId())->pluck('id'),
        };

        $vacations = Vacation::query()
            ->whereIn('user_id', $userIds)
            ->where('status', 'aprobado')
            ->where('start_date', '<', $end)
            ->where('end_date', '>=', $start)
            ->get(['user_id', 'start_date', 'end_date', 'type']);

        $timeOffs = TimeOff::query()
            ->whereIn('user_id', $userIds)
            ->where('status', 'aprobado')
            ->where('date', '>=', $start)
            ->where('date', '<', $end)
            ->get(['user_id', 'date', 'type']);

        $map = [];

        foreach ($vacations as $v) {
            $s = $v->start_date instanceof Carbon ? $v->start_date : Carbon::parse($v->start_date);
            $e = $v->end_date instanceof Carbon ? $v->end_date : Carbon::parse($v->end_date);
            $cursor = $s->copy()->max($start);
            $rangeEnd = $e->copy()->min($end->copy()->subDay());
            while ($cursor <= $rangeEnd) {
                $key = $cursor->format('Y-m-d');
                $map[$key][] = [
                    'type' => 'vacation',
                    'label' => 'Vacaciones',
                ];
                $cursor->addDay();
            }
        }

        foreach ($timeOffs as $t) {
            $key = $t->date instanceof Carbon ? $t->date->format('Y-m-d') : Carbon::parse($t->date)->format('Y-m-d');
            $map[$key][] = [
                'type' => 'time_off',
                'label' => 'Permiso: '.match ($t->type) {
                    'medico' => 'Medico',
                    'personal' => 'Personal',
                    'tramite' => 'Tramite',
                    default => 'Otro',
                },
            ];
        }

        return $map;
    }

    private function loadObservationsMap(Carbon $start, Carbon $end): array
    {
        $user = Auth::user();

        $query = DayObservation::query()
            ->where('task_date', '>=', $start)
            ->where('task_date', '<', $end)
            ->where('organization_id', $user->activeOrganizationId())
            ->where('created_by', $user->id);

        return $query->get()
            ->keyBy(fn (DayObservation $obs) => $obs->task_date->format('Y-m-d'))
            ->map(fn (DayObservation $obs) => true)
            ->all();
    }

    private function buildMonthMaps(Collection $monthTasks, array $workBlocks): array
    {
        $tasksCount = [];
        $blocksMap = [];
        $tasksDetailMap = [];

        foreach ($monthTasks as $dayKey => $dayTasks) {
            $tasksCount[$dayKey] = $dayTasks->count();
            $blocksMap[$dayKey] = $this->buildBlockCounts($dayTasks, $workBlocks);
            $tasksDetailMap[$dayKey] = $dayTasks
                ->map(fn ($task) => $this->serializeSummary($task))
                ->values()
                ->all();
        }

        return [$tasksCount, $blocksMap, $tasksDetailMap];
    }

    private function buildExtraTasksMap(Collection $extraTasks): array
    {
        $map = [];
        foreach ($extraTasks as $dayKey => $tasks) {
            $map[$dayKey] = $tasks->count();
        }

        return $map;
    }

    private function buildWeekMaps(Carbon $weekStart, array $workBlocks, array $filters = []): array
    {
        $weekEnd = $weekStart->copy()->addDays(7);

        $weekTasks = VideoTask::query()
            ->visibleTo()
            ->with('channel', 'sessions', 'shares.sharedByUser')
            ->where('task_date', '>=', $weekStart)
            ->where('task_date', '<', $weekEnd)
            ->where('is_pending', false)
            ->orderBy('task_date')
            ->orderBy('time_range')
            ->tap(fn ($q) => $this->applyTaskFilters($q, $filters))
            ->get();

        $weekExtraTasks = ExtraTask::query()
            ->visibleTo()
            ->with('shares.sharedByUser')
            ->where('task_date', '>=', $weekStart)
            ->where('task_date', '<', $weekEnd)
            ->tap(function ($q) use ($filters) {
                if (! empty($filters['channel_id'])) {
                    $q->whereRaw('1 = 0');
                }
                $this->applyTaskFilters($q, $filters, false);
            })
            ->orderBy('task_date')
            ->orderBy('time_range')
            ->get();

        $weekBlockMap = [];
        $weekTasksDetailMap = [];
        $weekExtraTasksDetailMap = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $iso = $weekStart->copy()->addDays($offset)->format('Y-m-d');
            $weekBlockMap[$iso] = WorkBlocks::emptyCounts($workBlocks);
            $weekTasksDetailMap[$iso] = [];
            $weekExtraTasksDetailMap[$iso] = [];
        }

        foreach ($weekTasks as $task) {
            $primaryKey = $task->task_date->format('Y-m-d');

            if (isset($weekBlockMap[$primaryKey])) {
                if (isset($weekBlockMap[$primaryKey][$task->time_range])) {
                    $weekBlockMap[$primaryKey][$task->time_range]++;
                }
                $weekTasksDetailMap[$primaryKey][] = $this->serializeSummary($task);
            }

            foreach ($task->sessions as $session) {
                $sessionKey = $session->date->format('Y-m-d');
                if ($sessionKey === $primaryKey) {
                    continue;
                }
                if (! isset($weekBlockMap[$sessionKey])) {
                    continue;
                }

                if ($session->time_range && isset($weekBlockMap[$sessionKey][$session->time_range])) {
                    $weekBlockMap[$sessionKey][$session->time_range]++;
                }
                $weekTasksDetailMap[$sessionKey][] = [
                    'id' => $task->id,
                    'session_id' => $session->id,
                    'time_range' => $session->time_range,
                    'title' => $task->title,
                    'status' => $session->status,
                    'is_session' => true,
                    'channel_id' => $task->channel_id,
                    'created_by' => $task->created_by,
                    'channel' => $task->channel
                        ? ['name' => $task->channel->name, 'color' => $task->channel->color]
                        : null,
                ];
            }
        }

        $orphanSessions = WorkSession::where('date', '>=', $weekStart)
            ->where('date', '<', $weekEnd)
            ->with('videoTask.channel')
            ->whereHas('videoTask', function ($q) use ($weekStart, $weekEnd, $filters) {
                $q->visibleTo()
                    ->where(fn ($qq) => $qq->where('task_date', '<', $weekStart)->orWhere('task_date', '>=', $weekEnd));
                $this->applyTaskFilters($q, $filters);
            })
            ->get();

        foreach ($orphanSessions as $session) {
            $sessionKey = $session->date->format('Y-m-d');
            $task = $session->videoTask;

            if ($session->time_range && isset($weekBlockMap[$sessionKey][$session->time_range])) {
                $weekBlockMap[$sessionKey][$session->time_range]++;
            }
            $weekTasksDetailMap[$sessionKey][] = [
                'id' => $task->id,
                'session_id' => $session->id,
                'time_range' => $session->time_range,
                'title' => $task->title,
                'status' => $session->status,
                'is_session' => true,
                'channel_id' => $task->channel_id,
                'created_by' => $task->created_by,
                'channel' => $task->channel
                    ? ['name' => $task->channel->name, 'color' => $task->channel->color]
                    : null,
            ];
        }

        foreach ($weekExtraTasks as $task) {
            $iso = $task->task_date->format('Y-m-d');
            if (isset($weekExtraTasksDetailMap[$iso])) {
                $currentUserId = Auth::id();
                $myShare = $task->shares->firstWhere('shared_with_user_id', $currentUserId);
                $weekExtraTasksDetailMap[$iso][] = [
                    'id' => 'e'.$task->id,
                    'task_date' => $task->task_date->format('Y-m-d'),
                    'time_range' => $task->time_range,
                    'title' => $task->title,
                    'description' => $task->description,
                    'status' => $task->status,
                    'location' => $task->location,
                    'is_extra' => true,
                    'created_by' => $task->created_by,
                    'shared_by_user_name' => $myShare?->sharedByUser?->name,
                    'share_role' => $myShare?->role,
                ];
            }
        }

        return [$weekBlockMap, $weekTasksDetailMap, $weekExtraTasksDetailMap];
    }

    public function tasksForDate(string $date, ?int $orgId = null, array $filters = []): array
    {
        $tasks = VideoTask::query()
            ->visibleTo()
            ->with(['channel', 'shares.sharedByUser'])
            ->where('task_date', '>=', $date)
            ->where('task_date', '<', Carbon::parse($date)->addDay())
            ->where('is_pending', false)
            ->tap(fn ($q) => $this->applyScope($q, $filters))
            ->orderBy('time_range')
            ->get()
            ->map(fn (VideoTask $task) => $this->serializeDetail($task))
            ->values()
            ->all();

        $sessionEntries = WorkSession::whereDate('date', $date)
            ->with('videoTask.channel')
            ->whereHas('videoTask', function ($q) use ($orgId, $filters) {
                $q->visibleTo();

                if ($orgId) {
                    $q->where('organization_id', $orgId);
                }

                $this->applyScope($q, $filters);
            })
            ->get()
            ->filter(fn ($s) => $s->videoTask->task_date->format('Y-m-d') !== $date)
            ->map(fn ($s) => $this->serializeDetailFromSession($s))
            ->values()
            ->all();

        return array_merge($tasks, $sessionEntries);
    }

    private function serializeDetailFromSession(WorkSession $session): array
    {
        $task = $session->videoTask;

        return [
            'id' => $task->id,
            'session_id' => $session->id,
            'task_date' => $session->date->format('Y-m-d'),
            'time_range' => $session->time_range,
            'title' => $task->title,
            'script' => $task->script,
            'copy' => $task->copy,
            'notes' => $task->notes,
            'key_phrases' => $task->key_phrases,
            'youtube_url' => $task->youtube_url,
            'status' => $session->status,
            'locale' => $session->locale ?: ($task->locale ?: 'es'),
            'is_session' => true,
            'work_group_id' => $task->work_group_id,
            'channel' => $task->channel
                ? ['name' => $task->channel->name, 'color' => $task->channel->color]
                : null,
        ];
    }

    private function buildBlockCounts(Collection $dayTasks, array $workBlocks): array
    {
        $counts = WorkBlocks::emptyCounts($workBlocks);

        foreach ($dayTasks as $task) {
            if (isset($counts[$task->time_range])) {
                $counts[$task->time_range]++;
            }
        }

        return $counts;
    }

    private function serializeSummary($task): array
    {
        return [
            'id' => $task->id,
            'time_range' => $task->time_range,
            'title' => $task->title,
            'status' => $task->status,
            'channel_id' => $task->channel_id ?? null,
            'created_by' => $task->created_by ?? null,
            'work_group_id' => $task->work_group_id ?? null,
            'channel' => $task->channel
                ? ['id' => $task->channel->id, 'name' => $task->channel->name, 'color' => $task->channel->color]
                : null,
        ];
    }

    private function serializeDetail(VideoTask $task): array
    {
        $currentUserId = Auth::id();
        $myShare = $task->shares->firstWhere('shared_with_user_id', $currentUserId);

        return [
            'id' => $task->id,
            'task_date' => $task->task_date->format('Y-m-d'),
            'time_range' => $task->time_range,
            'title' => $task->title,
            'script' => $task->script,
            'copy' => $task->copy,
            'notes' => $task->notes,
            'key_phrases' => $task->key_phrases,
            'youtube_url' => $task->youtube_url,
            'status' => $task->status,
            'created_by' => $task->created_by,
            'channel_id' => $task->channel_id,
            'work_group_id' => $task->work_group_id,
            'locale' => $task->locale ?: 'es',
            'channel' => $task->channel
                ? ['id' => $task->channel->id, 'name' => $task->channel->name, 'color' => $task->channel->color]
                : null,
            'shared_by_user_name' => $myShare?->sharedByUser?->name,
            'share_role' => $myShare?->role,
        ];
    }
}
