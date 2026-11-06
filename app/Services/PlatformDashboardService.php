<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\UsageEvent;
use App\Models\User;
use App\Models\VideoTask;
use Carbon\Carbon;
use Spatie\Activitylog\Models\Activity;

/**
 * Agregados globales para el dashboard de plataforma del Super Admin.
 *
 * Todas las consultas sobre modelos con BelongsToOrganization usan
 * `withoutGlobalScope('organization')` de forma explícita: el resultado no
 * depende de que haya (o no) una empresa activa en la sesión.
 */
class PlatformDashboardService
{
    public function stats(): array
    {
        $monthStart = Carbon::now()->startOfMonth();
        $organizations = Organization::withCount('users')->get();
        $labels = (new Organization)->statusLabels();

        $byStatus = collect(array_keys($labels))
            ->map(fn (string $status) => [
                'status' => $status,
                'label' => $labels[$status],
                'count' => $organizations
                    ->filter(fn (Organization $org) => $org->effectiveStatus() === $status)
                    ->count(),
            ])
            ->values();

        $usageByOrg = UsageEvent::withoutGlobalScope('organization')
            ->where('created_at', '>=', $monthStart)
            ->selectRaw('organization_id, sum(quantity) as total')
            ->groupBy('organization_id')
            ->pluck('total', 'organization_id');

        $tasks = fn () => VideoTask::withoutGlobalScope('organization')
            ->where('is_pending', false);

        $members = fn () => User::whereDoesntHave(
            'roles',
            fn ($query) => $query->where('name', 'Super Admin')
        );

        return [
            'organizations_total' => $organizations->count(),
            'organizations_new_this_month' => $organizations
                ->filter(fn (Organization $org) => $org->created_at?->gte($monthStart))
                ->count(),
            'organizations_by_status' => $byStatus,
            'users_total' => $members()->count(),
            'users_new_this_month' => $members()->where('created_at', '>=', $monthStart)->count(),
            'tasks_total' => $tasks()->count(),
            'tasks_published_this_month' => $tasks()
                ->where('status', 'published')
                ->where('task_date', '>=', $monthStart->toDateString())
                ->count(),
            'ai_usage_this_month' => (int) UsageEvent::withoutGlobalScope('organization')
                ->where('created_at', '>=', $monthStart)
                ->sum('quantity'),
            'recent_organizations' => $this->recentOrganizations($usageByOrg),
            'recent_activity' => $this->recentActivity(),
        ];
    }

    private function recentOrganizations($usageByOrg): array
    {
        return Organization::withCount('users')
            ->latest()
            ->take(5)
            ->get()
            ->map(function (Organization $org) use ($usageByOrg) {
                $status = $org->effectiveStatus();

                return [
                    'id' => $org->id,
                    'name' => $org->name,
                    'status' => $status,
                    'status_label' => $org->statusLabels()[$status] ?? $org->status,
                    'plan' => $org->plan,
                    'users_count' => $org->users_count,
                    'usage_this_month' => (int) ($usageByOrg[$org->id] ?? 0),
                    'created_at' => $org->created_at?->format('d/m/Y'),
                ];
            })
            ->all();
    }

    private function recentActivity(): array
    {
        $organizationNames = Organization::pluck('name', 'id');

        return Activity::query()
            ->with('causer')
            ->latest()
            ->take(8)
            ->get()
            ->map(fn (Activity $activity) => [
                'id' => $activity->id,
                'description' => $activity->description,
                'causer' => $activity->causer?->name,
                'organization' => $activity->organization_id
                    ? ($organizationNames[$activity->organization_id] ?? null)
                    : null,
                'created_at' => $activity->created_at?->diffForHumans(),
            ])
            ->all();
    }
}
