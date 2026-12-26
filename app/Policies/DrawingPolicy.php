<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Drawing;
use App\Policies\Concerns\EnforcesCompanyOwnership;
use App\Policies\Concerns\FollowsProject;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class DrawingPolicy
{
    use EnforcesCompanyOwnership, FollowsProject, HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('view_any_drawing');
    }

    public function view(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->ownedByCompany($authUser, $drawing) && $authUser->can('view_drawing')
            && $this->projectIsOpen($authUser, $drawing);
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('create_drawing');
    }

    // Once approved, a drawing's details are the reviewers' to change; others add a new revision.
    public function update(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->ownedByCompany($authUser, $drawing) && $authUser->can('update_drawing')
            && $this->projectAllowsChanges($authUser, $drawing, $drawing->isReleased() ? 'approve_document' : 'upload_document');
    }

    /** A new revision goes back to review, so those who upload may start one, except on a superseded drawing. */
    public function revise(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->ownedByCompany($authUser, $drawing) && $authUser->can('update_drawing')
            && $this->projectAllowsChanges($authUser, $drawing, $drawing->status === 'superseded' ? 'approve_document' : 'upload_document');
    }

    /** Approving, issuing, returning and superseding are for the project's document reviewers. */
    public function review(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->view($authUser, $drawing)
            && ($drawing->cde_project_id
                ? $this->projectAllowsChanges($authUser, $drawing, 'approve_document')
                : $authUser->can('update_drawing'));
    }

    public function delete(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->ownedByCompany($authUser, $drawing) && $authUser->can('delete_drawing')
            && $this->projectAllowsChanges($authUser, $drawing, $drawing->isReleased() ? 'approve_document' : 'upload_document');
    }

    public function restore(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->ownedByCompany($authUser, $drawing) && $authUser->can('restore_drawing')
            && $this->projectAllowsChanges($authUser, $drawing, $drawing->isReleased() ? 'approve_document' : 'upload_document');
    }

    public function forceDelete(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->ownedByCompany($authUser, $drawing) && $authUser->can('force_delete_drawing')
            && $this->projectAllowsChanges($authUser, $drawing, $drawing->isReleased() ? 'approve_document' : 'upload_document');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('force_delete_any_drawing');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('restore_any_drawing');
    }

    public function replicate(AuthUser $authUser, Drawing $drawing): bool
    {
        return $this->ownedByCompany($authUser, $drawing) && $authUser->can('replicate_drawing')
            && $this->projectAllowsChanges($authUser, $drawing, 'upload_document');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('reorder_drawing');
    }
}
