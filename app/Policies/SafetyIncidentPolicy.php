<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SafetyIncident;
use App\Policies\Concerns\EnforcesCompanyOwnership;
use App\Policies\Concerns\FollowsProject;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class SafetyIncidentPolicy
{
    use EnforcesCompanyOwnership, FollowsProject, HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('view_any_safety::incident');
    }

    public function view(AuthUser $authUser, SafetyIncident $safetyIncident): bool
    {
        return $this->ownedByCompany($authUser, $safetyIncident) && $authUser->can('view_safety::incident')
            && $this->projectIsOpen($authUser, $safetyIncident);
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('create_safety::incident');
    }

    public function update(AuthUser $authUser, SafetyIncident $safetyIncident): bool
    {
        return $this->ownedByCompany($authUser, $safetyIncident) && $authUser->can('update_safety::incident')
            && $this->projectAllowsChanges($authUser, $safetyIncident);
    }

    public function delete(AuthUser $authUser, SafetyIncident $safetyIncident): bool
    {
        return $this->ownedByCompany($authUser, $safetyIncident) && $authUser->can('delete_safety::incident')
            && $this->projectAllowsChanges($authUser, $safetyIncident);
    }

    public function restore(AuthUser $authUser, SafetyIncident $safetyIncident): bool
    {
        return $this->ownedByCompany($authUser, $safetyIncident) && $authUser->can('restore_safety::incident')
            && $this->projectAllowsChanges($authUser, $safetyIncident);
    }

    public function forceDelete(AuthUser $authUser, SafetyIncident $safetyIncident): bool
    {
        return $this->ownedByCompany($authUser, $safetyIncident) && $authUser->can('force_delete_safety::incident')
            && $this->projectAllowsChanges($authUser, $safetyIncident);
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('force_delete_any_safety::incident');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('restore_any_safety::incident');
    }

    public function replicate(AuthUser $authUser, SafetyIncident $safetyIncident): bool
    {
        return $this->ownedByCompany($authUser, $safetyIncident) && $authUser->can('replicate_safety::incident')
            && $this->projectAllowsChanges($authUser, $safetyIncident);
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('reorder_safety::incident');
    }
}
