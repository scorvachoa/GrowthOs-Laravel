<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationSubscriptionEvent;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de suscripciones de la plataforma: estado comercial de cada empresa
 * (plan, trial, suspensiones) e historial de eventos.
 *
 * Las lecturas del historial se hacen con `withoutGlobalScope('organization')`
 * porque la consola es global y no debe depender de la empresa activa en sesión.
 */
class SubscriptionController extends Controller
{
    private const EVENTS_PER_PAGE = 20;

    private const TRIAL_WARNING_DAYS = 7;

    public function index(Request $request, SubscriptionService $subscriptions): Response
    {
        // Persiste los trials vencidos para que el historial y las métricas no
        // dependan de que el scheduler haya corrido.
        $subscriptions->syncExpiredTrials();

        $filters = [
            'search' => trim((string) $request->query('search')),
            'status' => (string) $request->query('status'),
            'plan' => (string) $request->query('plan'),
            'type' => (string) $request->query('type'),
        ];

        $organizations = Organization::query()
            ->withCount('users')
            ->when($filters['search'] !== '', fn ($query) => $query
                ->where('name', 'like', '%'.$filters['search'].'%'))
            ->when(array_key_exists($filters['status'], (new Organization)->statusLabels()), fn ($query) => $query
                ->where('status', $filters['status']))
            ->when($filters['plan'] !== '', fn ($query) => $query->where('plan', $filters['plan']))
            ->orderBy('name')
            ->get()
            ->map(fn (Organization $organization) => $this->presentOrganization($organization));

        return Inertia::render('Admin/Subscriptions', [
            'organizations' => $organizations,
            'summary' => $this->summary(),
            'events' => $this->eventsQuery($filters)
                ->paginate(self::EVENTS_PER_PAGE)
                ->withQueryString()
                ->through(fn (OrganizationSubscriptionEvent $event) => $event->toPanelArray()),
            'filters' => $filters,
            'statusOptions' => collect((new Organization)->statusLabels())
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'planOptions' => Organization::query()
                ->whereNotNull('plan')
                ->where('plan', '!=', '')
                ->distinct()
                ->orderBy('plan')
                ->pluck('plan')
                ->map(fn (string $plan) => ['value' => $plan, 'label' => $plan])
                ->values(),
            'typeOptions' => collect(OrganizationSubscriptionEvent::typeLabels())
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                ->values(),
        ]);
    }

    private function summary(): array
    {
        $organizations = Organization::query()->get();

        $byStatus = fn (string $status) => $organizations
            ->filter(fn (Organization $organization) => $organization->effectiveStatus() === $status)
            ->count();

        return [
            'total' => $organizations->count(),
            'active' => $byStatus(Organization::STATUS_ACTIVE),
            'trial' => $byStatus(Organization::STATUS_TRIAL),
            'suspended' => $byStatus(Organization::STATUS_SUSPENDED),
            'expired' => $byStatus(Organization::STATUS_EXPIRED),
            'trial_ending_soon' => $organizations
                ->filter(fn (Organization $organization) => $organization->effectiveStatus() === Organization::STATUS_TRIAL
                    && $organization->trial_ends_at?->lte(Carbon::now()->addDays(self::TRIAL_WARNING_DAYS)))
                ->count(),
            'events_this_month' => OrganizationSubscriptionEvent::withoutGlobalScope('organization')
                ->where('created_at', '>=', Carbon::now()->startOfMonth())
                ->count(),
        ];
    }

    private function eventsQuery(array $filters)
    {
        return OrganizationSubscriptionEvent::withoutGlobalScope('organization')
            ->with(['organization', 'causedBy'])
            ->when($filters['type'] !== '', fn ($query) => $query->where('type', $filters['type']))
            ->when($filters['search'] !== '', fn ($query) => $query->whereHas('organization', fn ($organization) => $organization
                ->where('name', 'like', '%'.$filters['search'].'%')))
            ->latest();
    }

    private function presentOrganization(Organization $organization): array
    {
        $status = $organization->effectiveStatus();
        $trialEndsAt = $organization->trial_ends_at;

        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'status' => $status,
            'status_label' => $organization->statusLabels()[$status] ?? $organization->status,
            'plan' => $organization->plan,
            'trial_ends_at' => $trialEndsAt?->toDateString(),
            'trial_days_left' => $status === Organization::STATUS_TRIAL && $trialEndsAt
                ? (int) Carbon::now()->startOfDay()->diffInDays($trialEndsAt->copy()->startOfDay(), false)
                : null,
            'users_count' => $organization->users_count,
            'created_at' => $organization->created_at?->toDateString(),
        ];
    }
}
