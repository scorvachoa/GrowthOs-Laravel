<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreChannelRequest;
use App\Http\Requests\StoreOrganizationRequest;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Models\Channel;
use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\PlatformSettings;
use App\Models\ReportHistory;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\WorkGroup;
use App\Services\Facebook\AuthService;
use App\Services\Integrations\IntegrationKeyResolver;
use App\Services\Integrations\IntegrationPanelPresenter;
use App\Services\RoleProvisioningService;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function index(AuthService $facebook, IntegrationPanelPresenter $integrations, IntegrationKeyResolver $keys)
    {
        $user = Auth::user();

        if ($user->hasRole('Super Admin')) {
            $companies = Organization::withCount('users')->orderBy('name')->get()->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->name,
                'logo_url' => $o->logo_path ? Storage::url($o->logo_path) : null,
                'primary_color' => $o->primary_color,
                'admin_invite_code' => $o->admin_invite_code,
                'invite_code' => $o->invite_code,
                'users_count' => $o->users_count,
                'created_at' => $o->created_at?->format('d/m/Y'),
            ]);

            return Inertia::render('Company/Index', [
                'companies' => $companies,
                'isSuperAdmin' => true,
                'organization' => null,
                'channels' => [],
                'work_groups' => [],
                'group_users' => [],
                'facebook' => null,
                'social_integrations' => [],
                'integration_organization_id' => null,
                'integrations_ready' => $this->integrationReadiness($keys, null),
            ]);
        }

        $org = Organization::find($user->organization_id);
        $channels = Channel::query()->orderBy('name')->get()->map(fn ($c) => $this->serializeChannel($c));

        return Inertia::render('Company/Index', [
            'companies' => null,
            'isSuperAdmin' => false,
            'organization' => $org ? [
                'id' => $org->id,
                'name' => $org->name,
                'logo_path' => $org->logo_path,
                'primary_color' => $org->primary_color,
                'logo_url' => $org->logo_path ? Storage::url($org->logo_path) : null,
                'invite_code' => $org->invite_code,
            ] : null,
            'channels' => $channels,
            'work_groups' => $this->groupsPayload($org?->id),
            'group_users' => $this->groupUsersPayload($org?->id),
            'facebook' => $org ? Inertia::defer(fn () => $facebook->pageInfo($org->id), 'company_facebook') : null,
            'social_integrations' => $org ? $integrations->forSection($user, $org->id, 'company') : [],
            'integration_organization_id' => null,
            'integrations_ready' => $this->integrationReadiness($keys, $org?->id),
        ]);
    }

    public function create()
    {
        $this->authorize('create', Organization::class);

        return Inertia::render('Company/Create');
    }

    public function store(StoreOrganizationRequest $request)
    {
        $this->authorize('create', Organization::class);

        $data = $request->validated();
        $code = Organization::generateInviteCode($data['name']);

        // El trial por defecto se configura en /admin/settings (0 = alta directa
        // como empresa activa, sin trial).
        $trialDays = PlatformSettings::defaultTrialDays();

        $org = Organization::create([
            'name' => $data['name'],
            'primary_color' => $data['primary_color'] ?? '#4f46e5',
            'admin_invite_code' => $code,
            'status' => $trialDays > 0 ? Organization::STATUS_TRIAL : Organization::STATUS_ACTIVE,
            'trial_ends_at' => $trialDays > 0 ? now()->addDays($trialDays)->endOfDay() : null,
        ]);

        app(RoleProvisioningService::class)->ensureDefaultsFor($org->id);
        app(SubscriptionService::class)->created($org, 'Alta de empresa');

        if ($request->hasFile('logo')) {
            $org->update(['logo_path' => $request->file('logo')->store('logos', 'public')]);
        }

        // El selector de empresas del Super Admin se cachea en HandleInertiaRequests.
        Cache::forget('inertia:companies');

        return redirect()->route('company.index')
            ->with('success', "Empresa \"{$org->name}\" creada. Código admin: $code");
    }

    public function show(Organization $company, AuthService $facebook, IntegrationPanelPresenter $integrations, IntegrationKeyResolver $keys)
    {
        $this->authorize('view', $company);

        $user = Auth::user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $activeOrganizationId = $user->activeOrganizationId();

        // Un Super Admin con otra empresa activa no administra estas
        // credenciales desde aquí: primero cambia de empresa.
        $canManageSocial = ! $isSuperAdmin
            || ! $activeOrganizationId
            || (int) $activeOrganizationId === (int) $company->id;

        // Sin el scope de la empresa activa: la ficha de una empresa del Super
        // Admin debe listar los canales de ESA empresa, no los de la activa.
        $channels = Channel::withoutGlobalScope('organization')
            ->where('organization_id', $company->id)
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => $this->serializeChannel($c));

        return Inertia::render('Company/Index', [
            'companies' => null,
            'isSuperAdmin' => $isSuperAdmin,
            'organization' => [
                'id' => $company->id,
                'name' => $company->name,
                'logo_path' => $company->logo_path,
                'primary_color' => $company->primary_color,
                'logo_url' => $company->logo_path ? Storage::url($company->logo_path) : null,
                'invite_code' => $company->invite_code,
            ],
            'channels' => $channels,
            'work_groups' => $this->groupsPayload($company->id),
            'group_users' => $this->groupUsersPayload($company->id),
            'facebook' => Inertia::defer(fn () => $facebook->pageInfo($company->id), 'company_facebook'),
            'social_integrations' => $canManageSocial ? $integrations->forSection($user, $company->id, 'company') : [],
            'integration_organization_id' => $isSuperAdmin && $canManageSocial ? $company->id : null,
            'integrations_ready' => $this->integrationReadiness($keys, $company->id),
        ]);
    }

    /**
     * Qué integraciones ya tienen todos sus campos obligatorios resueltos
     * (empresa o valor por defecto). Se usa para habilitar Canales sólo
     * con YouTube configurado y para exigir la app de Meta antes de conectar
     * la página de Facebook.
     *
     * @return array{youtube: bool, facebook: bool}
     */
    private function integrationReadiness(IntegrationKeyResolver $keys, ?int $organizationId): array
    {
        if (! $organizationId) {
            return ['youtube' => false, 'facebook' => false];
        }

        $has = fn (string $provider, string $field) => $keys->value($provider, $field, null, $organizationId) !== null;

        return [
            'youtube' => $has('youtube', 'api_key'),
            'facebook' => $has('facebook', 'app_id') && $has('facebook', 'app_secret'),
        ];
    }

    public function edit(Organization $company)
    {
        $this->authorize('update', $company);

        return Inertia::render('Company/Edit', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'logo_path' => $company->logo_path,
                'primary_color' => $company->primary_color,
                'logo_url' => $company->logo_path ? Storage::url($company->logo_path) : null,
            ],
        ]);
    }

    public function update(UpdateOrganizationRequest $request, Organization $company)
    {
        $this->authorize('update', $company);

        $data = $request->validated();
        $company->name = $data['name'];
        $company->primary_color = $data['primary_color'] ?? '#4f46e5';

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }
            $company->logo_path = $request->file('logo')->store('logos', 'public');
        }

        if ($request->boolean('remove_logo')) {
            if ($company->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }
            $company->logo_path = null;
        }

        $company->save();

        Cache::forget('inertia:companies');

        return redirect()->route('company.index')->with('success', 'Empresa actualizada');
    }

    public function destroy(Organization $company)
    {
        $this->authorize('delete', $company);

        $userCount = User::where('organization_id', $company->id)->count();
        if ($userCount > 0) {
            return redirect()->back()->with('error', 'No se puede eliminar una empresa con usuarios activos');
        }

        DB::transaction(function () use ($company) {
            // Tablas sin FK a organizations (o con nullOnDelete): se limpian
            // explícitamente para no dejar credenciales/shares/archivos huérfanos.
            ReportHistory::withoutGlobalScope('organization')
                ->where('organization_id', $company->id)
                ->get(['filename'])
                ->each(function (ReportHistory $report) {
                    if ($report->filename) {
                        Storage::disk('local')->delete('reports/'.$report->filename);
                    }
                });

            TaskShare::where('organization_id', $company->id)->delete();
            IntegrationCredential::withoutGlobalScope('organization')
                ->where('organization_id', $company->id)
                ->delete();
            Channel::withoutGlobalScope('organization')
                ->where('organization_id', $company->id)
                ->delete();

            $company->delete();
        });

        YoutubeController::bustCache();
        Cache::forget('inertia:companies');

        return redirect()->route('company.index')->with('success', 'Empresa eliminada');
    }

    public function storeChannel(StoreChannelRequest $request)
    {
        abort_if(! $request->user()->activeOrganizationId(), 403);

        $this->authorize('create', Channel::class);

        Channel::create($request->validated());
        YoutubeController::bustCache();

        return redirect()->back()->with('success', 'Canal creado');
    }

    public function updateChannel(StoreChannelRequest $request, Channel $channel)
    {
        $this->authorize('update', $channel);

        $channel->update($request->validated());
        YoutubeController::bustCache();

        return redirect()->back()->with('success', 'Canal actualizado');
    }

    public function destroyChannel(Channel $channel)
    {
        $this->authorize('delete', $channel);

        $channel->delete();
        YoutubeController::bustCache();

        return redirect()->back()->with('success', 'Canal eliminado');
    }

    public function switchCompany(Request $request)
    {
        $request->validate(['company_id' => 'required|exists:organizations,id']);

        if (! auth()->user()->hasRole('Super Admin')) {
            abort(403);
        }

        session(['active_company_id' => (int) $request->company_id]);

        // Desde la consola de plataforma se entra directo al panel de la empresa;
        // desde el selector del Topbar se conserva la página actual.
        if ($request->boolean('go_to_dashboard')) {
            return redirect()->route('dashboard')->with('success', 'Empresa cambiada');
        }

        return redirect()->back()->with('success', 'Empresa cambiada');
    }

    /**
     * Vuelve al modo plataforma (Super Admin sin empresa activa).
     */
    public function switchToPlatform()
    {
        if (! auth()->user()->hasRole('Super Admin')) {
            abort(403);
        }

        session()->forget('active_company_id');

        return redirect()->route('admin.dashboard')->with('success', 'Modo plataforma');
    }

    public function generateInviteCode(Request $request)
    {
        $orgId = $request->input('organization_id', Auth::user()->organization_id);
        $org = Organization::find($orgId);

        if (! $org) {
            throw ValidationException::withMessages(['invite_code' => 'No existe la empresa']);
        }

        $this->authorize('update', $org);

        $code = Organization::generateInviteCode($org->name);
        $org->update(['invite_code' => $code]);

        return redirect()->back()->with('success', "Código de invitación generado: $code");
    }

    private function serializeChannel(Channel $channel): array
    {
        return [
            'id' => $channel->id,
            'name' => $channel->name,
            'color' => $channel->color,
            'locales' => $channel->locales ?: ['es'],
            'youtube_channel_id' => $channel->youtube_channel_id,
            'channel_url' => $channel->channel_url,
        ];
    }

    /**
     * Grupos de trabajo (áreas) de la empresa junto a sus miembros.
     * Sin scoping por la empresa activa: la ficha de una empresa del Super
     * Admin debe listar los grupos de esa empresa, no los de la activa.
     */
    private function groupsPayload(?int $orgId): array
    {
        if (! $orgId) {
            return [];
        }

        return WorkGroup::withoutGlobalScope('organization')
            ->where('organization_id', $orgId)
            ->with(['users' => fn ($q) => $q->orderBy('name')])
            ->withCount([
                'videoTasks' => fn ($q) => $q->withoutGlobalScope('organization'),
                'extraTasks' => fn ($q) => $q->withoutGlobalScope('organization'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (WorkGroup $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'color' => $group->color,
                'description' => $group->description,
                'tasks_count' => $group->video_tasks_count + $group->extra_tasks_count,
                'members' => $group->users
                    ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    private function groupUsersPayload(?int $orgId): array
    {
        if (! $orgId) {
            return [];
        }

        return User::query()
            ->where('organization_id', $orgId)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'work_group_id'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'work_group_id' => $user->work_group_id,
            ])
            ->all();
    }
}
