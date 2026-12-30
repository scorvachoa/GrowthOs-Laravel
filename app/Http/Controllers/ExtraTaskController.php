<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExtraTaskRequest;
use App\Http\Resources\ExtraTaskResource;
use App\Models\ExtraTask;
use App\Services\PlanningCalendarService;
use App\Services\TaskShareService;
use App\Support\TimeRange;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ExtraTaskController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', ExtraTask::class);

        $request->validate(['fecha' => ['required', 'date']]);

        return response()->json(
            ExtraTask::query()
                ->visibleTo()
                ->with('shares.sharedByUser', 'shares.sharedWithUser')
                ->where('task_date', '>=', $request->string('fecha'))
                ->where('task_date', '<', Carbon::parse($request->string('fecha'))->addDay())
                ->orderBy('time_range')
                ->get()
                ->map(fn (ExtraTask $task) => $this->serialize($task))
                ->values()
                ->all()
        );
    }

    public function store(StoreExtraTaskRequest $request, TaskShareService $shareService)
    {
        $validated = $request->validated();

        $validated['created_by'] = auth()->id();

        // Sólo un manager reasigna el grupo; el resto hereda el suyo.
        if (! $request->user()->hasRole(['Super Admin', 'Admin'])) {
            unset($validated['work_group_id']);
        }

        $sharedUserIds = $validated['shared_user_ids'] ?? null;
        $sharedRoles = $validated['shared_roles'] ?? [];
        unset($validated['shared_user_ids'], $validated['shared_roles']);

        $task = ExtraTask::create($validated);

        if ($sharedUserIds !== null) {
            $shareService->sync($task, $sharedUserIds, $sharedRoles);
        }

        PlanningCalendarService::bustCache();

        return response()->json([
            'ok' => true,
            'task' => $this->serialize($task),
        ], 201);
    }

    public function update(StoreExtraTaskRequest $request, ExtraTask $extraTask, TaskShareService $shareService)
    {
        Gate::authorize('update', $extraTask);
        $validated = $request->validated();

        if (! $request->user()->hasRole(['Super Admin', 'Admin'])) {
            unset($validated['work_group_id']);
        } elseif (array_key_exists('work_group_id', $validated) && $validated['work_group_id'] === null) {
            $validated['work_group_id'] = ExtraTask::workGroupIdForCreator($extraTask->created_by);
        }

        $sharedUserIds = $validated['shared_user_ids'] ?? null;
        $sharedRoles = $validated['shared_roles'] ?? [];
        unset($validated['shared_user_ids'], $validated['shared_roles']);

        $extraTask->update($validated);

        // Sólo el creador administra los shares (igual que TaskShareController).
        if ($sharedUserIds !== null && $extraTask->created_by === auth()->id()) {
            $shareService->sync($extraTask, $sharedUserIds, $sharedRoles);
        }

        PlanningCalendarService::bustCache();

        return response()->json([
            'ok' => true,
            'task' => $this->serialize($extraTask),
        ]);
    }

    public function destroy(ExtraTask $extraTask)
    {
        Gate::authorize('delete', $extraTask);

        $extraTask->delete();
        PlanningCalendarService::bustCache();

        return response()->json(['ok' => true]);
    }

    /**
     * Mueve la tarea extra a otra fecha/bloque (drag & drop del calendario
     * semanal). Se rechaza si el bloque ya tiene otra tarea extra.
     */
    public function move(Request $request, ExtraTask $extraTask)
    {
        Gate::authorize('update', $extraTask);

        $validated = $request->validate([
            'task_date' => ['required', 'date'],
            'time_range' => ['required', 'string', 'max:32'],
        ]);

        if (! TimeRange::endsAfterStart($validated['time_range'])) {
            throw ValidationException::withMessages([
                'time_range' => TimeRange::INVALID_MESSAGE,
            ]);
        }

        $conflict = ExtraTask::query()
            ->where('task_date', '>=', $validated['task_date'])
            ->where('task_date', '<', Carbon::parse($validated['task_date'])->addDay())
            ->where('time_range', $validated['time_range'])
            ->where('id', '!=', $extraTask->id)
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'time_range' => 'Ese bloque ya tiene otra tarea extra.',
            ]);
        }

        $extraTask->update([
            'task_date' => $validated['task_date'],
            'time_range' => $validated['time_range'],
        ]);

        PlanningCalendarService::bustCache();

        return response()->json([
            'ok' => true,
            'task' => $this->serialize($extraTask),
        ]);
    }

    private function serialize(ExtraTask $task): array
    {
        return ExtraTaskResource::make($task)->resolve();
    }
}
