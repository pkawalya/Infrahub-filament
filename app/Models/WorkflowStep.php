<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowStep extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['template'];

    protected $table = 'workflow_steps';

    protected $fillable = [
        'workflow_template_id',
        'step_sequence',
        'name',
        'approver_type',
        'approver_id',
        'approver_role',
        'approver_group',
        'assigned_user_id',
        'approval_status',
        'rejection_status',
    ];

    protected static function booted(): void
    {
        // approver_type / approver_id are required by the table but the form only sets the
        // specific fields; derive it so steps always save.
        static::saving(function (self $step) {
            [$type, $id] = match (true) {
                (bool) $step->assigned_user_id => ['user', $step->assigned_user_id],
                filled($step->approver_group) => ['group', $step->approver_group],
                filled($step->approver_role) => ['role', $step->approver_role],
                default => [$step->approver_type ?: 'manager', $step->approver_id ?? ''], // older type/id style: keep
            };
            $step->approver_type = $type;
            $step->approver_id = (string) $id;
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkflowTemplate::class, 'workflow_template_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function canApprove(User $user): bool
    {
        if ($this->assigned_user_id) {
            return $user->id === $this->assigned_user_id;
        }

        if ($this->approver_role) {
            return $user->hasRole($this->approver_role) || $user->user_type === $this->approver_role;
        }

        return $user->isSuperAdmin() || $user->canManageCompany();
    }
}
