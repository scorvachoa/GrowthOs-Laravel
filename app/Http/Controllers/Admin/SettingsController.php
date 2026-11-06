<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSettings;
use App\Services\QuotaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración global del SaaS. Cada ajuste está cableado a un punto real del
 * sistema; no hay toggles decorativos.
 */
class SettingsController extends Controller
{
    public function index(QuotaService $quota): Response
    {
        $settings = PlatformSettings::current();

        return Inertia::render('Admin/Settings', [
            'settings' => [
                'platform_name' => $settings->platform_name,
                'support_email' => $settings->support_email,
                'default_trial_days' => (int) $settings->default_trial_days,
                'quota_mode' => $settings->quota_mode,
                'safety_ceiling' => $settings->safety_ceiling,
            ],
            'effective' => [
                'quota_mode' => $quota->mode(),
                'quota_mode_inherited' => $settings->quota_mode === null,
                'safety_ceiling' => $quota->safetyCeiling(),
                'safety_ceiling_inherited' => $settings->safety_ceiling === null,
            ],
            'quotaModes' => collect(PlatformSettings::quotaModes())
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'eventLimits' => collect(config('quotas.limits', []))
                ->map(fn ($limit, $event) => [
                    'event' => $event,
                    'limit' => $limit === null ? null : (int) $limit,
                ])
                ->values(),
            'trialLimit' => PlatformSettings::MAX_TRIAL_DAYS,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'platform_name' => ['required', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:120'],
            'default_trial_days' => ['required', 'integer', 'min:0', 'max:'.PlatformSettings::MAX_TRIAL_DAYS],
            'quota_mode' => ['nullable', Rule::in(array_keys(PlatformSettings::quotaModes()))],
            'safety_ceiling' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        $settings = PlatformSettings::query()->find(1) ?? new PlatformSettings;
        $settings->id = 1;
        $settings->fill([
            'platform_name' => $data['platform_name'],
            'support_email' => $data['support_email'] ?? null,
            'default_trial_days' => $data['default_trial_days'],
            'quota_mode' => $data['quota_mode'] ?? null,
            'safety_ceiling' => $data['safety_ceiling'] ?? null,
        ]);

        if (! $settings->isDirty()) {
            return back()->with('info', 'No había cambios que guardar.');
        }

        $changed = array_keys($settings->getDirty());
        $settings->save();

        activity('admin')
            ->causedBy($request->user())
            ->withProperties(['changed' => $changed])
            ->log('admin.platform.settings_updated');

        return back()->with('success', 'Configuración de plataforma actualizada.');
    }
}
