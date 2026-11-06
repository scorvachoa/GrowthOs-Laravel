<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreChannelRequest;
use App\Http\Requests\StoreOrganizationRequest;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Models\Channel;
use App\Models\Organization;
use App\Models\PlatformSettings;
use App\Models\User;
use App\Services\Facebook\AuthService;
use App\Services\RoleProvisioningService;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function index(AuthService $facebook)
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
                'facebook' => null,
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
            'facebook' => $org ? $facebook->pageInfo($org->id) : null,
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

    public function show(Organization $company, AuthService $facebook)
    {
        $this->authorize('view', $company);

        $channels = Channel::where('organization_id', $company->id)->orderBy('name')->get()->map(fn ($c) => $this->serializeChannel($c));

        return Inertia::render('Company/Index', [
            'companies' => null,
            'isSuperAdmin' => Auth::user()->hasRole('Super Admin'),
            'organization' => [
                'id' => $company->id,
                'name' => $company->name,
                'logo_path' => $company->logo_path,
                'primary_color' => $company->primary_color,
                'logo_url' => $company->logo_path ? Storage::url($company->logo_path) : null,
                'invite_code' => $company->invite_code,
            ],
            'channels' => $channels,
            'facebook' => $facebook->pageInfo($company->id),
        ]);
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

        $company->channels()->delete();
        $company->delete();
        YoutubeController::bustCache();
        Cache::forget('inertia:companies');

        return redirect()->route('company.index')->with('success', 'Empresa eliminada');
    }

    public function storeChannel(StoreChannelRequest $request)
    {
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
}
