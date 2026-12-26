<?php

namespace App\Http\Controllers;

use App\Filament\App\Support\ProjectNavigation;
use App\Models\CdeProject;
use App\Models\Ncr;
use App\Models\SafetyIncident;
use App\Models\SafetyInspection;
use App\Models\SheqRiskAssessment;
use App\Models\SnagItem;
use App\Models\ToolboxTalk;
use App\Services\Sheq\SheqMetrics;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/** Printable A4 SHEQ Safety & Quality Pack (use browser Print → Save as PDF). */
class SheqReportController extends Controller
{
    public function __invoke(CdeProject $project, SheqMetrics $metrics): View
    {
        $user = auth()->user();
        abort_unless($user && $project->hasModule('sheq') && ProjectNavigation::canOpen($project, $user, 'sheq'), 403);

        return view('reports.sheq-safety-pack', [
            'project' => $project,
            'generatedBy' => $user->name,
            'metrics' => $metrics->forProject($project),
            'incidents' => SafetyIncident::where('cde_project_id', $project->id)->where('is_ptw', false)
                ->with(['reporter:id,name'])->orderByDesc('incident_date')->limit(25)->get(),
            'permits' => SafetyIncident::where('cde_project_id', $project->id)->where('is_ptw', true)
                ->with(['ptwIssuer:id,name', 'ptwReceiver:id,name'])->orderByDesc('ptw_valid_from')->limit(25)->get(),
            'inspections' => SafetyInspection::where('cde_project_id', $project->id)
                ->with(['inspector:id,name'])->orderByDesc('scheduled_date')->limit(20)->get(),
            'ncrs' => Ncr::where('cde_project_id', $project->id)
                ->with(['assignee:id,name'])->orderByDesc('created_at')->limit(20)->get(),
            'snags' => SnagItem::where('cde_project_id', $project->id)->whereIn('status', ['open', 'in_progress'])
                ->with(['assignee:id,name'])->orderBy('due_date')->limit(20)->get(),
            'risks' => Schema::hasTable('sheq_risk_assessments')
                ? SheqRiskAssessment::where('cde_project_id', $project->id)->where('status', '!=', 'closed')
                    ->with(['owner:id,name'])->orderByDesc('residual_score')->limit(20)->get()
                : collect(),
            'talks' => Schema::hasTable('toolbox_talks')
                ? ToolboxTalk::where('cde_project_id', $project->id)
                    ->with(['presenter:id,name'])->orderByDesc('conducted_date')->limit(15)->get()
                : collect(),
        ]);
    }
}
