<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Organization;
use App\Models\OrganizationSubscriptionEvent;
use App\Models\User;
use App\Models\VideoTask;
use App\Services\QuotaService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class OrganizationController extends Controller
{
    public function index(Request $request, QuotaService $quota): Response
    {
        $search = trim((string) $request->query('search'));
        $status = (string) $request->query('status');

        $query = Organization::query()->withCount('users');

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($status !== '' && array_key_exists($status, (new Organization)->statusLabels())) {
            $query->where('status', $status);
        }

        $organizations = $query->orderBy('name')->get()->map(function (Organization $org) use ($quota) {
            $effective = $org->effectiveStatus();

            return [
                'id' => $org->id,
                'name' => $org->name,
                'status' => $effective,
                'status_label' => $org->statusLabels()[$effective] ?? $org->status,
                'plan' => $org->plan,
                'trial_ends_at' => $org->trial_ends_at?->toDateString(),
                'users_count' => $org->users_count,
                'usage_this_month' => $quota->monthlyUsage($org),
                'created_at' => $org->created_at?->toDateString(),
            ];
        });

        return Inertia::render('Admin/Companies/Index', [
            'organizations' => $organizations,
            'statusOptions' => collect((new Organization)->statusLabels())
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function show(Organization $organization, QuotaService $quota): Response
    {
        $effective = $organization->effectiveStatus();

        $tasks = fn () => VideoTask::withoutGlobalScope('organization')
            ->where('organization_id', $organization->id);

        $users = User::query()
            ->where('organization_id', $organization->id)
            ->with('roles')
            ->orderBy('name')
            ->take(10)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
                'created_at' => $user->created_at?->format('d/m/Y'),
            ]);

        $activity = Activity::query()
            ->where('organization_id', $organization->id)
            ->latest()
            ->take(10)
            ->get()
            ->map(fn (Activity $log) => [
                'id' => $log->id,
                'description' => $log->description,
                'causer' => $log->causer?->name,
                'created_at' => $log->created_at?->diffForHumans(),
            ]);

        return Inertia::render('Admin/Companies/Show', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'logo_url' => $organization->logo_path
                    ? Storage::url($organization->logo_path)
                    : null,
                'primary_color' => $organization->primary_color,
                'status' => $effective,
                'status_label' => $organization->statusLabels()[$effective] ?? $organization->status,
                'plan' => $organization->plan,
                'trial_ends_at' => $organization->trial_ends_at?->toDateString(),
                'created_at' => $organization->created_at?->format('d/m/Y'),
                'admin_invite_code' => $organization->admin_invite_code,
                'invite_code' => $organization->invite_code,
            ],
            'metrics' => [
                'users' => User::where('organization_id', $organization->id)->count(),
                'channels' => Channel::withoutGlobalScope('organization')
                    ->where('organization_id', $organization->id)
                    ->count(),
                'tasks' => $tasks()->count(),
                'published' => $tasks()->where('status', 'published')->count(),
                'usage_this_month' => $quota->monthlyUsage($organization),
            ],
            'users' => $users,
            'activity' => $activity,
            'subscriptionEvents' => OrganizationSubscriptionEvent::withoutGlobalScope('organization')
                ->with('causedBy')
                ->where('organization_id', $organization->id)
                ->latest()
                ->take(15)
                ->get()
                ->map(fn (OrganizationSubscriptionEvent $event) => $event->toPanelArray())
                ->values(),
        ]);
    }

    public function suspend(Request $request, Organization $organization, SubscriptionService $subscriptions)
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $previousStatus = $organization->status;

        $organization->update(['status' => Organization::STATUS_SUSPENDED]);
        $subscriptions->suspended($organization, $previousStatus, $data['note'] ?? null);
        $this->logAdminAction($organization, 'admin.organization.suspended', [
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', "Empresa \"{$organization->name}\" suspendida.");
    }

    public function activate(Request $request, Organization $organization, SubscriptionService $subscriptions)
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $previousStatus = $organization->status;

        $organization->update(['status' => Organization::STATUS_ACTIVE]);
        $subscriptions->reactivated($organization, $previousStatus, $data['note'] ?? null);
        $this->logAdminAction($organization, 'admin.organization.activated', [
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', "Empresa \"{$organization->name}\" reactivada.");
    }

    public function setPlan(Request $request, Organization $organization, SubscriptionService $subscriptions)
    {
        $data = $request->validate([
            'plan' => ['nullable', 'string', 'max:30'],
            'trial_ends_at' => ['nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $previous = [
            'plan' => $organization->plan,
            'status' => $organization->status,
        ];

        // El date input llega como Y-m-d: guardamos el final del día para que el
        // trial cubra completo el día elegido. Si la empresa estaba expirada y
        // se le da un trial vigente, recupera el estado `trial`.
        $trialEndsAt = isset($data['trial_ends_at'])
            ? Carbon::parse($data['trial_ends_at'])->endOfDay()
            : null;

        $status = $organization->status;
        if ($trialEndsAt?->isFuture() && $status === Organization::STATUS_EXPIRED) {
            $status = Organization::STATUS_TRIAL;
        }

        $organization->update([
            'plan' => $data['plan'] ?? null,
            'trial_ends_at' => $trialEndsAt,
            'status' => $status,
        ]);

        $subscriptions->planUpdated($organization, $previous, $data['note'] ?? null);

        $this->logAdminAction($organization, 'admin.organization.plan_updated', [
            'plan' => $organization->plan,
            'trial_ends_at' => $organization->trial_ends_at?->toDateString(),
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', "Plan de \"{$organization->name}\" actualizado.");
    }

    private function logAdminAction(Organization $organization, string $description, array $properties = []): void
    {
        $activity = activity('admin')
            ->performedOn($organization)
            ->causedBy(request()->user())
            ->withProperties($properties)
            ->log($description);

        $activity?->forceFill(['organization_id' => $organization->id])->save();
    }
}
