<?php

namespace App\Policies\Concerns;

use App\Models\CdeProject;
use App\Models\User;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use Illuminate\Database\Eloquent\Model;

/** Company pages of records that belong to a project follow that project's rules. Without a project, only the company permission counts. */
trait FollowsProject
{
    /** Company admins, and people on the project. */
    protected function projectIsOpen(User $user, Model $record): bool
    {
        return ! $record->cde_project_id || $user->canManageCompany()
            || in_array((int) $record->cde_project_id, app(ProjectVisibility::class)->openProjectIds($user), true);
    }

    /** People whose role on the project lets them do this. */
    protected function projectAllowsChanges(User $user, Model $record, string $capability = 'create_record'): bool
    {
        if (! $record->cde_project_id) {
            return true;
        }
        $project = $this->projectOf($record);

        return $project !== null && $this->projectIsOpen($user, $record)
            && app(ProjectResponsibilityMatrix::class)->allows($user, $project, $capability);
    }

    private function projectOf(Model $record): ?CdeProject
    {
        return method_exists($record, 'cdeProject') ? $record->cdeProject : $record->project;
    }
}
