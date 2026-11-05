<?php

namespace App\Policies;

use App\Models\ReportHistory;
use App\Models\User;

class ReportHistoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view reports');
    }

    /**
     * Alcance de visibilidad del listado: los managers ven los reportes de toda
     * la empresa y el resto sólo los suyos. Es una regla de producto (no un
     * permiso suelto), por eso se expresa por rol y vive en la policy.
     */
    public function viewAll(User $user): bool
    {
        return $user->hasRole(['Super Admin', 'Admin']);
    }

    public function view(User $user, ReportHistory $reportHistory): bool
    {
        return $user->can('view reports')
            && $this->inOrg($user, $reportHistory)
            && $this->isOwnerOrAdmin($user, $reportHistory);
    }

    public function create(User $user): bool
    {
        return $user->can('view reports');
    }

    public function download(User $user, ReportHistory $reportHistory): bool
    {
        return $user->can('download reports')
            && $this->inOrg($user, $reportHistory)
            && $this->isOwnerOrAdmin($user, $reportHistory);
    }

    public function delete(User $user, ReportHistory $reportHistory): bool
    {
        return $user->can('delete reports')
            && $this->inOrg($user, $reportHistory)
            && $this->isOwnerOrAdmin($user, $reportHistory);
    }

    private function inOrg(User $user, ReportHistory $reportHistory): bool
    {
        // Super Admin sin empresa activa ve todas las orgs (igual que el
        // global scope de BelongsToOrganization); con empresa activa, se ciñe a ella.
        if ($user->hasRole('Super Admin') && ! $user->activeOrganizationId()) {
            return true;
        }

        return $reportHistory->organization_id === $user->activeOrganizationId();
    }

    private function isOwnerOrAdmin(User $user, ReportHistory $reportHistory): bool
    {
        return $user->hasRole(['Super Admin', 'Admin'])
            || $reportHistory->user_id === $user->id;
    }
}
