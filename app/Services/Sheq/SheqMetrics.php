<?php

namespace App\Services\Sheq;

use App\Models\CdeProject;
use App\Models\CrewAttendance;
use App\Models\Ncr;
use App\Models\SafetyIncident;
use App\Models\SafetyInspection;
use App\Models\SheqRiskAssessment;
use App\Models\SnagItem;
use App\Models\ToolboxTalk;
use Illuminate\Support\Facades\Schema;

/** ISO 45001 / 14001 / 9001 safety & quality metrics for a project. */
class SheqMetrics
{
    /** @return array<string, mixed> */
    public function forProject(CdeProject $project): array
    {
        $pid = $project->id;

        $manHours = (float) CrewAttendance::where('cde_project_id', $pid)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'absent'))
            ->selectRaw('COALESCE(SUM(COALESCE(hours_worked, 0) + COALESCE(overtime_hours, 0)), 0) as total')
            ->value('total');

        $incidents = SafetyIncident::where('cde_project_id', $pid)->get(['type', 'severity', 'status', 'is_ptw', 'ptw_status', 'ptw_valid_until']);
        $nonPtw = $incidents->where('is_ptw', false);

        $recordable = $nonPtw->filter(fn ($i) => in_array($i->type, ['medical', 'lost_time', 'fatality', 'injury'], true)
            || in_array($i->severity, ['major', 'critical', 'fatal', 'high'], true))->count();
        $lti = $nonPtw->filter(fn ($i) => in_array($i->type, ['lost_time', 'fatality'], true)
            || in_array($i->severity, ['fatal'], true))->count();
        $nearMiss = $nonPtw->where('type', 'near_miss')->count();

        $trir = $manHours > 0 ? round(($recordable * 200000) / $manHours, 2) : null;
        $ltifr = $manHours > 0 ? round(($lti * 1000000) / $manHours, 2) : null;
        $nearMissRatio = $recordable > 0 ? round($nearMiss / $recordable, 1) : ($nearMiss > 0 ? (float) $nearMiss : null);

        // Permits to Work
        $ptws = $incidents->where('is_ptw', true);
        $now = now();
        $activePtws = $ptws->whereIn('ptw_status', ['active', 'extended'])->count();
        $expiredPtws = $ptws->filter(fn ($p) => in_array($p->ptw_status, ['active', 'extended'], true)
            && $p->ptw_valid_until && $p->ptw_valid_until->isPast())->count();
        $expiringPtws = $ptws->filter(fn ($p) => in_array($p->ptw_status, ['active', 'extended'], true)
            && $p->ptw_valid_until && $p->ptw_valid_until->isFuture() && $p->ptw_valid_until->lte($now->copy()->addHours(24)))->count();

        // Overdue CAPAs
        $overdueNcrs = Ncr::where('cde_project_id', $pid)
            ->whereIn('status', ['open', 'investigating', 'corrective_action'])
            ->whereNotNull('due_date')->whereDate('due_date', '<', today())->count();
        $overdueSnags = SnagItem::where('cde_project_id', $pid)
            ->whereIn('status', ['open', 'in_progress'])
            ->whereNotNull('due_date')->whereDate('due_date', '<', today())->count();

        // Risk Register
        $riskCounts = ['total' => 0, 'critical' => 0, 'high' => 0, 'overdue' => 0];
        if (Schema::hasTable('sheq_risk_assessments')) {
            $risks = SheqRiskAssessment::where('cde_project_id', $pid)->where('status', '!=', 'closed')->get(['residual_level', 'review_date']);
            $riskCounts = [
                'total' => $risks->count(),
                'critical' => $risks->where('residual_level', 'critical')->count(),
                'high' => $risks->where('residual_level', 'high')->count(),
                'overdue' => $risks->filter(fn ($r) => $r->review_date && $r->review_date->isPast())->count(),
            ];
        }

        // Toolbox Talks
        $talkCounts = ['total' => 0, 'this_month' => 0, 'attendees' => 0];
        if (Schema::hasTable('toolbox_talks')) {
            $talkQuery = ToolboxTalk::where('cde_project_id', $pid);
            $talkCounts = [
                'total' => (clone $talkQuery)->count(),
                'this_month' => (clone $talkQuery)->whereMonth('conducted_date', $now->month)->whereYear('conducted_date', $now->year)->count(),
                'attendees' => (int) (clone $talkQuery)->sum('attendee_count'),
            ];
        }

        // Inspections
        $inspBase = SafetyInspection::where('cde_project_id', $pid);
        $avgScore = (clone $inspBase)->where('status', 'completed')->whereNotNull('score')->avg('score');

        return [
            'man_hours' => round($manHours, 1),
            'recordable' => $recordable,
            'lti' => $lti,
            'near_miss' => $nearMiss,
            'trir' => $trir,
            'ltifr' => $ltifr,
            'near_miss_ratio' => $nearMissRatio,
            'ptw_active' => $activePtws,
            'ptw_expiring' => $expiringPtws,
            'ptw_expired' => $expiredPtws,
            'overdue_ncrs' => $overdueNcrs,
            'overdue_snags' => $overdueSnags,
            'overdue_capas' => $overdueNcrs + $overdueSnags,
            'risks' => $riskCounts,
            'toolbox' => $talkCounts,
            'avg_inspection_score' => $avgScore !== null ? round($avgScore) : null,
        ];
    }
}
