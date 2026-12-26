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
        'approver_party',
        'days',
        'assigned_user_id',
        'approval_status',
        'rejection_status',
    ];

    protected static function booted(): void
    {
        // approver_type / approver_id are required by the table but the form only sets the
        // specific fields; derive it so steps always save.
        static::saving(function (self $step) {
            // The form says which kind of approver is meant; what an earlier choice left behind goes.
            $fields = ['user' => 'assigned_user_id', 'group' => 'approver_group', 'party' => 'approver_party', 'role' => 'approver_role'];
            if (($field = $fields[$step->approver_type] ?? null) && filled($step->{$field})) {
                foreach (array_diff($fields, [$field]) as $other) {
                    $step->{$other} = null;
                }
            }

            [$type, $id] = match (true) {
                (bool) $step->assigned_user_id => ['user', $step->assigned_user_id],
                filled($step->approver_group) => ['group', $step->approver_group],
                filled($step->approver_party) => ['party', $step->approver_party],
                filled($step->approver_role) => ['role', $step->approver_role],
                default => [$step->approver_type ?: 'manager', $step->approver_id ?? ''], // older type/id style: keep
            };
            $step->approver_type = $type;
            $step->approver_id = (string) $id;
        });
    }

    /** Who approves, in words. */
    public function approverLabel(): string
    {
        return match (true) {
            (bool) $this->assigned_user_id => $this->assignedUser?->name ?? 'A person who has left',
            filled($this->approver_party) => ProjectParty::ROLES[$this->approver_party] ?? ucfirst($this->approver_party),
            filled($this->approver_group) => 'Group: '.$this->approver_group,
            filled($this->approver_role) => ucfirst($this->approver_role),
            default => 'Manager',
        };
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
