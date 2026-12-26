<?php

namespace App\Http\Controllers;

use App\Filament\App\Support\ProjectNavigation;
use App\Models\CdeProject;
use App\Models\ChangeOrder;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\Scheduling\EvmService;
use App\Services\Sheq\SheqMetrics;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Printable A4 Executive & Commercial Project Report Packs
 * (use browser Print -> Save as PDF).
 */
class ProjectReportPackController extends Controller
{
    public function executive(Request $request, CdeProject $project, EvmService $evmService, SheqMetrics $sheqMetrics): View
    {
        $user = $this->authorizeReporting($project);
        [$from, $to] = $this->parseDateRange($request);

        $matrix = app(ProjectResponsibilityMatrix::class);
        $canSeeCosts = $matrix->allows($user, $project, 'see_costs');
        $canSeeContracts = $matrix->allows($user, $project, 'see_contracts');

        $evm = $evmService->calculate($project);
        $sheq = $project->hasModule('sheq') ? $sheqMetrics->forProject($project) : null;

        $totalTasks = $project->tasks()->count();
        $doneTasks = $project->tasks()->where('status', 'done')->count();
        $inProgressTasks = $project->tasks()->where('status', 'in_progress')->count();
        $blockedTasks = $project->tasks()->where('status', 'blocked')->count();
        $overdueTaskCount = $project->tasks()
            ->where('status', '!=', 'done')
            ->whereNotNull('due_date')
            ->where('due_date', '<', now())
            ->count();

        $overdueTasks = $project->tasks()
            ->where('status', '!=', 'done')
            ->whereNotNull('due_date')
            ->where('due_date', '<', now())
            ->with(['assignee:id,name'])
            ->orderBy('due_date')
            ->limit(15)
            ->get();

        $milestones = $project->milestones()
            ->orderBy('target_date')
            ->limit(20)
            ->get();

        $openRfis = $project->rfis()
            ->whereIn('status', ['open', 'under_review', 'submitted'])
            ->with(['assignee:id,name'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $docStats = [
            'total' => $project->documents()->count(),
            'wip' => $project->documents()->where('status', 'S0')->count(),
            'approved' => $project->documents()->whereIn('status', ['S4', 'S6', 'S7'])->count(),
        ];

        $openSnags = $project->snagItems()->whereIn('status', ['open', 'in_progress'])->count();
        $openIncidents = $project->safetyIncidents()->whereNotIn('status', ['closed', 'resolved'])->count();
        $criticalIncidents = $project->safetyIncidents()
            ->whereIn('severity', ['critical', 'fatal'])
            ->whereNotIn('status', ['closed', 'resolved'])
            ->count();

        $taskPct = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100) : 0;
        $overdueRatio = $totalTasks > 0 ? $overdueTaskCount / $totalTasks : 0;
        $scheduleStatus = $overdueRatio > 0.2 ? 'red' : ($overdueRatio > 0.05 ? 'amber' : 'green');

        $contractOriginal = $canSeeContracts ? (float) $project->contracts()->sum('original_value') : 0.0;
        $contractRevised = $canSeeContracts ? (float) $project->contracts()->sum('revised_value') : 0.0;
        $costVariancePct = $contractOriginal > 0 ? (($contractRevised - $contractOriginal) / $contractOriginal) * 100 : 0.0;
        $costStatus = $costVariancePct > 10 ? 'red' : ($costVariancePct > 3 ? 'amber' : 'green');

        $qualityStatus = $openSnags > 20 ? 'red' : ($openSnags > 5 ? 'amber' : 'green');
        $safetyStatus = $criticalIncidents > 0 ? 'red' : ($openIncidents > 3 ? 'amber' : 'green');

        $health = array_values(array_filter([
            ['dimension' => 'Schedule', 'status' => $scheduleStatus, 'detail' => "{$overdueTaskCount} overdue / {$totalTasks} tasks ({$taskPct}% done)"],
            $canSeeContracts ? ['dimension' => 'Cost', 'status' => $costStatus, 'detail' => 'Variance: '.($costVariancePct >= 0 ? '+' : '').round($costVariancePct, 1).'%'] : null,
            ['dimension' => 'Quality', 'status' => $qualityStatus, 'detail' => "{$openSnags} open snags/defects"],
            ['dimension' => 'Safety', 'status' => $safetyStatus, 'detail' => "{$openIncidents} open incidents".($criticalIncidents > 0 ? " ({$criticalIncidents} critical)" : '')],
        ]));

        return view('reports.project-executive-pack', [
            'project' => $project->loadMissing(['client:id,name', 'manager:id,name']),
            'generatedBy' => $user->name,
            'from' => $from,
            'to' => $to,
            'canSeeCosts' => $canSeeCosts,
            'canSeeContracts' => $canSeeContracts,
            'evm' => $evm,
            'sheq' => $sheq,
            'health' => $health,
            'taskSummary' => [
                'total' => $totalTasks,
                'done' => $doneTasks,
                'in_progress' => $inProgressTasks,
                'blocked' => $blockedTasks,
                'overdue' => $overdueTaskCount,
                'completion_pct' => $taskPct,
            ],
            'overdueTasks' => $overdueTasks,
            'milestones' => $milestones,
            'openRfis' => $openRfis,
            'docStats' => $docStats,
        ]);
    }

    public function commercial(Request $request, CdeProject $project, EvmService $evmService): View
    {
        $user = $this->authorizeReporting($project);
        $matrix = app(ProjectResponsibilityMatrix::class);

        $canSeeContracts = $matrix->allows($user, $project, 'see_contracts');
        $canSeeBoq = $matrix->allows($user, $project, 'see_boq');
        $canSeeCosts = $matrix->allows($user, $project, 'see_costs');

        abort_unless($canSeeContracts || $canSeeBoq, 403);

        [$from, $to] = $this->parseDateRange($request);
        $pid = $project->id;
        $cid = $project->company_id;

        $evm = $canSeeCosts ? $evmService->calculate($project) : null;

        $contracts = $canSeeContracts
            ? $project->contracts()->with(['vendor:id,name'])->get()
            : collect();

        $contractTotals = [
            'original' => (float) $contracts->sum('original_value'),
            'revised' => (float) $contracts->sum('revised_value'),
            'paid' => (float) $contracts->sum('amount_paid'),
            'variance' => (float) $contracts->sum('revised_value') - (float) $contracts->sum('original_value'),
        ];

        $boqs = $canSeeBoq
            ? $project->boqs()->withCount('items')->orderByDesc('created_at')->get()
            : collect();

        $boqTotal = (float) $boqs->sum('total_value');

        $changeOrders = $canSeeContracts
            ? ChangeOrder::where('cde_project_id', $pid)
                ->orderByDesc('created_at')
                ->limit(25)
                ->get()
            : collect();

        $financial = [
            'invoiced' => $canSeeContracts
                ? (float) Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereBetween('issue_date', [$from, $to])->sum('total_amount')
                : 0.0,
            'received' => $canSeeContracts
                ? (float) InvoicePayment::where('cde_project_id', $pid)->whereBetween('payment_date', [$from, $to])->sum('amount')
                : 0.0,
            'outstanding' => $canSeeContracts
                ? (float) Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereNotIn('status', ['paid', 'cancelled'])->selectRaw('COALESCE(SUM(total_amount - amount_paid), 0) as total')->value('total')
                : 0.0,
            'overdue_invoices' => $canSeeContracts
                ? Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereNotIn('status', ['paid', 'cancelled'])->whereNotNull('due_date')->where('due_date', '<', now())->count()
                : 0,
            'expenses' => $canSeeCosts
                ? (float) Expense::where('cde_project_id', $pid)->where('company_id', $cid)->where('status', '!=', 'rejected')->whereBetween('expense_date', [$from, $to])->sum('amount')
                : 0.0,
        ];

        $invoices = $canSeeContracts
            ? Invoice::where('cde_project_id', $pid)
                ->where('company_id', $cid)
                ->whereBetween('issue_date', [$from, $to])
                ->with(['client:id,name'])
                ->orderByDesc('issue_date')
                ->limit(25)
                ->get()
            : collect();

        $expenseBreakdown = $canSeeCosts
            ? Expense::where('cde_project_id', $pid)
                ->where('company_id', $cid)
                ->where('status', '!=', 'rejected')
                ->whereBetween('expense_date', [$from, $to])
                ->selectRaw('category, SUM(amount) as total, COUNT(*) as cnt')
                ->groupBy('category')
                ->orderByDesc('total')
                ->get()
            : collect();

        return view('reports.project-commercial-pack', [
            'project' => $project->loadMissing(['client:id,name', 'manager:id,name']),
            'generatedBy' => $user->name,
            'from' => $from,
            'to' => $to,
            'canSeeContracts' => $canSeeContracts,
            'canSeeBoq' => $canSeeBoq,
            'canSeeCosts' => $canSeeCosts,
            'evm' => $evm,
            'contracts' => $contracts,
            'contractTotals' => $contractTotals,
            'boqs' => $boqs,
            'boqTotal' => $boqTotal,
            'changeOrders' => $changeOrders,
            'financial' => $financial,
            'invoices' => $invoices,
            'expenseBreakdown' => $expenseBreakdown,
        ]);
    }

    private function authorizeReporting(CdeProject $project): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $sameCompany = $user->isSuperAdmin()
            || (int) $user->company_id === (int) $project->company_id
            || DB::table('company_user')
                ->where('company_id', $project->company_id)
                ->where('user_id', $user->id)
                ->exists();

        abort_unless(
            $sameCompany
            && $project->hasModule('reporting')
            && ProjectNavigation::canOpen($project, $user, 'reports'),
            403
        );

        return $user;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function parseDateRange(Request $request): array
    {
        try {
            $from = $request->filled('from')
                ? Carbon::parse((string) $request->query('from'))->startOfDay()
                : now()->startOfYear();
        } catch (\Throwable) {
            $from = now()->startOfYear();
        }

        try {
            $to = $request->filled('to')
                ? Carbon::parse((string) $request->query('to'))->endOfDay()
                : now()->endOfDay();
        } catch (\Throwable) {
            $to = now()->endOfDay();
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }
}
