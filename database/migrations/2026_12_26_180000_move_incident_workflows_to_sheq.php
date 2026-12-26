<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Safety incidents had a workflow of their own that started when the incident was reported. They now follow
 * the SHEQ workflows, which start when the work is done; the existing workflow goes on for incidents.
 */
return new class extends Migration
{
    public function up(): void
    {
        $templates = DB::table('workflow_templates')->where('module_type', 'SafetyIncident')->pluck('id');
        DB::table('workflow_templates')->whereIn('id', $templates)
            ->update(['module_type' => 'Sheq', 'settings' => json_encode(['registers' => ['incidents']])]);
        // A step that named nobody was open to managers.
        DB::table('workflow_steps')->whereIn('workflow_template_id', $templates)->where('approver_type', 'role')
            ->where(fn ($q) => $q->whereNull('approver_role')->orWhere('approver_role', ''))
            ->update(['approver_role' => 'manager', 'approver_id' => 'manager']);
        // Not resolved yet, or already closed: nothing to sign off at present.
        DB::table('workflow_instances')->where('approvable_type', \App\Models\SafetyIncident::class)->where('status', 'pending')
            ->whereNotIn('approvable_id', DB::table('safety_incidents')->where('status', 'resolved')->whereNull('deleted_at')->select('id'))
            ->update(['status' => 'cancelled']);
        // Steps are kept with a sign-off, so changing the workflow later does not touch it.
        foreach (DB::table('workflow_instances')->where('approvable_type', \App\Models\SafetyIncident::class)->where('status', 'pending')->whereNull('steps')->get() as $instance) {
            $steps = DB::table('workflow_steps')->where('workflow_template_id', $instance->workflow_template_id)->orderBy('step_sequence')->get()->values()
                ->map(fn ($step, $i) => ['step_sequence' => $i + 1] + (array) $step);
            DB::table('workflow_instances')->where('id', $instance->id)->update($steps->isEmpty() ? ['status' => 'cancelled'] : ['steps' => $steps->map(fn ($step) => array_intersect_key($step, array_flip([
                'step_sequence', 'name', 'approver_type', 'approver_id', 'approver_role', 'approver_group', 'approver_party', 'assigned_user_id', 'days', 'approval_status', 'rejection_status',
            ])))->toJson()]);
        }
    }

    public function down(): void
    {
        DB::table('workflow_templates')->where('module_type', 'Sheq')->update(['module_type' => 'SafetyIncident']);
    }
};
