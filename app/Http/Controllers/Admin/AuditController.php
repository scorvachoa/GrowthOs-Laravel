<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Auditoría global de la plataforma: lee `activity_log` sin scoping de empresa
 * (la consola es de Super Admin) y permite filtrar por empresa, tipo de evento,
 * canal de log, texto libre y rango de fechas.
 */
class AuditController extends Controller
{
    private const PER_PAGE = 30;

    private const EVENT_LABELS = [
        'created' => 'Creado',
        'updated' => 'Actualizado',
        'deleted' => 'Eliminado',
        'restored' => 'Restaurado',
    ];

    private const LOG_LABELS = [
        'default' => 'Sistema',
        'admin' => 'Administración',
    ];

    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search')),
            'organization_id' => (int) $request->query('organization_id') ?: null,
            'event' => (string) $request->query('event'),
            'log' => (string) $request->query('log'),
            'from' => $this->parseDate($request->query('from')),
            'to' => $this->parseDate($request->query('to')),
        ];

        $organizations = Organization::orderBy('name')->pluck('name', 'id');
        $logs = Activity::query()->select('log_name')->distinct()->orderBy('log_name')->pluck('log_name');
        $events = Activity::query()->whereNotNull('event')->select('event')->distinct()->orderBy('event')->pluck('event');

        $activities = $this->query($filters)
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Activity $activity) => $this->present($activity, $organizations));

        return Inertia::render('Admin/Audit', [
            'activities' => $activities,
            'filters' => [
                'search' => $filters['search'],
                'organization_id' => $filters['organization_id'],
                'event' => $filters['event'],
                'log' => $filters['log'],
                'from' => $filters['from'],
                'to' => $filters['to'],
            ],
            'organizationOptions' => $organizations
                ->map(fn ($name, $id) => ['value' => $id, 'label' => $name])
                ->values(),
            'eventOptions' => $events
                ->map(fn (string $event) => [
                    'value' => $event,
                    'label' => self::EVENT_LABELS[$event] ?? $event,
                ]),
            'logOptions' => $logs
                ->filter()
                ->map(fn (string $log) => [
                    'value' => $log,
                    'label' => self::LOG_LABELS[$log] ?? $log,
                ])
                ->values(),
            'summary' => [
                'total' => Activity::count(),
                'today' => Activity::where('created_at', '>=', Carbon::today())->count(),
                'last_week' => Activity::where('created_at', '>=', Carbon::now()->subDays(7))->count(),
            ],
        ]);
    }

    private function query(array $filters)
    {
        return Activity::query()
            ->with('causer')
            ->when($filters['search'] !== '', function ($query) use ($filters) {
                $like = '%'.addcslashes($filters['search'], '%_\\').'%';

                $query->where(function ($query) use ($like) {
                    $query->where('description', 'like', $like)
                        ->orWhereHas('causer', fn ($causer) => $causer
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like));
                });
            })
            ->when($filters['organization_id'], fn ($query, $id) => $query->where('organization_id', $id))
            ->when($filters['event'] !== '', fn ($query) => $query->where('event', $filters['event']))
            ->when($filters['log'] !== '', fn ($query) => $query->where('log_name', $filters['log']))
            ->when($filters['from'], fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'], fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->latest();
    }

    private function present(Activity $activity, Collection $organizations): array
    {
        return [
            'id' => $activity->id,
            'description' => $activity->description,
            'event' => $activity->event,
            'event_label' => $activity->event
                ? (self::EVENT_LABELS[$activity->event] ?? $activity->event)
                : null,
            'log' => $activity->log_name,
            'log_label' => self::LOG_LABELS[$activity->log_name] ?? $activity->log_name,
            'causer' => $activity->causer?->name,
            'subject' => $activity->subject_type
                ? class_basename($activity->subject_type)
                : null,
            'organization' => $activity->organization_id
                ? ($organizations[$activity->organization_id] ?? null)
                : null,
            'changes' => $this->changes($activity),
            'created_at' => $activity->created_at?->format('d/m/Y H:i'),
            'created_at_human' => $activity->created_at?->diffForHumans(),
            'created_at_iso' => $activity->created_at?->toIso8601String(),
        ];
    }

    /**
     * Normaliza las propiedades a una lista legible de cambios. Los logs
     * automáticos de Spatie usan `attributes`/`old`; las acciones de la consola
     * guardan las claves directamente, así que ambos formatos se soportan.
     *
     * @return array<int, array{key: string, value: string}>
     */
    private function changes(Activity $activity): array
    {
        $properties = $activity->properties ?? collect();

        $attributes = $properties->get('attributes');
        $values = is_array($attributes) && $attributes !== []
            ? $attributes
            : $properties->except(['old'])->all();

        return collect($values)
            ->take(20)
            ->map(fn ($value, $key) => [
                'key' => (string) $key,
                'value' => $this->stringify($value),
            ])
            ->values()
            ->all();
    }

    private function stringify(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }

        if ($value === null) {
            return '—';
        }

        if (is_scalar($value)) {
            return Str::limit((string) $value, 300);
        }

        return Str::limit((string) json_encode($value, JSON_UNESCAPED_UNICODE), 300);
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
