<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class WorkflowInstance extends Model
{
    use BelongsToCompany;

    protected $table = 'workflow_instances';

    protected $fillable = [
        'company_id',
        'workflow_template_id',
        'approvable_type',
        'approvable_id',
        'current_step_sequence',
        'steps',
        'submitted_by',
        'due_date',
        'reminded_at',
        'status',
        'audit_log',
    ];

    protected $casts = [
        'audit_log' => 'array',
        'steps' => 'array',
        'due_date' => 'date',
        'reminded_at' => 'datetime',
        'current_step_sequence' => 'integer',
    ];

    public function template()
    {
        return $this->belongsTo(WorkflowTemplate::class, 'workflow_template_id');
    }

    public function approvable()
    {
        return $this->morphTo();
    }

    public function logs()
    {
        return $this->hasMany(WorkflowLog::class, 'workflow_instance_id');
    }

    /** The steps of a template as kept with a review, numbered 1, 2, 3. */
    public static function snapshot(WorkflowTemplate $template): array
    {
        return $template->steps->values()->map(fn (WorkflowStep $step, $i) => ['step_sequence' => $i + 1] + $step->only([
            'name', 'approver_type', 'approver_id', 'approver_role', 'approver_group', 'approver_party', 'assigned_user_id', 'days', 'approval_status', 'rejection_status',
        ]))->all();
    }

    /** @return \Illuminate\Support\Collection<int, WorkflowStep> as they were when it started; older reviews follow the template */
    public function allSteps(): \Illuminate\Support\Collection
    {
        return $this->steps
            ? collect($this->steps)->map(fn ($step) => (new WorkflowStep)->forceFill($step))
            : ($this->template?->steps()->get() ?? collect());
    }

    /** Adds a line to the record of who did what (saved with the next update). */
    public function note(string $action, ?User $user, ?string $comment): void
    {
        $this->audit_log = [...($this->audit_log ?? []), [
            'action' => $action, 'step_sequence' => $this->current_step_sequence, 'step_name' => $this->currentStep()?->name,
            'actor_id' => $user?->id, 'actor_name' => $user?->name ?? 'System', 'comment' => $comment, 'timestamp' => now()->toDateTimeString(),
        ]];
    }

    public function currentStep()
    {
        if ($this->steps) {
            return $this->allSteps()->firstWhere('step_sequence', $this->current_step_sequence);
        }

        // Lists eager-load template.steps: pick from memory instead of a query per row.
        if ($this->relationLoaded('template') && $this->template?->relationLoaded('steps')) {
            return $this->template->steps->firstWhere('step_sequence', $this->current_step_sequence);
        }

        return $this->template?->steps()
            ->where('step_sequence', $this->current_step_sequence)
            ->first();
    }

    public function canUserApprove(?User $user = null): bool
    {
        return app(\App\Services\WorkflowExecutionService::class)->canUserApprove($this, $user);
    }
}
