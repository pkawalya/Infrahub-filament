<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages\Modules;

use App\Filament\App\Resources\CdeProjectResource\Pages\BaseModulePage;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\AiAssistantService;
use App\Services\InventoryReportService;
use App\Services\Scheduling\EvmService;
use App\Services\Sheq\SheqMetrics;
use App\Support\CurrencyHelper;
use Carbon\Carbon;

class ReportingPage extends BaseModulePage
{
    protected static string $moduleCode = 'reporting';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Reporting & Dashboards';

    protected string $view = 'filament.app.pages.modules.reporting';

    // ── Date Range Filter ──
    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public string $activeReport = 'summary';

    // ── AI Project Pulse ──
    public string $aiPulse = '';

    public bool $aiPulseLoading = false;

    public string $aiQuestion = '';

    public string $aiAnswer = '';

    public bool $aiAnswerLoading = false;

    /** What a report shows beyond the basics everyone with this page may see. */
    public const REPORT_NEEDS = [
        'financial' => ['see_contracts', 'see_costs'], 'contracts' => ['see_contracts'],
        'stock_valuation' => ['see_stock'], 'slow_moving' => ['see_stock'], 'expiry' => ['see_stock'],
        'inventory_audit' => ['see_stock'], 'procurement' => ['see_stock'],
        'ai' => ['see_contracts', 'see_costs'],
    ];

    public function mayRead(string $report): bool
    {
        return collect(self::REPORT_NEEDS[$report] ?? [])->every(fn ($permission) => $this->sees($permission));
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->dateFrom = now()->startOfYear()->format('Y-m-d');
        $this->dateTo = now()->format('Y-m-d');
    }

    public function updatedDateFrom(): void
    { /* triggers Livewire re-render */
    }

    public function updatedDateTo(): void
    { /* triggers Livewire re-render */
    }

    public function updatedActiveReport(): void
    {
        if (! $this->mayRead($this->activeReport)) {
            $this->activeReport = 'summary';
        }
    }

    // ─────────────────────────────────────────────────────────
    // AI Project Pulse — live project status analysis
    // ─────────────────────────────────────────────────────────

    /**
     * Called by the Blade template "Generate AI Pulse" button.
     * Assembles live project KPIs and asks Gemini for a status analysis.
     */
    public function generateAiPulse(): void
    {
        abort_unless($this->mayRead('ai'), 403);

        $this->aiPulseLoading = true;
        $this->aiPulse = '';

        $r = $this->record;
        $ai = app(AiAssistantService::class);

        if (! $ai->isAvailable()) {
            $this->aiPulse = '⚠️ AI is not configured. Add your GEMINI_API_KEY to the .env file.';
            $this->aiPulseLoading = false;

            return;
        }

        // Gather live KPIs from all modules
        $totalTasks = $r->tasks()->count();
        $doneTasks = $r->tasks()->where('status', 'done')->count();
        $overdueTasks = $r->tasks()->where('status', '!=', 'done')->whereNotNull('due_date')->where('due_date', '<', now())->count();
        $taskPct = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100) : 0;

        $totalDocs = $r->documents()->count();
        $wip = $r->documents()->where('status', 'S0')->count();
        $approved = $r->documents()->whereIn('status', ['S4', 'S6', 'S7'])->count();

        $openRfis = $r->rfis()->whereIn('status', ['open', 'under_review'])->count();
        $totalRfis = $r->rfis()->count();

        $openIncidents = $r->safetyIncidents()->whereNotIn('status', ['closed', 'resolved'])->count();
        $critIncidents = $r->safetyIncidents()->whereIn('severity', ['critical', 'fatal'])->whereNotIn('status', ['closed', 'resolved'])->count();

        $contractOriginal = (float) $r->contracts()->sum('original_value');
        $contractRevised = (float) $r->contracts()->sum('revised_value');
        $costVariancePct = $contractOriginal > 0 ? round((($contractRevised - $contractOriginal) / $contractOriginal) * 100, 1) : 0;

        $invoiced = (float) Invoice::where('cde_project_id', $r->id)->sum('total_amount');
        $received = (float) InvoicePayment::where('company_id', $r->company_id)->where('cde_project_id', $r->id)->sum('amount');
        $expenses = (float) Expense::where('cde_project_id', $r->id)->where('status', '!=', 'rejected')->sum('amount');

        $openSnags = $r->snagItems()->whereIn('status', ['open', 'in_progress'])->count();
        $totalMilestones = $r->milestones()->count();
        $lateMilestones = $r->milestones()->where('status', '!=', 'completed')->whereNotNull('target_date')->where('target_date', '<', now())->count();

        $kpis = [
            'overall_task_completion' => "{$taskPct}% ({$doneTasks}/{$totalTasks} tasks done)",
            'overdue_tasks' => $overdueTasks,
            'total_documents' => $totalDocs." ({$wip} WIP, {$approved} approved/published)",
            'open_rfis' => "{$openRfis} of {$totalRfis} total",
            'open_safety_incidents' => "{$openIncidents}".($critIncidents > 0 ? " (⚠️ {$critIncidents} critical)" : ''),
            'contract_cost_variance' => ($costVariancePct >= 0 ? '+' : '')."{$costVariancePct}%",
            'total_invoiced' => CurrencyHelper::formatCompact($invoiced),
            'total_received' => CurrencyHelper::formatCompact($received),
            'total_expenses' => CurrencyHelper::formatCompact($expenses),
            'open_snags_defects' => $openSnags,
            'milestone_delays' => "{$lateMilestones} of {$totalMilestones} milestones behind schedule",
        ];

        $this->aiPulse = $ai->generateProjectSummary($r->name, $kpis);
        $this->aiPulseLoading = false;
    }

    /**
     * Called by the Blade template "Ask" button for conversational Q&A.
     * The assistant looks things up in this project, as far as the person may see it.
     */
    public function askAi(): void
    {
        abort_unless($this->mayRead('ai'), 403);

        if (empty(trim($this->aiQuestion))) {
            return;
        }

        try {
            $this->aiAnswer = app(\App\Services\Ai\ProjectAssistant::class)->ask(auth()->user(), mb_substr($this->aiQuestion, 0, 4000), [], $this->record)['text'];
        } catch (\App\Services\Ai\AiUnavailable $e) {
            $this->aiAnswer = $e->getMessage();
        }
    }

    private function from(): Carbon
    {
        return Carbon::parse($this->dateFrom ?? now()->startOfYear());
    }

    private function to(): Carbon
    {
        return Carbon::parse($this->dateTo ?? now())->endOfDay();
    }

    // ═══════════════════════════════════════════
    // Stats Cards
    // ═══════════════════════════════════════════
    public function getStats(): array
    {
        $r = $this->record;
        $totalTasks = $r->tasks()->count();
        $doneTasks = $r->tasks()->where('status', 'done')->count();
        $progress = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100) : 0;
        $boqValue = $r->boqs()->sum('total_value');
        $contractValue = $r->contracts()->sum('original_value');

        $money = $this->sees('see_contracts');

        return array_values(array_filter([
            ['label' => 'Progress', 'value' => $progress.'%', 'sub' => $doneTasks.'/'.$totalTasks.' tasks', 'sub_type' => $progress >= 75 ? 'success' : ($progress >= 40 ? 'warning' : 'neutral'), 'primary' => true, 'icon' => 'heroicon-o-chart-bar'],
            ! $this->sees('see_boq') ? null : ['label' => 'BOQ Value', 'value' => CurrencyHelper::formatCompact($boqValue), 'full_value' => CurrencyHelper::format($boqValue, 0), 'sub' => $r->boqs()->count().' BOQs', 'icon' => 'heroicon-o-currency-dollar', 'icon_color' => '#059669', 'icon_bg' => '#ecfdf5'],
            ! $money ? null : ['label' => 'Contract Value', 'value' => CurrencyHelper::formatCompact($contractValue), 'full_value' => CurrencyHelper::format($contractValue, 0), 'sub' => $r->contracts()->where('status', 'active')->count().' active', 'icon' => 'heroicon-o-document-text', 'icon_color' => '#2563eb', 'icon_bg' => '#eff6ff'],
            ['label' => 'Safety Incidents', 'value' => $r->safetyIncidents()->count(), 'sub' => $r->safetyIncidents()->whereNotIn('status', ['closed', 'resolved'])->count().' open', 'sub_type' => $r->safetyIncidents()->whereNotIn('status', ['closed', 'resolved'])->count() > 0 ? 'danger' : 'success', 'icon' => 'heroicon-o-shield-exclamation', 'icon_color' => '#d97706', 'icon_bg' => '#fffbeb'],
        ]));
    }

    // ═══════════════════════════════════════════
    // Report: Project Summary
    // ═══════════════════════════════════════════
    public function getProjectSummaryReport(): array
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();

        $taskBreakdown = ['to_do' => 0, 'in_progress' => 0, 'review' => 0, 'done' => 0, 'blocked' => 0];
        $tasks = $r->tasks()->selectRaw('status, count(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        foreach ($tasks as $s => $c) {
            $taskBreakdown[$s] = $c;
        }

        $health = $this->getProjectHealth();
        $milestones = $r->milestones()->orderBy('target_date')->limit(20)->get(['name', 'target_date', 'actual_date', 'status']);
        $moduleSummary = $this->getModuleSummary();

        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $start = $month->copy()->startOfMonth();
            $end = $month->copy()->endOfMonth();
            $trend[] = [
                'label' => $month->format('M'),
                'tasks_completed' => $r->tasks()->where('status', 'done')->whereBetween('completed_at', [$start, $end])->count(),
                'logs' => $r->dailySiteLogs()->whereBetween('log_date', [$start, $end])->count(),
            ];
        }

        return [
            'task_breakdown' => $taskBreakdown,
            'total_tasks' => array_sum($taskBreakdown),
            'health' => $health,
            'milestones' => $milestones->map(fn ($m) => [
                'title' => $m->name,
                'target' => $m->target_date?->format('M d'),
                'actual' => $m->actual_date?->format('M d'),
                'status' => $m->status,
                'is_late' => $m->target_date && ! $m->actual_date && $m->target_date->isPast(),
            ])->toArray(),
            'module_summary' => $moduleSummary,
            'trend' => $trend,
        ];
    }

    // ═══════════════════════════════════════════
    // Report: Financial
    // ═══════════════════════════════════════════
    public function getFinancialReport(): array
    {
        $r = $this->record;
        $pid = $r->id;
        $from = $this->from();
        $to = $this->to();

        $cid = $r->company_id;

        $invoiced = (float) Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereBetween('issue_date', [$from, $to])->sum('total_amount');
        $received = (float) InvoicePayment::where('cde_project_id', $pid)->whereBetween('payment_date', [$from, $to])->sum('amount');
        $expenses = (float) Expense::where('cde_project_id', $pid)->where('company_id', $cid)->where('status', '!=', 'rejected')->whereBetween('expense_date', [$from, $to])->sum('amount');
        $outstanding = (float) Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereNotIn('status', ['paid', 'cancelled'])->selectRaw('SUM(total_amount - amount_paid) as total')->value('total');
        $overdue = Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereNotIn('status', ['paid', 'cancelled'])->whereNotNull('due_date')->where('due_date', '<', now())->count();

        // Invoices by status
        $byStatus = Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereBetween('issue_date', [$from, $to])
            ->selectRaw('status, count(*) as cnt, sum(total_amount) as total')
            ->groupBy('status')->get()->map(fn ($r) => ['status' => $r->status, 'count' => $r->cnt, 'total' => (float) $r->total])->toArray();

        // Monthly cash flow
        $cashFlow = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $cashFlow[] = [
                'label' => $m->format('M'),
                'invoiced' => (float) Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereYear('issue_date', $m->year)->whereMonth('issue_date', $m->month)->sum('total_amount'),
                'received' => (float) InvoicePayment::where('cde_project_id', $pid)->whereYear('payment_date', $m->year)->whereMonth('payment_date', $m->month)->sum('amount'),
                'expenses' => (float) Expense::where('cde_project_id', $pid)->where('company_id', $cid)->where('status', '!=', 'rejected')->whereYear('expense_date', $m->year)->whereMonth('expense_date', $m->month)->sum('amount'),
            ];
        }

        // Expense breakdown
        $expenseBreakdown = Expense::where('cde_project_id', $pid)->where('company_id', $cid)->where('status', '!=', 'rejected')
            ->whereBetween('expense_date', [$from, $to])
            ->selectRaw('category, SUM(amount) as total, COUNT(*) as cnt')
            ->groupBy('category')->orderByDesc('total')->get()
            ->map(fn ($r) => ['category' => ucfirst(str_replace('_', ' ', $r->category)), 'total' => (float) $r->total, 'total_fmt' => CurrencyHelper::format($r->total, 0), 'count' => $r->cnt])->toArray();

        return compact('invoiced', 'received', 'expenses', 'outstanding', 'overdue', 'byStatus', 'cashFlow', 'expenseBreakdown');
    }

    // ═══════════════════════════════════════════
    // Report: Tasks
    // ═══════════════════════════════════════════
    public function getTaskReport(): array
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();

        $tasks = $r->tasks()->whereBetween('created_at', [$from, $to])->with('assignee')->get();
        $byStatus = $tasks->groupBy('status')->map->count()->toArray();
        $byPriority = $tasks->groupBy('priority')->map->count()->toArray();
        $byAssignee = $tasks->groupBy(fn ($t) => $t->assignee?->name ?? 'Unassigned')
            ->map(fn ($group) => ['total' => $group->count(), 'done' => $group->where('status', 'done')->count()])
            ->sortByDesc('total')->take(15)->toArray();

        $overdue = $r->tasks()->where('status', '!=', 'done')
            ->whereNotNull('due_date')->where('due_date', '<', now())
            ->with('assignee')->limit(20)->get()
            ->map(fn ($t) => [
                'title' => $t->title,
                'assignee' => $t->assignee?->name ?? '—',
                'due' => $t->due_date?->format('M d, Y'),
                'days_overdue' => $t->due_date ? (int) now()->diffInDays($t->due_date) : 0,
                'priority' => $t->priority ?? 'medium',
            ])->toArray();

        $completedInRange = $r->tasks()->where('status', 'done')
            ->whereBetween('completed_at', [$from, $to])->count();
        $createdInRange = $tasks->count();

        return compact('byStatus', 'byPriority', 'byAssignee', 'overdue', 'completedInRange', 'createdInRange');
    }

    // ═══════════════════════════════════════════
    // Report: Documents
    // ═══════════════════════════════════════════
    public function getDocumentReport(): array
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();

        $docs = $r->documents()->whereBetween('created_at', [$from, $to])->get();
        $byStatus = $docs->groupBy('status')->map->count()->toArray();
        $byDiscipline = $docs->groupBy('discipline')->map->count()->sortDesc()->toArray();
        $bySuitability = $docs->groupBy('suitability_code')->map->count()->toArray();

        $recentUploads = $r->documents()->whereBetween('created_at', [$from, $to])
            ->with('uploadedBy')->latest()->limit(15)->get()
            ->map(fn ($d) => [
                'title' => $d->title,
                'doc_number' => $d->document_number,
                'status' => $d->status,
                'suitability' => $d->suitability_code,
                'uploaded_by' => $d->uploadedBy?->name ?? '—',
                'date' => $d->created_at->format('M d, Y'),
                'revision' => $d->revision,
            ])->toArray();

        return [
            'total' => $docs->count(),
            'by_status' => $byStatus,
            'by_discipline' => $byDiscipline,
            'by_suitability' => $bySuitability,
            'recent_uploads' => $recentUploads,
        ];
    }

    // ═══════════════════════════════════════════
    // Report: Contracts
    // ═══════════════════════════════════════════
    public function getContractReport(): array
    {
        $r = $this->record;
        $contracts = $r->contracts()->with('vendor')->get();

        $byStatus = $contracts->groupBy('status')->map->count()->toArray();
        $byType = $contracts->groupBy('type')->map->count()->toArray();
        $totalOriginal = $contracts->sum('original_value');
        $totalRevised = $contracts->sum('revised_value');
        $totalPaid = $contracts->sum('amount_paid');
        $variance = $totalRevised - $totalOriginal;

        $details = $contracts->map(fn ($c) => [
            'number' => $c->contract_number,
            'title' => $c->title,
            'vendor' => $c->vendor?->name ?? '—',
            'type' => $c->type,
            'status' => $c->status,
            'original' => CurrencyHelper::format($c->original_value, 0),
            'revised' => CurrencyHelper::format($c->revised_value, 0),
            'paid' => CurrencyHelper::format($c->amount_paid, 0),
            'pct' => $c->revised_value > 0 ? round(($c->amount_paid / $c->revised_value) * 100) : 0,
        ])->toArray();

        return compact('byStatus', 'byType', 'totalOriginal', 'totalRevised', 'totalPaid', 'variance', 'details');
    }

    // ═══════════════════════════════════════════
    // Report: Safety
    // ═══════════════════════════════════════════
    public function getSafetyReport(): array
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();

        $incidents = $r->safetyIncidents()->whereBetween('created_at', [$from, $to])->get();
        $bySeverity = $incidents->groupBy('severity')->map->count()->toArray();
        $byStatus = $incidents->groupBy('status')->map->count()->toArray();
        $byType = $incidents->groupBy('type')->map->count()->toArray();

        $details = $incidents->sortByDesc('created_at')->take(20)->map(fn ($i) => [
            'title' => $i->title,
            'type' => $i->type,
            'severity' => $i->severity,
            'status' => $i->status,
            'date' => $i->incident_date?->format('M d, Y') ?? $i->created_at->format('M d, Y'),
            'location' => $i->location ?? '—',
        ])->values()->toArray();

        // Monthly trend
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $trend[] = [
                'label' => $m->format('M'),
                'count' => $r->safetyIncidents()->whereYear('created_at', $m->year)->whereMonth('created_at', $m->month)->count(),
            ];
        }

        return compact('bySeverity', 'byStatus', 'byType', 'details', 'trend');
    }

    // ═══════════════════════════════════════════
    // Report: EVM & Schedule
    // ═══════════════════════════════════════════
    public function getEvmReport(): array
    {
        $r = $this->record;
        $evm = app(EvmService::class)->calculate($r);
        $asOfDate = now()->startOfDay();

        $overdueList = $r->tasks()
            ->where('status', '!=', 'done')
            ->whereNotNull('due_date')
            ->where('due_date', '<', $asOfDate)
            ->with('assignee:id,name')
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(fn ($t) => [
                'title' => $t->title,
                'assignee' => $t->assignee?->name ?? '—',
                'due' => $t->due_date?->format('M d, Y'),
                'days_overdue' => $t->due_date ? (int) $t->due_date->diffInDays(now()) : 0,
                'priority' => $t->priority ?? 'medium',
            ])->toArray();

        $slippingList = $r->milestones()
            ->where(function ($query) use ($asOfDate) {
                $query->where('status', 'delayed')
                    ->orWhere(function ($overdue) use ($asOfDate) {
                        $overdue->whereNotIn('status', ['completed', 'cancelled'])
                            ->whereNotNull('target_date')
                            ->whereDate('target_date', '<', $asOfDate->toDateString());
                    });
            })
            ->orderBy('target_date')
            ->limit(10)
            ->get()
            ->map(fn ($m) => [
                'name' => $m->name,
                'target' => $m->target_date?->format('M d, Y') ?? '—',
                'status' => $m->status,
                'days_late' => ($m->target_date && $m->target_date->isPast()) ? (int) $m->target_date->diffInDays(now()) : 0,
            ])->toArray();

        return array_merge($evm, [
            'can_see_costs' => $this->sees('see_costs'),
            'overdue_list' => $overdueList,
            'slipping_milestone_list' => $slippingList,
        ]);
    }

    // ═══════════════════════════════════════════
    // Report: SHEQ Compliance
    // ═══════════════════════════════════════════
    public function getSheqReport(): array
    {
        return app(SheqMetrics::class)->forProject($this->record);
    }

    // ═══════════════════════════════════════════
    // Report: RFIs
    // ═══════════════════════════════════════════
    public function getRfiReport(): array
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();

        $rfis = $r->rfis()->whereBetween('created_at', [$from, $to])->with('assignee')->get();
        $byStatus = $rfis->groupBy('status')->map->count()->toArray();
        $avgResponseDays = $rfis->filter(fn ($rfi) => $rfi->answered_at)->avg(fn ($rfi) => $rfi->created_at->diffInDays($rfi->answered_at));

        $details = $rfis->sortByDesc('created_at')->take(20)->map(fn ($rfi) => [
            'number' => $rfi->rfi_number ?? '—',
            'subject' => $rfi->subject,
            'status' => $rfi->status,
            'assignee' => $rfi->assignee?->name ?? '—',
            'date' => $rfi->created_at->format('M d, Y'),
            'response_days' => $rfi->answered_at ? $rfi->created_at->diffInDays($rfi->answered_at) : null,
        ])->values()->toArray();

        return ['total' => $rfis->count(), 'by_status' => $byStatus, 'avg_response_days' => round($avgResponseDays ?? 0, 1), 'details' => $details];
    }

    // ═══════════════════════════════════════════
    // CSV Export
    // ═══════════════════════════════════════════
    public function exportReport(string $reportType): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($this->mayRead($reportType), 403);

        $filename = $this->record->name.'_'.$reportType.'_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($reportType) {
            $handle = fopen('php://output', 'w');

            match ($reportType) {
                'financial' => $this->exportFinancialCsv($handle),
                'tasks' => $this->exportTasksCsv($handle),
                'documents' => $this->exportDocumentsCsv($handle),
                'contracts' => $this->exportContractsCsv($handle),
                'safety' => $this->exportSafetyCsv($handle),
                'rfis' => $this->exportRfisCsv($handle),
                'evm' => $this->exportEvmCsv($handle),
                'sheq' => $this->exportSheqCsv($handle),
                'stock_valuation' => $this->exportStockValuationCsv($handle),
                'slow_moving' => $this->exportSlowMovingCsv($handle),
                'expiry' => $this->exportExpiryCsv($handle),
                'inventory_audit' => $this->exportInventoryAuditCsv($handle),
                'procurement' => $this->exportProcurementCsv($handle),
                default => $this->exportSummaryCsv($handle),
            };

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportFinancialCsv($handle): void
    {
        $r = $this->record;
        $pid = $r->id;
        $cid = $r->company_id;
        $from = $this->from();
        $to = $this->to();
        fputcsv($handle, ['Financial Report - '.$r->name, 'From: '.$from->format('M d, Y'), 'To: '.$to->format('M d, Y')]);
        fputcsv($handle, []);

        // Invoices
        fputcsv($handle, ['INVOICES']);
        fputcsv($handle, ['Invoice #', 'Client', 'Status', 'Issue Date', 'Due Date', 'Total', 'Paid', 'Balance']);
        $invoices = Invoice::where('cde_project_id', $pid)->where('company_id', $cid)->whereBetween('issue_date', [$from, $to])->with('client')->get();
        foreach ($invoices as $inv) {
            fputcsv($handle, [$inv->invoice_number, $inv->client?->name, $inv->status, $inv->issue_date?->format('Y-m-d'), $inv->due_date?->format('Y-m-d'), $inv->total_amount, $inv->amount_paid, $inv->total_amount - $inv->amount_paid]);
        }
        fputcsv($handle, []);

        // Expenses
        fputcsv($handle, ['EXPENSES']);
        fputcsv($handle, ['Title', 'Category', 'Amount', 'Date', 'Status']);
        $expenses = Expense::where('cde_project_id', $pid)->where('company_id', $cid)->whereBetween('expense_date', [$from, $to])->get();
        foreach ($expenses as $exp) {
            fputcsv($handle, [$exp->title, $exp->category, $exp->amount, $exp->expense_date?->format('Y-m-d'), $exp->status]);
        }
    }

    private function exportTasksCsv($handle): void
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();
        fputcsv($handle, ['Task Report - '.$r->name, 'From: '.$from->format('M d, Y'), 'To: '.$to->format('M d, Y')]);
        fputcsv($handle, []);
        fputcsv($handle, ['Title', 'Status', 'Priority', 'Assignee', 'Due Date', 'Created', 'Completed']);
        $tasks = $r->tasks()->whereBetween('created_at', [$from, $to])->with('assignee')->get();
        foreach ($tasks as $t) {
            fputcsv($handle, [$t->title, $t->status, $t->priority, $t->assignee?->name, $t->due_date?->format('Y-m-d'), $t->created_at->format('Y-m-d'), $t->completed_at?->format('Y-m-d')]);
        }
    }

    private function exportDocumentsCsv($handle): void
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();
        fputcsv($handle, ['Document Report - '.$r->name, 'From: '.$from->format('M d, Y'), 'To: '.$to->format('M d, Y')]);
        fputcsv($handle, []);
        fputcsv($handle, ['Doc #', 'Title', 'Discipline', 'Status', 'Suitability', 'Revision', 'Uploaded By', 'Date']);
        $docs = $r->documents()->whereBetween('created_at', [$from, $to])->with('uploadedBy')->get();
        foreach ($docs as $d) {
            fputcsv($handle, [$d->document_number, $d->title, $d->discipline, $d->status, $d->suitability_code, $d->revision, $d->uploadedBy?->name, $d->created_at->format('Y-m-d')]);
        }
    }

    private function exportContractsCsv($handle): void
    {
        $r = $this->record;
        fputcsv($handle, ['Contract Report - '.$r->name]);
        fputcsv($handle, []);
        fputcsv($handle, ['Contract #', 'Title', 'Vendor', 'Type', 'Status', 'Original Value', 'Revised Value', 'Paid', '% Paid']);
        $contracts = $r->contracts()->with('vendor')->get();
        foreach ($contracts as $c) {
            fputcsv($handle, [$c->contract_number, $c->title, $c->vendor?->name, $c->type, $c->status, $c->original_value, $c->revised_value, $c->amount_paid, $c->revised_value > 0 ? round(($c->amount_paid / $c->revised_value) * 100).'%' : '0%']);
        }
    }

    private function exportSafetyCsv($handle): void
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();
        fputcsv($handle, ['Safety Report - '.$r->name, 'From: '.$from->format('M d, Y'), 'To: '.$to->format('M d, Y')]);
        fputcsv($handle, []);
        fputcsv($handle, ['Title', 'Type', 'Severity', 'Status', 'Date', 'Location']);
        $incidents = $r->safetyIncidents()->whereBetween('created_at', [$from, $to])->get();
        foreach ($incidents as $i) {
            fputcsv($handle, [$i->title, $i->type, $i->severity, $i->status, $i->incident_date?->format('Y-m-d') ?? $i->created_at->format('Y-m-d'), $i->location]);
        }
    }

    private function exportRfisCsv($handle): void
    {
        $r = $this->record;
        $from = $this->from();
        $to = $this->to();
        fputcsv($handle, ['RFI Report - '.$r->name, 'From: '.$from->format('M d, Y'), 'To: '.$to->format('M d, Y')]);
        fputcsv($handle, []);
        fputcsv($handle, ['RFI #', 'Subject', 'Status', 'Assignee', 'Created', 'Response Days']);
        $rfis = $r->rfis()->whereBetween('created_at', [$from, $to])->with('assignee')->get();
        foreach ($rfis as $rfi) {
            fputcsv($handle, [$rfi->rfi_number, $rfi->subject, $rfi->status, $rfi->assignee?->name, $rfi->created_at->format('Y-m-d'), $rfi->responded_at ? $rfi->created_at->diffInDays($rfi->responded_at) : '—']);
        }
    }

    private function exportEvmCsv($handle): void
    {
        $r = $this->record;
        $evm = $this->getEvmReport();
        fputcsv($handle, ['EVM & Schedule Report - '.$r->name, 'As of: '.$evm['as_of']]);
        fputcsv($handle, []);
        fputcsv($handle, ['Metric', 'Value']);
        fputcsv($handle, ['Health', $evm['health_label']]);
        fputcsv($handle, ['Planned Progress (%)', $evm['planned_percent'].'%']);
        fputcsv($handle, ['Earned Progress (%)', $evm['earned_percent'].'%']);
        fputcsv($handle, ['SPI', $evm['spi'] ?? '—']);
        fputcsv($handle, ['Overdue Tasks', $evm['overdue_tasks']]);
        fputcsv($handle, ['Slipping Milestones', $evm['slipping_milestones']]);

        if ($evm['can_see_costs']) {
            fputcsv($handle, ['BAC', $evm['bac']]);
            fputcsv($handle, ['PV', $evm['pv']]);
            fputcsv($handle, ['EV', $evm['ev']]);
            fputcsv($handle, ['AC', $evm['ac']]);
            fputcsv($handle, ['CPI', $evm['cpi'] ?? '—']);
            fputcsv($handle, ['EAC', $evm['eac'] ?? '—']);
            fputcsv($handle, ['VAC', $evm['vac'] ?? '—']);
        }
    }

    private function exportSheqCsv($handle): void
    {
        $r = $this->record;
        $m = $this->getSheqReport();
        fputcsv($handle, ['SHEQ Compliance Report - '.$r->name, 'Generated: '.now()->format('Y-m-d H:i')]);
        fputcsv($handle, []);
        fputcsv($handle, ['Metric', 'Value']);
        fputcsv($handle, ['Man-hours', $m['man_hours']]);
        fputcsv($handle, ['TRIR', $m['trir'] ?? '—']);
        fputcsv($handle, ['LTIFR', $m['ltifr'] ?? '—']);
        fputcsv($handle, ['Near-Miss Ratio', $m['near_miss_ratio'] ?? '—']);
        fputcsv($handle, ['Overdue CAPAs', $m['overdue_capas']]);
        fputcsv($handle, ['Active Permits', $m['ptw_active']]);
        fputcsv($handle, ['Expired Permits', $m['ptw_expired']]);
        fputcsv($handle, ['Critical Risks', $m['risks']['critical']]);
        fputcsv($handle, ['High Risks', $m['risks']['high']]);
        fputcsv($handle, ['Toolbox Talks (Total)', $m['toolbox']['total']]);
        fputcsv($handle, ['Toolbox Talks (This Month)', $m['toolbox']['this_month']]);
        fputcsv($handle, ['Toolbox Attendees', $m['toolbox']['attendees']]);
    }

    private function exportSummaryCsv($handle): void
    {
        $r = $this->record;
        fputcsv($handle, ['Project Summary - '.$r->name]);
        fputcsv($handle, []);
        $summary = $this->getModuleSummary();
        fputcsv($handle, ['Module', 'Total', 'Open/Active']);
        foreach ($summary as $m) {
            fputcsv($handle, [$m['module'], $m['total'], $m['open'] ?? '—']);
        }
    }

    // ═══════════════════════════════════════════
    // ── INVENTORY REPORTS (via InventoryReportService)
    // ═══════════════════════════════════════════

    private function reportService(): InventoryReportService
    {
        return app(InventoryReportService::class);
    }

    public function getStockValuationReport(): array
    {
        return $this->reportService()->stockValuation($this->record->company_id);
    }

    public function getSlowMovingReport(int $days = 90): array
    {
        return $this->reportService()->slowMoving($this->record->company_id, $days);
    }

    public function getExpiryReport(): array
    {
        return $this->reportService()->expiryTracking($this->record->company_id);
    }

    public function getInventoryAuditTrail(int $limit = 100): array
    {
        return $this->reportService()->auditTrail(
            companyId: $this->record->company_id,
            from: $this->from(),
            to: $this->to(),
            limit: $limit,
        );
    }

    public function getProcurementReport(): array
    {
        return $this->reportService()->procurement(
            companyId: $this->record->company_id,
            projectId: $this->record->id,
            from: $this->from(),
            to: $this->to(),
        );
    }

    // ── Inventory CSV Exports ──
    private function exportStockValuationCsv($handle): void
    {
        $r = $this->record;
        $rep = $this->getStockValuationReport();
        fputcsv($handle, ['Stock Valuation Report - '.$r->name, 'Generated: '.now()->format('Y-m-d H:i')]);
        fputcsv($handle, []);
        fputcsv($handle, ['Product', 'SKU', 'Category', 'Unit', 'Unit Cost (UGX)', 'Total Units', 'Total Value (UGX)', 'Min Level', 'Max Level', 'Status']);
        foreach ($rep['by_product'] as $item) {
            $status = $item['is_low'] ? 'LOW STOCK' : ($item['is_over'] ? 'OVER STOCK' : 'OK');
            fputcsv($handle, [$item['product_name'], $item['sku'], $item['category'], $item['unit'], number_format($item['unit_cost'], 0), $item['total_units'], number_format($item['total_value'], 0), $item['reorder_level'], $item['max_level'], $status]);
        }
        fputcsv($handle, []);
        fputcsv($handle, ['TOTAL INVENTORY VALUE', number_format($rep['summary']['total_value'], 0)]);
    }

    private function exportSlowMovingCsv($handle): void
    {
        $r = $this->record;
        $rep = $this->getSlowMovingReport();
        fputcsv($handle, ['Slow-Moving Items Report - '.$r->name, 'Threshold: '.$rep['days_threshold'].' days']);
        fputcsv($handle, []);
        fputcsv($handle, ['Product', 'SKU', 'Stock', 'Unit Cost (UGX)', 'Locked Value (UGX)', 'Last Movement', 'Days Static']);
        foreach ($rep['items'] as $item) {
            fputcsv($handle, [$item['name'], $item['sku'], $item['stock'], number_format($item['cost_price'], 0), number_format($item['stock_value'], 0), $item['last_movement'], $item['days_static'] ?? 'N/A']);
        }
        fputcsv($handle, []);
        fputcsv($handle, ['TOTAL LOCKED VALUE', number_format($rep['locked_value'], 0)]);
    }

    private function exportExpiryCsv($handle): void
    {
        $r = $this->record;
        $rep = $this->getExpiryReport();
        fputcsv($handle, ['Expiry Tracking Report - '.$r->name, 'Generated: '.now()->format('Y-m-d')]);
        fputcsv($handle, []);

        foreach (['expired' => 'EXPIRED', 'expiring_soon' => 'EXPIRING SOON (30 days)', 'safe' => 'SAFE'] as $key => $label) {
            fputcsv($handle, [$label]);
            fputcsv($handle, ['Product', 'SKU', 'Expiry Date', 'Days Left', 'Stock', 'Value (UGX)']);
            foreach ($rep[$key] as $item) {
                fputcsv($handle, [$item['name'], $item['sku'], $item['expiry_date'], $item['days_left'], $item['stock'], number_format($item['stock_value'], 0)]);
            }
            fputcsv($handle, []);
        }
    }

    private function exportInventoryAuditCsv($handle): void
    {
        $r = $this->record;
        $rep = $this->getInventoryAuditTrail(5000); // URA may need full history
        fputcsv($handle, ['Inventory Audit Trail - '.$r->name, 'From: '.$this->from()->format('Y-m-d'), 'To: '.$this->to()->format('Y-m-d'), 'URA COMPLIANCE EXPORT']);
        fputcsv($handle, []);
        fputcsv($handle, ['Date/Time', 'Event Type', 'Reference', 'Product', 'Location/Warehouse', 'Qty Before', 'Qty Change', 'Qty After', 'Unit Cost (UGX)', 'Total Value (UGX)', 'Description', 'Performed By', 'IP Address']);
        foreach ($rep['events'] as $e) {
            fputcsv($handle, [$e['date'], $e['event_type'], $e['reference'], $e['product'], $e['warehouse'], $e['qty_before'], $e['qty_change'], $e['qty_after'], number_format($e['unit_cost'], 0), number_format($e['total_value'], 0), $e['description'], $e['performed_by'], $e['ip_address']]);
        }
    }

    private function exportProcurementCsv($handle): void
    {
        $r = $this->record;
        $rep = $this->getProcurementReport();
        fputcsv($handle, ['Procurement Report - '.$r->name, 'From: '.$this->from()->format('Y-m-d'), 'To: '.$this->to()->format('Y-m-d')]);
        fputcsv($handle, []);
        fputcsv($handle, ['PO #', 'Supplier', 'Status', 'Order Date', 'Expected Delivery', 'Total (UGX)', 'Items', 'Created By', 'Quarter']);
        foreach ($rep['pos'] as $po) {
            fputcsv($handle, [$po['po_number'], $po['supplier'], $po['status'], $po['order_date'], $po['expected'], number_format($po['total'], 0), $po['items'], $po['created_by'], $po['quarter'] ?? '—']);
        }
    }

    // ═══════════════════════════════════════════
    // Helpers (kept from original)
    // ═══════════════════════════════════════════
    public function getProjectHealth(): array
    {
        $r = $this->record;
        $totalTasks = $r->tasks()->count();
        $doneTasks = $r->tasks()->where('status', 'done')->count();
        $overdueTasks = $r->tasks()->where('status', '!=', 'done')->whereNotNull('due_date')->where('due_date', '<', now())->count();
        $taskPct = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100) : 0;

        $overdueRatio = $totalTasks > 0 ? $overdueTasks / $totalTasks : 0;
        $scheduleStatus = $overdueRatio > 0.2 ? 'red' : ($overdueRatio > 0.05 ? 'amber' : 'green');

        $contractOriginal = $r->contracts()->sum('original_value');
        $contractRevised = $r->contracts()->sum('revised_value');
        $costVariance = $contractOriginal > 0 ? (($contractRevised - $contractOriginal) / $contractOriginal) * 100 : 0;
        $costStatus = $costVariance > 10 ? 'red' : ($costVariance > 3 ? 'amber' : 'green');

        $openSnags = $r->snagItems()->whereIn('status', ['open', 'in_progress'])->count();
        $qualityStatus = $openSnags > 20 ? 'red' : ($openSnags > 5 ? 'amber' : 'green');

        $openIncidents = $r->safetyIncidents()->whereNotIn('status', ['closed', 'resolved'])->count();
        $criticalIncidents = $r->safetyIncidents()->whereIn('severity', ['critical', 'fatal'])->whereNotIn('status', ['closed', 'resolved'])->count();
        $safetyStatus = $criticalIncidents > 0 ? 'red' : ($openIncidents > 3 ? 'amber' : 'green');

        return array_values(array_filter([
            ['dimension' => 'Schedule', 'status' => $scheduleStatus, 'detail' => "$overdueTasks overdue / $totalTasks tasks ({$taskPct}% done)"],
            ! $this->sees('see_contracts') ? null : ['dimension' => 'Cost', 'status' => $costStatus, 'detail' => 'Variance: '.($costVariance >= 0 ? '+' : '').round($costVariance, 1).'%'],
            ['dimension' => 'Quality', 'status' => $qualityStatus, 'detail' => "$openSnags open snags/defects"],
            ['dimension' => 'Safety', 'status' => $safetyStatus, 'detail' => "$openIncidents open incidents".($criticalIncidents > 0 ? " ($criticalIncidents critical)" : '')],
        ]));
    }

    public function getModuleSummary(): array
    {
        $r = $this->record;

        return array_values(array_filter([
            ['module' => 'Tasks', 'icon' => '📋', 'total' => $r->tasks()->count(), 'open' => $r->tasks()->whereNotIn('status', ['done'])->count()],
            ['module' => 'Documents', 'icon' => '📁', 'total' => $r->documents()->count(), 'open' => $r->documents()->where('status', 'draft')->count()],
            ['module' => 'RFIs', 'icon' => '❓', 'total' => $r->rfis()->count(), 'open' => $r->rfis()->whereIn('status', ['open', 'submitted'])->count()],
            ! $this->sees('see_contracts') ? null : ['module' => 'Contracts', 'icon' => '📝', 'total' => $r->contracts()->count(), 'open' => $r->contracts()->where('status', 'active')->count()],
            ['module' => 'Work Orders', 'icon' => '🔧', 'total' => $r->workOrders()->count(), 'open' => $r->workOrders()->whereNotIn('status', ['completed', 'closed', 'cancelled'])->count()],
            ['module' => 'Safety', 'icon' => '🛡️', 'total' => $r->safetyIncidents()->count(), 'open' => $r->safetyIncidents()->whereNotIn('status', ['closed', 'resolved'])->count()],
            ['module' => 'Daily Logs', 'icon' => '📊', 'total' => $r->dailySiteLogs()->count(), 'open' => null],
            ['module' => 'Milestones', 'icon' => '🎯', 'total' => $r->milestones()->count(), 'open' => $r->milestones()->whereIn('status', ['pending', 'in_progress'])->count()],
        ]));
    }
}
