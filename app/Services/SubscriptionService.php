<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationSubscriptionEvent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Registro y mantenimiento del historial de suscripciones de las empresas.
 *
 * Es la única puerta de escritura de `organization_subscription_events`: los
 * controladores de la consola (y el alta de empresas) llaman a estos métodos en
 * lugar de crear el evento a mano, para que el historial sea siempre coherente
 * con el estado real de la organización.
 */
class SubscriptionService
{
    /**
     * Crea un evento de suscripción. `from_*` se toma del estado previo y
     * `to_*` del estado actual de la organización, de modo que cada fila cuenta
     * por sí sola qué cambió.
     */
    public function record(
        Organization $organization,
        string $type,
        array $previous = [],
        ?string $note = null,
    ): OrganizationSubscriptionEvent {
        return OrganizationSubscriptionEvent::create([
            'organization_id' => $organization->id,
            'caused_by' => Auth::id(),
            'type' => $type,
            'from_plan' => $previous['plan'] ?? null,
            'to_plan' => $organization->plan,
            'from_status' => $previous['status'] ?? null,
            'to_status' => $organization->status,
            'trial_ends_at' => $organization->trial_ends_at,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
        ]);
    }

    public function created(Organization $organization, ?string $note = null): OrganizationSubscriptionEvent
    {
        return $this->record($organization, OrganizationSubscriptionEvent::TYPE_CREATED, [], $note);
    }

    public function suspended(
        Organization $organization,
        string $fromStatus,
        ?string $note = null,
    ): OrganizationSubscriptionEvent {
        return $this->record(
            $organization,
            OrganizationSubscriptionEvent::TYPE_SUSPENDED,
            ['status' => $fromStatus],
            $note,
        );
    }

    public function reactivated(
        Organization $organization,
        string $fromStatus,
        ?string $note = null,
    ): OrganizationSubscriptionEvent {
        return $this->record(
            $organization,
            OrganizationSubscriptionEvent::TYPE_REACTIVATED,
            ['status' => $fromStatus],
            $note,
        );
    }

    /**
     * Cambio de plan (o de fecha de trial). Si la empresa queda sin plan y con
     * un trial vigente, el evento se registra como inicio de trial.
     */
    public function planUpdated(
        Organization $organization,
        array $previous,
        ?string $note = null,
    ): OrganizationSubscriptionEvent {
        $isTrial = $organization->plan === null && $organization->trial_ends_at?->isFuture();

        return $this->record(
            $organization,
            $isTrial
                ? OrganizationSubscriptionEvent::TYPE_TRIAL_STARTED
                : OrganizationSubscriptionEvent::TYPE_PLAN_CHANGED,
            $previous,
            $note,
        );
    }

    public function trialExpired(Organization $organization, ?string $note = null): OrganizationSubscriptionEvent
    {
        return $this->record(
            $organization,
            OrganizationSubscriptionEvent::TYPE_TRIAL_EXPIRED,
            ['status' => Organization::STATUS_TRIAL],
            $note,
        );
    }

    /**
     * Persiste como `expired` los trials ya vencidos y deja su evento en el
     * historial. Es idempotente: sólo toca empresas todavía en `trial`, así que
     * puede correr a diario y también al abrir el panel de suscripciones.
     *
     * El acceso ya está bloqueado en-request por `effectiveStatus()`; esto sólo
     * hace explícito el estado para el historial y las métricas.
     */
    public function syncExpiredTrials(): int
    {
        $organizations = Organization::query()
            ->where('status', Organization::STATUS_TRIAL)
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<', now())
            ->get();

        foreach ($organizations as $organization) {
            DB::transaction(function () use ($organization) {
                $organization->update(['status' => Organization::STATUS_EXPIRED]);
                $this->trialExpired($organization, 'Vencimiento automático del trial');
            });
        }

        return $organizations->count();
    }
}
