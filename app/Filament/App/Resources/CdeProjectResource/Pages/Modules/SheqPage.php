<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages\Modules;

use App\Filament\App\Concerns\ExportsTableCsv;
use App\Filament\App\Concerns\TableForEachTab;
use App\Filament\App\Resources\CdeProjectResource\Pages\BaseModulePage;
use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\Concerns\SheqAdvancedTabs;
use App\Filament\App\Support\GovernanceUiHelper;
use App\Filament\App\Support\SignOffActions;
use App\Models\CdeDocument;
use App\Models\InspectionTemplate;
use App\Models\Ncr;
use App\Models\SafetyIncident;
use App\Models\SafetyInspection;
use App\Models\SheqRiskAssessment;
use App\Models\SnagItem;
use App\Models\SocialRecord;
use App\Models\ToolboxTalk;
use App\Services\AiAssistantService;
use App\Services\Sheq\SheqSignOff;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class SheqPage extends BaseModulePage implements HasForms, HasTable
{
    use ExportsTableCsv, InteractsWithForms, SheqAdvancedTabs, TableForEachTab;

    protected static string $moduleCode = 'sheq';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationLabel = 'SHEQ';

    protected static ?string $title = 'Safety, Health, Environment, Quality & Social';

    protected string $view = 'filament.app.pages.modules.sheq';

    #[\Livewire\Attributes\Url(as: 'tab')]
    public string $activeTab = 'incidents';

    private function pid(): int
    {
        return $this->record->id;
    }

    private function cid(): int
    {
        return $this->record->company_id;
    }

    private function documentOptions(): array
    {
        return CdeDocument::where('cde_project_id', $this->pid())
            ->orderBy('document_number')
            ->get()
            ->mapWithKeys(fn ($doc) => [$doc->id => "{$doc->document_number} — {$doc->title}"])
            ->toArray();
    }

    public static array $types = [
        'injury' => 'Injury',
        'near_miss' => 'Near Miss',
        'property_damage' => 'Property Damage',
        'environmental' => 'Environmental',
        'fire' => 'Fire',
        'chemical' => 'Chemical Spill',
        'fall' => 'Fall',
        'electrical' => 'Electrical',
        'other' => 'Other',
    ];

    public static array $severities = [
        'minor' => 'Minor',
        'moderate' => 'Moderate',
        'major' => 'Major',
        'critical' => 'Critical',
        'fatal' => 'Fatal',
    ];

    public function getStats(): array
    {
        $pid = $this->pid();
        $now = now();

        // Single aggregate query instead of 5 separate queries (exclude Permits to Work)
        $stats = SafetyIncident::where('cde_project_id', $pid)->where('is_ptw', false)->toBase()->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status IN ('reported','investigating') THEN 1 ELSE 0 END) as open_count,
                SUM(CASE WHEN severity IN ('critical','fatal') AND status NOT IN ('closed','resolved') THEN 1 ELSE 0 END) as critical,
                SUM(CASE WHEN MONTH(incident_date) = ? AND YEAR(incident_date) = ? THEN 1 ELSE 0 END) as this_month,
                SUM(CASE WHEN status IN ('resolved','closed') THEN 1 ELSE 0 END) as resolved
        ", [$now->month, $now->year])->first();

        $total = (int) $stats->total;
        $open = (int) $stats->open_count;
        $critical = (int) $stats->critical;
        $thisMonth = (int) $stats->this_month;
        $resolved = (int) $stats->resolved;

        $socialOpen = SocialRecord::where('cde_project_id', $pid)->whereIn('status', ['open', 'in_progress'])->count();

        return [
            [
                'label' => 'Total Incidents',
                'value' => $total,
                'sub' => $open.' open',
                'sub_type' => $open > 0 ? 'warning' : 'success',
                'primary' => true,
                'icon_svg' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:1.125rem;height:1.125rem;color:white;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>',
            ],
            [
                'label' => 'Critical / Fatal',
                'value' => $critical,
                'sub' => $critical > 0 ? 'Immediate attention' : 'None active',
                'sub_type' => $critical > 0 ? 'danger' : 'success',
                'icon_svg' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="#ef4444" style="width:1.125rem;height:1.125rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>',
                'icon_bg' => '#fef2f2',
            ],
            [
                'label' => 'This Month',
                'value' => $thisMonth,
                'sub' => now()->format('F Y'),
                'sub_type' => 'info',
                'icon_svg' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="#3b82f6" style="width:1.125rem;height:1.125rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>',
                'icon_bg' => '#eff6ff',
            ],
            [
                'label' => 'Resolved',
                'value' => $resolved,
                'sub' => $total > 0 ? round(($resolved / $total) * 100).'% resolution' : 'No incidents',
                'sub_type' => 'success',
                'icon_svg' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="#059669" style="width:1.125rem;height:1.125rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" /></svg>',
                'icon_bg' => '#ecfdf5',
            ],
            [
                'label' => 'Social / Community',
                'value' => $socialOpen,
                'sub' => $socialOpen > 0 ? $socialOpen.' open issues' : 'All clear',
                'sub_type' => $socialOpen > 0 ? 'warning' : 'success',
                'icon_svg' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="#8b5cf6" style="width:1.125rem;height:1.125rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" /></svg>',
                'icon_bg' => '#f5f3ff',
            ],
        ];
    }

    public function getSafetyKPIs(): array
    {
        $pid = $this->pid();
        $lastIncident = SafetyIncident::where('cde_project_id', $pid)->latest('incident_date')->value('incident_date');
        $safeDays = $lastIncident ? max(0, (int) now()->diffInDays($lastIncident)) : null;

        $total = SafetyIncident::where('cde_project_id', $pid)->count();
        $resolved = SafetyIncident::where('cde_project_id', $pid)->whereIn('status', ['resolved', 'closed'])->count();
        $resolutionRate = $total > 0 ? round(($resolved / $total) * 100) : 100;

        // Average resolution time (days) for resolved incidents
        $avgResolution = SafetyIncident::where('cde_project_id', $pid)
            ->whereIn('status', ['resolved', 'closed'])
            ->whereNotNull('updated_at') // use updated_at as proxy for resolution date
            ->selectRaw('AVG(DATEDIFF(updated_at, incident_date)) as avg_days')
            ->value('avg_days');

        $inspTotal = SafetyInspection::where('cde_project_id', $pid)->count();
        $inspCompleted = SafetyInspection::where('cde_project_id', $pid)->where('status', 'completed')->count();
        $inspCompletionRate = $inspTotal > 0 ? round(($inspCompleted / $inspTotal) * 100) : 0;
        $avgScore = SafetyInspection::where('cde_project_id', $pid)->where('status', 'completed')
            ->whereNotNull('score')->avg('score');
        $upcomingInsp = SafetyInspection::where('cde_project_id', $pid)
            ->where('status', 'scheduled')
            ->where('scheduled_date', '>=', now())
            ->where('scheduled_date', '<=', now()->addDays(7))->count();
        $overdueInsp = SafetyInspection::where('cde_project_id', $pid)
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->where('scheduled_date', '<', now())->count();

        // Severity breakdown
        $severities = SafetyIncident::where('cde_project_id', $pid)
            ->selectRaw('severity, COUNT(*) as cnt')
            ->groupBy('severity')->pluck('cnt', 'severity')->toArray();

        // Open snag counts
        $openSnags = SnagItem::where('cde_project_id', $pid)->whereIn('status', ['open', 'in_progress'])->count();
        $overdueSnags = SnagItem::where('cde_project_id', $pid)
            ->whereIn('status', ['open', 'in_progress'])
            ->whereNotNull('due_date')->where('due_date', '<', now())->count();

        return [
            'safe_days' => $safeDays,
            'resolution_rate' => $resolutionRate,
            'avg_resolution_days' => $avgResolution ? round($avgResolution, 1) : null,
            'total_inspections' => $inspTotal,
            'inspection_completion_rate' => $inspCompletionRate,
            'avg_inspection_score' => $avgScore ? round($avgScore) : null,
            'upcoming_inspections' => $upcomingInsp,
            'overdue_inspections' => $overdueInsp,
            'severities' => $severities,
            'open_snags' => $openSnags,
            'overdue_snags' => $overdueSnags,
        ];
    }

    /**
     * Monthly incident trend — last 6 months.
     */
    public function getIncidentTrend(): array
    {
        $pid = $this->pid();

        // One grouped query for all six months (was two queries per month).
        $byMonth = SafetyIncident::where('cde_project_id', $pid)
            ->where('incident_date', '>=', now()->subMonths(5)->startOfMonth())
            ->selectRaw("DATE_FORMAT(incident_date, '%Y-%m') as ym, COUNT(*) as total, SUM(severity IN ('critical', 'fatal')) as critical")
            ->groupBy('ym')
            ->get()
            ->keyBy('ym');

        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $row = $byMonth->get($month->format('Y-m'));
            $count = (int) ($row->total ?? 0);
            $critical = (int) ($row->critical ?? 0);

            $trend[] = [
                'label' => $month->format('M'),
                'count' => $count,
                'critical' => $critical,
            ];
        }

        return $trend;
    }

    /**
     * Critical/Fatal incidents that are still open — needs immediate attention.
     */
    public function getCriticalAlerts(): \Illuminate\Database\Eloquent\Collection
    {
        return SafetyIncident::where('cde_project_id', $this->pid())
            ->whereIn('severity', ['critical', 'fatal'])
            ->whereNotIn('status', ['resolved', 'closed'])
            ->with('reporter:id,name')
            ->orderByDesc('incident_date')
            ->limit(10)
            ->get();
    }

    /**
     * Overdue snags for alert display.
     */
    public function getOverdueSnags(): \Illuminate\Database\Eloquent\Collection
    {
        return SnagItem::where('cde_project_id', $this->pid())
            ->whereIn('status', ['open', 'in_progress'])
            ->whereNotNull('due_date')
            ->where('due_date', '<', now())
            ->with('assignee:id,name')
            ->orderBy('due_date')
            ->limit(10)
            ->get();
    }

    /**
     * Upcoming inspections within 7 days.
     */
    public function getUpcomingInspections(): \Illuminate\Database\Eloquent\Collection
    {
        return SafetyInspection::where('cde_project_id', $this->pid())
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->where('scheduled_date', '>=', now()->subDays(3)) // include up to 3 days overdue
            ->where('scheduled_date', '<=', now()->addDays(7))
            ->with('inspector:id,name')
            ->orderBy('scheduled_date')
            ->limit(10)
            ->get();
    }

    private function incidentFormSchema(bool $isCreate = false): array
    {
        return [
            Section::make('Incident Details')->schema([
                Forms\Components\TextInput::make('incident_number')->label('Incident #')
                    ->default(fn () => $isCreate ? \App\Support\RecordNumber::next(SafetyIncident::class, 'incident_number', 'INC-', (int) $this->record->company_id, $this->pid(), 5) : null)
                    ->required()->maxLength(50),
                Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                Forms\Components\Select::make('type')->options(self::$types)->required()->searchable(),
                Forms\Components\Select::make('severity')->options(self::$severities)->required()->default('minor'),
                Forms\Components\Select::make('status')
                    ->options(fn ($record) => $record instanceof SafetyIncident ? app(SheqSignOff::class)->choices(SafetyIncident::$statuses, $record) : SafetyIncident::$statuses)
                    ->required()->default($isCreate ? 'reported' : null),
                Forms\Components\DateTimePicker::make('incident_date')->required()->default(now()),
                Forms\Components\TextInput::make('location')->maxLength(255)->columnSpanFull(),
                Forms\Components\Select::make('reported_by')->label('Reported By')
                    ->options(fn ($record) => $this->peopleOptions($record, 'reported_by'))->searchable()->default(auth()->id()),
                Forms\Components\Select::make('investigated_by')->label('Investigator')
                    ->options(fn ($record) => $this->peopleOptions($record, 'investigated_by'))->searchable()->nullable(),
                Forms\Components\Select::make('cde_document_id')->label('Related Document')
                    ->options(fn () => $this->documentOptions())->searchable()->nullable()->placeholder('Select a document (optional)'),
            ])->columns(2),
            Section::make('Description')->schema([
                Forms\Components\RichEditor::make('description')->label('Incident Description')
                    ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList'])->columnSpanFull(),
            ]),
            Section::make('Investigation & Resolution')->schema([
                Forms\Components\Textarea::make('root_cause')->label('Root Cause Analysis')->rows(3)->columnSpanFull(),
                Forms\Components\Textarea::make('corrective_action')->label('Corrective Actions')->rows(3)->columnSpanFull(),
            ])->collapsed($isCreate),
        ];
    }

    protected function mainHeaderAction(): ?string
    {
        return match ($this->activeTab) {
            'permits' => 'issuePermit',
            'inspections' => 'scheduleInspection',
            'snags' => 'reportSnag',
            'social' => 'logSocial',
            'ncrs' => 'reportNcr',
            'risks' => 'logRisk',
            'toolbox' => 'logToolbox',
            default => 'reportIncident',
        };
    }

    protected function capabilityFor(string $action, ?\Illuminate\Database\Eloquent\Model $record): ?string
    {
        return match ($action) {
            'viewSignOff', 'signOffApprove', 'signOffReturn', 'signOffSubmit', 'signOffWithdraw', 'signOffReopen' => null,
            'reportNcr' => 'report_ncr',
            'investigateNcr', 'proposeCorrectiveAction', 'editNcr' => 'action_ncr',
            'verifyNcr', 'closeNcr', 'reopenNcr', 'bulkCloseNcr', 'bulkDeleteNcr', 'deleteNcr' => 'verify_ncr',
            // By the record itself, not by the tab the browser says is open.
            default => $record instanceof Ncr && $action === 'delete' ? 'verify_ncr' : 'create_record',
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reportIncident')
                ->label('Report Incident')->icon('heroicon-o-plus-circle')->color('danger')
                ->modalWidth('4xl')
                ->schema($this->incidentFormSchema(isCreate: true))
                ->action(function (array $data): void {
                    $data['company_id'] = $this->cid();
                    $data['cde_project_id'] = $this->pid();
                    SafetyIncident::create($data);
                    Notification::make()->title('Incident reported')->success()->send();
                }),

            Action::make('scheduleInspection')
                ->label('Schedule Inspection')->icon('heroicon-o-clipboard-document-check')->color('info')
                ->modalWidth('3xl')
                ->schema([
                    Section::make('Inspection Details')->schema([
                        Forms\Components\TextInput::make('inspection_number')->label('Inspection #')
                            ->default(fn () => \App\Support\RecordNumber::next(SafetyInspection::class, 'inspection_number', 'INSP-', (int) $this->record->company_id, $this->pid(), 4))
                            ->required()->maxLength(50),
                        Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\Select::make('type')->options(InspectionTemplate::$types)->searchable(),
                        Forms\Components\Select::make('inspection_template_id')->label('Template')
                            ->options(fn () => InspectionTemplate::where('company_id', $this->cid())->where('is_active', true)->pluck('name', 'id')->toArray())
                            ->searchable()->nullable(),
                        Forms\Components\DateTimePicker::make('scheduled_date')->required()->default(now()),
                        Forms\Components\Select::make('inspector_id')->label('Inspector')
                            ->options(fn ($record) => $this->peopleOptions($record, 'inspector_id'))->searchable()->default(auth()->id())
                            ->helperText('Only people on this project.'),
                        Forms\Components\TextInput::make('location')->maxLength(255),
                        Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
                        Forms\Components\Select::make('cde_document_id')->label('Related Document')
                            ->options(fn () => $this->documentOptions())->searchable()->nullable()->placeholder('Select a document (optional)'),
                    ])->columns(2),
                ])
                ->action(function (array $data): void {
                    $data['company_id'] = $this->cid();
                    $data['cde_project_id'] = $this->pid();
                    $data['status'] = 'scheduled';
                    SafetyInspection::create($data);
                    Notification::make()->title('Inspection scheduled')->success()->send();
                }),

            Action::make('reportSnag')
                ->label('Report Snag')->icon('heroicon-o-bug-ant')->color('warning')
                ->modalWidth('3xl')
                ->schema([
                    Section::make('Snag / Defect Details')->schema([
                        Forms\Components\TextInput::make('snag_number')->label('Snag #')
                            ->default(fn () => \App\Support\RecordNumber::next(SnagItem::class, 'snag_number', 'SNG-', (int) $this->record->company_id, $this->pid(), 4))
                            ->required()->maxLength(50),
                        Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\Select::make('category')->options(SnagItem::$categories)->searchable(),
                        Forms\Components\Select::make('severity')->options(SnagItem::$severities)->required()->default('minor'),
                        Forms\Components\TextInput::make('location')->maxLength(255),
                        Forms\Components\TextInput::make('trade')->label('Trade / Subcontractor')->maxLength(100),
                        Forms\Components\Select::make('assigned_to')->label('Assign To')
                            ->options(fn ($record) => $this->peopleOptions($record, 'assigned_to'))->searchable()->nullable(),
                        Forms\Components\DatePicker::make('due_date')->label('Due Date'),
                        Forms\Components\RichEditor::make('description')->label('Description')
                            ->toolbarButtons(['bold', 'italic', 'bulletList'])->columnSpanFull(),
                        Forms\Components\Select::make('cde_document_id')->label('Related Document')
                            ->options(fn () => $this->documentOptions())->searchable()->nullable()->placeholder('Select a document (optional)'),
                    ])->columns(2),
                ])
                ->action(function (array $data): void {
                    $data['company_id'] = $this->cid();
                    $data['cde_project_id'] = $this->pid();
                    $data['reported_by'] = auth()->id();
                    $data['status'] = 'open';
                    SnagItem::create($data);
                    Notification::make()->title('Snag reported')->success()->send();
                }),

            Action::make('logSocial')
                ->label('Log Social Record')->icon('heroicon-o-user-group')->color('primary')
                ->modalWidth('3xl')
                ->schema([
                    Section::make('Social Record Details')->schema([
                        Forms\Components\TextInput::make('record_number')->label('Record #')
                            ->default(fn () => \App\Support\RecordNumber::next(SocialRecord::class, 'record_number', 'SOC-', (int) $this->record->company_id, $this->pid(), 4))
                            ->required()->maxLength(50),
                        Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\Select::make('category')->options(SocialRecord::$categories)->required()->searchable(),
                        Forms\Components\Select::make('priority')->options(SocialRecord::$priorities)->required()->default('normal'),
                        Forms\Components\TextInput::make('affected_party')->label('Affected Party')->maxLength(255)
                            ->placeholder('e.g. Local community, Workers, Landowners'),
                        Forms\Components\TextInput::make('location')->maxLength(255),
                        Forms\Components\DatePicker::make('record_date')->required()->default(now()),
                        Forms\Components\Select::make('assigned_to')->label('Assign To')
                            ->options(fn ($record) => $this->peopleOptions($record, 'assigned_to'))->searchable()->nullable(),
                        Forms\Components\RichEditor::make('description')->label('Description')
                            ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList'])->columnSpanFull(),
                    ])->columns(2),
                ])
                ->action(function (array $data): void {
                    $data['company_id'] = $this->cid();
                    $data['cde_project_id'] = $this->pid();
                    $data['reported_by'] = auth()->id();
                    $data['status'] = 'open';
                    SocialRecord::create($data);
                    Notification::make()->title('Social record logged')->success()->send();
                }),

            Action::make('reportNcr')
                ->label('Report NCR')->icon('heroicon-o-document-text')->color('danger')
                ->visible(fn () => GovernanceUiHelper::canOnProject($this->record, 'report_ncr'))
                ->modalWidth('4xl')
                ->schema([
                    Section::make('Non-Conformance Report')->schema([
                        Forms\Components\TextInput::make('ncr_number')->label('NCR #')
                            ->default(fn () => \App\Support\RecordNumber::next(Ncr::class, 'ncr_number', 'NCR-', (int) $this->record->company_id, pad: 4))
                            ->required()->maxLength(50),
                        Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\Select::make('type')->options(Ncr::$types)->required()->searchable(),
                        Forms\Components\Select::make('severity')->options(Ncr::$severities)->required()->default('minor'),
                        Forms\Components\Select::make('assigned_to')->label('Assign To')
                            ->options(fn ($record) => $this->peopleOptions($record, 'assigned_to'))->searchable()->nullable(),
                        Forms\Components\DatePicker::make('due_date')->label('Due Date'),
                        Forms\Components\RichEditor::make('description')->label('Description')
                            ->toolbarButtons(['bold', 'italic', 'bulletList'])->columnSpanFull(),
                        Forms\Components\Select::make('cde_document_id')->label('Related Document')
                            ->options(fn () => $this->documentOptions())->searchable()->nullable()->placeholder('Select a document (optional)'),
                    ])->columns(2),
                ])
                ->action(function (array $data): void {
                    $data['company_id'] = $this->cid();
                    $data['cde_project_id'] = $this->pid();
                    $data['reported_by'] = auth()->id();
                    $data['status'] = 'open';
                    Ncr::create($data);
                    Notification::make()->title('NCR reported')->success()->send();
                }),

            ...$this->advancedHeaderActions(),
        ];
    }

    public function table(Table $table): Table
    {
        return $this->guardTable($this->moduleTable($table));
    }

    private function moduleTable(Table $table): Table
    {
        if ($this->activeTab === 'permits') {
            return $this->ptwTable($table->query(
                SafetyIncident::query()->where('cde_project_id', $this->pid())->where('is_ptw', true)->with(['ptwIssuer', 'ptwReceiver', 'openReview'])
            ));
        }
        if ($this->activeTab === 'risks') {
            return $this->riskTable($table->query(
                SheqRiskAssessment::query()->where('cde_project_id', $this->pid())->with(['owner', 'document'])
            ));
        }
        if ($this->activeTab === 'toolbox') {
            return $this->toolboxTable($table->query(
                ToolboxTalk::query()->where('cde_project_id', $this->pid())->with(['presenter'])
            ));
        }
        if ($this->activeTab === 'inspections') {
            return $this->inspectionTable($table->query(
                SafetyInspection::query()->where('cde_project_id', $this->pid())->with(['inspector', 'template.checklistItems', 'document', 'openReview'])
            ));
        }
        if ($this->activeTab === 'snags') {
            return $this->snagTable($table->query(
                SnagItem::query()->where('cde_project_id', $this->pid())->with(['reporter', 'assignee', 'document', 'openReview'])
            ));
        }
        if ($this->activeTab === 'social') {
            return $this->socialTable($table->query(
                SocialRecord::query()->where('cde_project_id', $this->pid())->with(['reporter', 'assignee', 'document', 'openReview'])
            ));
        }
        if ($this->activeTab === 'ncrs') {
            return $this->ncrTable($table->query(
                Ncr::query()->where('cde_project_id', $this->pid())->with(['reporter', 'assignee', 'document', 'openReview'])
            ));
        }

        return $this->incidentTable($table->query(
            SafetyIncident::query()->where('cde_project_id', $this->pid())->where('is_ptw', false)->with(['reporter', 'investigator', 'document', 'openReview'])
        ));
    }

    private function incidentTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('incident_number')->label('Incident #')->searchable()->sortable()->weight('bold')->toggleable()
                    ->icon('heroicon-o-exclamation-triangle')->copyable(),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40)->tooltip(fn (SafetyIncident $record) => $record->title)->toggleable(),
                Tables\Columns\TextColumn::make('type')->badge()->color('info')->toggleable()
                    ->formatStateUsing(fn ($state) => self::$types[$state] ?? $state),
                Tables\Columns\TextColumn::make('severity')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'fatal' => 'danger', 'critical' => 'danger', 'major' => 'warning', 'moderate' => 'info', default => 'gray'
                    })->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'closed' => 'gray', 'resolved' => 'success', 'investigating' => 'warning', 'reported' => 'info', default => 'gray'
                    })->sortable(),
                SignOffActions::column(),
                Tables\Columns\TextColumn::make('incident_date')->dateTime('M d, Y H:i')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('location')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('reporter.name')->label('Reported By')->toggleable(),
                Tables\Columns\TextColumn::make('investigator.name')->label('Investigator')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('document.document_number')->label('Document')->placeholder('—')->toggleable()
                    ->formatStateUsing(fn (SafetyIncident $r) => $r->document ? "{$r->document->document_number} — {$r->document->title}" : '—'),
            ])
            ->defaultSort('incident_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(SafetyIncident::$statuses)->multiple(),
                Tables\Filters\SelectFilter::make('severity')->options(self::$severities)->multiple(),
                Tables\Filters\SelectFilter::make('type')->options(self::$types)->multiple(),
                Tables\Filters\Filter::make('critical_only')->label('Critical/Fatal Only')
                    ->query(fn ($query) => $query->whereIn('severity', ['critical', 'fatal']))->toggle(),
                Tables\Filters\Filter::make('open_only')->label('Open Only')
                    ->query(fn ($query) => $query->whereIn('status', ['reported', 'investigating']))->toggle(),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    \Filament\Actions\Action::make('viewDetail')
                        ->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')
                        ->modalHeading(fn (SafetyIncident $record) => $record->incident_number.' — '.$record->title)
                        ->schema(fn (SafetyIncident $record) => [
                            Forms\Components\Placeholder::make('severity_display')->label('Severity')
                                ->content(fn () => (self::$severities[$record->severity] ?? $record->severity)),
                            Forms\Components\Placeholder::make('type_display')->label('Type')
                                ->content(fn () => (self::$types[$record->type] ?? $record->type)),
                            Forms\Components\Placeholder::make('status_display')->label('Status')
                                ->content(SafetyIncident::$statuses[$record->status] ?? $record->status),
                            Forms\Components\Placeholder::make('date_display')->label('Occurred')
                                ->content($record->incident_date?->format('M d, Y H:i') ?? '—'),
                            Forms\Components\Placeholder::make('location_display')->label('Location')
                                ->content($record->location ?: '—'),
                            Forms\Components\Placeholder::make('reported_by')->label('Reported By')
                                ->content($record->reporter?->name ?? '—'),
                            Forms\Components\Placeholder::make('desc')->label('Description')
                                ->content(fn () => new \Illuminate\Support\HtmlString($record->description ?: '<em>No description</em>'))
                                ->columnSpanFull(),
                            Forms\Components\Placeholder::make('root_cause_display')->label('Root Cause')
                                ->content($record->root_cause ?: '— Not yet determined')->columnSpanFull(),
                            Forms\Components\Placeholder::make('corrective_display')->label('Corrective Actions')
                                ->content($record->corrective_action ?: '— None recorded')->columnSpanFull(),
                            Forms\Components\Placeholder::make('preventive_display')->label('Preventive Actions')
                                ->content($record->preventive_action ?: '— None recorded')->columnSpanFull(),
                        ])
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close'),

                    \Filament\Actions\Action::make('investigate')
                        ->label('Investigate')->icon('heroicon-o-magnifying-glass')->color('warning')
                        ->visible(fn (SafetyIncident $record) => $record->status === 'reported')
                        ->schema([
                            Forms\Components\Select::make('investigated_by')->label('Investigator')
                                ->options(fn ($record) => $this->peopleOptions($record, 'investigated_by'))->searchable()->required()->default(auth()->id()),
                            Forms\Components\Textarea::make('root_cause')->label('Root Cause (Initial)')->rows(3),
                        ])
                        ->action(function (array $data, SafetyIncident $record): void {
                            $record->update(array_merge($data, ['status' => 'investigating']));
                            Notification::make()->title('Investigation started')->success()->send();
                        }),

                    \Filament\Actions\Action::make('resolve')
                        ->label('Resolve')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (SafetyIncident $record) => ! in_array($record->status, ['resolved', 'closed']))
                        ->schema([
                            Forms\Components\Textarea::make('root_cause')->label('Root Cause')->rows(3)->required(),
                            Forms\Components\Textarea::make('corrective_action')->label('Corrective Actions')->rows(3)->required(),
                        ])
                        ->fillForm(fn (SafetyIncident $record) => ['root_cause' => $record->root_cause, 'corrective_action' => $record->corrective_action])
                        ->action(function (array $data, SafetyIncident $record): void {
                            $record->update(array_merge($data, ['status' => 'resolved']));
                            Notification::make()->title('Incident resolved')->success()->send();
                        }),

                    \Filament\Actions\Action::make('close')
                        ->label('Close')->icon('heroicon-o-lock-closed')->color('gray')
                        ->visible(fn (SafetyIncident $record) => $record->status === 'resolved' && ! app(SheqSignOff::class)->followsWorkflow($record))
                        ->requiresConfirmation()->modalDescription('Mark as closed.')
                        ->action(function (SafetyIncident $record): void {
                            SignOffActions::run(function () use ($record) {
                                $record->update(['status' => 'closed']);

                                return ['Incident closed', null];
                            });
                        }),

                    \Filament\Actions\Action::make('preventiveAction')
                        ->label('Preventive Action')->icon('heroicon-o-shield-check')->color('info')
                        ->visible(fn (SafetyIncident $record) => in_array($record->status, ['resolved', 'closed']))
                        ->schema([
                            Forms\Components\Textarea::make('preventive_action')
                                ->label('Preventive Actions / Lessons Learned')->rows(4)->required(),
                        ])
                        ->fillForm(fn (SafetyIncident $record) => ['preventive_action' => $record->preventive_action])
                        ->action(function (array $data, SafetyIncident $record): void {
                            $record->update($data);
                            Notification::make()->title('Preventive actions recorded')->success()->send();
                        }),

                    SignOffActions::viewAction(),

                    \Filament\Actions\Action::make('edit')
                        ->icon('heroicon-o-pencil')->modalWidth('4xl')
                        ->visible(fn (SafetyIncident $record) => ! app(SheqSignOff::class)->inReview($record) && ! app(SheqSignOff::class)->isSignedOff($record))
                        ->schema($this->incidentFormSchema())
                        ->fillForm(fn (SafetyIncident $record) => $record->toArray())
                        ->action(function (array $data, SafetyIncident $record): void {
                            SignOffActions::run(function () use ($data, $record) {
                                $record->update($data);

                                return ['Incident updated', null];
                            });
                        }),

                    \Filament\Actions\Action::make('aiAnalyse')
                        ->label('AI Analyse')
                        ->icon('heroicon-o-sparkles')
                        ->color('warning')
                        ->modalHeading(fn (SafetyIncident $record) => '🤖 AI Analysis — '.$record->incident_number)
                        ->modalWidth('2xl')
                        ->action(function (SafetyIncident $record): void {
                            $ai = app(AiAssistantService::class);

                            if (! $ai->isAvailable()) {
                                Notification::make()
                                    ->title('AI not configured')
                                    ->body('Add GEMINI_API_KEY to your .env file.')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            $desc = strip_tags($record->description ?? $record->title);
                            $analysis = $ai->analyseSafetyIncident(
                                $record->title,
                                $desc,
                                $record->type ?? '',
                                $record->severity ?? ''
                            );

                            // Auto-fill root_cause and corrective_action if they're empty
                            $updates = [];
                            if (empty($record->root_cause) && ! empty($analysis['root_cause'])) {
                                $updates['root_cause'] = $analysis['root_cause'];
                            }
                            if (empty($record->corrective_action) && ! empty($analysis['corrective_actions'])) {
                                $updates['corrective_action'] = implode("\n• ", $analysis['corrective_actions']);
                            }
                            if (! empty($updates)) {
                                $record->update($updates);
                            }

                            $actions = ! empty($analysis['corrective_actions'])
                                ? implode("\n• ", $analysis['corrective_actions'])
                                : '—';
                            $tips = ! empty($analysis['prevention_tips'])
                                ? implode("\n• ", $analysis['prevention_tips'])
                                : '—';
                            $level = $analysis['risk_level'] ?? '—';
                            $reg = $analysis['regulatory_reference'] ?? '';

                            Notification::make()
                                ->title('AI Analysis Complete')
                                ->body(
                                    "**Root Cause:** {$analysis['root_cause']}\n\n".
                                    "**Risk Level:** {$level}".
                                    ($reg ? " | **Standard:** {$reg}" : '')."\n\n".
                                    "**Corrective Actions:**\n• {$actions}\n\n".
                                    "**Prevention Tips:**\n• {$tips}"
                                )
                                ->success()
                                ->persistent()
                                ->send();
                        }),

                    \Filament\Actions\Action::make('delete')
                        ->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (SafetyIncident $record) => $record->delete()),
                ]),
            ])
            ->toolbarActions([
                $this->exportCsvAction('safety_incidents', fn () => SafetyIncident::query()->where('cde_project_id', $this->pid())->with(['reporter', 'investigator']), [
                    'incident_number' => 'Incident #',
                    'title' => 'Title',
                    'type' => 'Type',
                    'severity' => 'Severity',
                    'status' => 'Status',
                    'incident_date' => 'Date',
                    'location' => 'Location',
                    'reporter.name' => 'Reported By',
                    'investigator.name' => 'Investigated By',
                    'created_at' => 'Created At',
                ]),
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('bulkStatus')->label('Update Status')->icon('heroicon-o-arrow-path')
                        ->schema([Forms\Components\Select::make('status')->options(SafetyIncident::$statuses)->required()])
                        ->action(function (array $data, $records): void {
                            foreach ($records as $r) {
                                $r->update($data);
                            }
                            Notification::make()->title($records->count().' incidents updated')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No Safety Incidents')
            ->emptyStateDescription('Report safety incidents to track workplace safety.')
            ->emptyStateIcon('heroicon-o-shield-check')
            ->striped()->paginated([10, 25, 50]);
    }

    /* ── Inspection Table ───────────────────────────── */
    private function inspectionTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('inspection_number')->label('#')->searchable()->sortable()->weight('bold')->copyable()->toggleable(),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40)->tooltip(fn (SafetyInspection $r) => $r->title)->toggleable(),
                Tables\Columns\TextColumn::make('type')->badge()->color('info')->toggleable()
                    ->formatStateUsing(fn ($state) => InspectionTemplate::$types[$state] ?? $state),
                Tables\Columns\TextColumn::make('status')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'completed' => 'success', 'in_progress' => 'warning', default => 'info'
                    })->sortable(),
                SignOffActions::column(),
                Tables\Columns\TextColumn::make('score')->label('Score')->placeholder('—')->sortable()->toggleable()
                    ->color(fn ($state) => $state >= 80 ? 'success' : ($state >= 50 ? 'warning' : 'danger')),
                Tables\Columns\TextColumn::make('scheduled_date')->dateTime('M d, Y')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('inspector.name')->label('Inspector')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('location')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('document.document_number')->label('Document')->placeholder('—')->toggleable()
                    ->formatStateUsing(fn (SafetyInspection $r) => $r->document ? "{$r->document->document_number} — {$r->document->title}" : '—'),
            ])
            ->defaultSort('scheduled_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(SafetyInspection::$statuses),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    $this->runChecklistAction(),

                    \Filament\Actions\Action::make('complete')
                        ->label('Complete')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (SafetyInspection $r) => $r->status !== 'completed')
                        ->schema([
                            Forms\Components\TextInput::make('score')->label('Score (0-100)')->numeric()->minValue(0)->maxValue(100)->required(),
                            Forms\Components\Textarea::make('notes')->label('Findings / Notes')->rows(4),
                        ])
                        ->fillForm(fn (SafetyInspection $r) => ['score' => $r->score, 'notes' => $r->notes])
                        ->action(function (array $data, SafetyInspection $record): void {
                            $record->update(array_merge($data, ['status' => 'completed', 'completed_date' => now()]));
                            Notification::make()->title('Inspection completed — Score: '.$data['score'])->success()->send();
                        }),

                    SignOffActions::viewAction(),

                    \Filament\Actions\Action::make('editInspection')
                        ->label('Edit')->icon('heroicon-o-pencil')->modalWidth('3xl')
                        ->visible(fn (SafetyInspection $r) => ! app(SheqSignOff::class)->inReview($r) && ! app(SheqSignOff::class)->isSignedOff($r))
                        ->schema([
                            Section::make('Inspection Details')->schema([
                                Forms\Components\TextInput::make('inspection_number')->label('#')->required(),
                                Forms\Components\TextInput::make('title')->required()->columnSpanFull(),
                                Forms\Components\Select::make('type')->options(InspectionTemplate::$types)->searchable(),
                                Forms\Components\Select::make('status')->options(SafetyInspection::$statuses)->required(),
                                Forms\Components\DateTimePicker::make('scheduled_date')->required(),
                                Forms\Components\Select::make('inspector_id')->label('Inspector')
                                    ->options(fn ($record) => $this->peopleOptions($record, 'inspector_id'))->searchable()
                                    ->helperText('Only people on this project.'),
                                Forms\Components\TextInput::make('location'),
                                Forms\Components\TextInput::make('score')->numeric()->minValue(0)->maxValue(100),
                                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
                            ])->columns(2),
                        ])
                        ->fillForm(fn (SafetyInspection $r) => $r->toArray())
                        ->action(function (array $data, SafetyInspection $record): void {
                            $record->update($data);
                            Notification::make()->title('Inspection updated')->success()->send();
                        }),

                    \Filament\Actions\Action::make('deleteInspection')
                        ->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (SafetyInspection $r) => $r->delete()),
                ]),
            ])
            ->toolbarActions([
                $this->exportCsvAction('inspections', fn () => SafetyInspection::query()->where('cde_project_id', $this->pid())->with(['inspector']), [
                    'inspection_number' => 'Inspection #',
                    'title' => 'Title',
                    'type' => 'Type',
                    'status' => 'Status',
                    'score' => 'Score',
                    'scheduled_date' => 'Scheduled Date',
                    'inspector.name' => 'Inspector',
                    'location' => 'Location',
                    'notes' => 'Notes',
                    'completed_date' => 'Completed',
                    'created_at' => 'Created At',
                ]),
            ])
            ->emptyStateHeading('No Inspections')
            ->emptyStateDescription('Use "Schedule Inspection" above to create one.')
            ->emptyStateIcon('heroicon-o-clipboard-document-check')
            ->striped()->paginated([10, 25, 50]);
    }

    /* ── Snag / Defect Table ────────────────────────── */
    private function snagTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('snag_number')->label('Snag #')->searchable()->sortable()->weight('bold')->copyable()->toggleable(),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40)->tooltip(fn (SnagItem $r) => $r->title)->toggleable(),
                Tables\Columns\TextColumn::make('category')->badge()->color('info')->toggleable()
                    ->formatStateUsing(fn ($state) => SnagItem::$categories[$state] ?? $state),
                Tables\Columns\TextColumn::make('severity')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'critical' => 'danger', 'major' => 'warning', default => 'gray'
                    })->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'open' => 'danger', 'in_progress' => 'info', 'resolved' => 'success', 'verified' => 'success', 'closed' => 'gray', default => 'gray'
                    })->sortable(),
                SignOffActions::column(),
                Tables\Columns\TextColumn::make('assignee.name')->label('Assigned To')->placeholder('—')->toggleable(),
                GovernanceUiHelper::handOffColumn()->toggleable(),
                GovernanceUiHelper::lockBadgeColumn()->toggleable(),
                Tables\Columns\TextColumn::make('due_date')->date('M d, Y')->sortable()->toggleable()
                    ->color(fn (SnagItem $r) => $r->due_date?->isPast() && ! in_array($r->status, ['resolved', 'verified', 'closed']) ? 'danger' : null)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('trade')->label('Trade')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('document.document_number')->label('Document')->placeholder('—')->toggleable()
                    ->formatStateUsing(fn (SnagItem $r) => $r->document ? "{$r->document->document_number} — {$r->document->title}" : '—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(SnagItem::$statuses)->multiple(),
                Tables\Filters\SelectFilter::make('severity')->options(SnagItem::$severities),
                Tables\Filters\SelectFilter::make('category')->options(SnagItem::$categories),
                Tables\Filters\Filter::make('overdue')->label('Overdue Only')
                    ->query(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('due_date', '<', now())->whereNotIn('status', ['resolved', 'verified', 'closed']))->toggle(),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    \Filament\Actions\Action::make('resolveSnag')
                        ->label('Resolve')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (SnagItem $r) => in_array($r->status, ['open', 'in_progress']))
                        ->requiresConfirmation()
                        ->action(function (SnagItem $record): void {
                            $record->update(['status' => 'resolved', 'resolved_at' => now()]);
                            Notification::make()->title('Snag resolved')->success()->send();
                        }),

                    \Filament\Actions\Action::make('verifySnag')
                        ->label('Verify')->icon('heroicon-o-check-badge')->color('success')
                        ->visible(fn (SnagItem $r) => $r->status === 'resolved' && ! app(SheqSignOff::class)->followsWorkflow($r))
                        ->requiresConfirmation()
                        ->action(function (SnagItem $record): void {
                            SignOffActions::run(function () use ($record) {
                                $record->update(['status' => 'verified']);

                                return ['Snag verified', null];
                            });
                        }),

                    SignOffActions::viewAction(),

                    \Filament\Actions\Action::make('editSnag')
                        ->label('Edit')->icon('heroicon-o-pencil')->modalWidth('3xl')
                        ->visible(fn (SnagItem $r) => ! app(SheqSignOff::class)->inReview($r) && ! app(SheqSignOff::class)->isSignedOff($r))
                        ->schema([
                            Section::make('Snag / Defect Details')->schema([
                                Forms\Components\TextInput::make('snag_number')->label('Snag #')->required(),
                                Forms\Components\TextInput::make('title')->required()->columnSpanFull(),
                                Forms\Components\Select::make('category')->options(SnagItem::$categories)->searchable(),
                                Forms\Components\Select::make('severity')->options(SnagItem::$severities)->required(),
                                Forms\Components\Select::make('status')->options(SnagItem::$statuses)->required(),
                                Forms\Components\TextInput::make('location'),
                                Forms\Components\TextInput::make('trade')->label('Trade / Subcontractor'),
                                Forms\Components\Select::make('assigned_to')->label('Assign To')
                                    ->options(fn ($record) => $this->peopleOptions($record, 'assigned_to'))->searchable()->nullable(),
                                Forms\Components\DatePicker::make('due_date'),
                                Forms\Components\RichEditor::make('description')
                                    ->toolbarButtons(['bold', 'italic', 'bulletList'])->columnSpanFull(),
                            ])->columns(2),
                        ])
                        ->fillForm(fn (SnagItem $r) => $r->toArray())
                        ->action(function (array $data, SnagItem $record): void {
                            $record->update($data);
                            Notification::make()->title('Snag updated')->success()->send();
                        }),

                    \Filament\Actions\Action::make('deleteSnag')
                        ->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (SnagItem $r) => $r->delete()),
                ]),
            ])
            ->toolbarActions([
                $this->exportCsvAction('snag_items', fn () => SnagItem::query()->where('cde_project_id', $this->pid())->with(['reporter', 'assignee']), [
                    'snag_number' => 'Snag #',
                    'title' => 'Title',
                    'category' => 'Category',
                    'severity' => 'Severity',
                    'status' => 'Status',
                    'location' => 'Location',
                    'reporter.name' => 'Reported By',
                    'assignee.name' => 'Assigned To',
                    'due_date' => 'Due Date',
                    'resolved_at' => 'Resolved At',
                    'created_at' => 'Created At',
                ]),
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('bulkResolve')->label('Resolve')->icon('heroicon-o-check-circle')->color('success')
                        ->requiresConfirmation()
                        ->action(function ($records): void {
                            foreach ($records as $r) {
                                $r->update(['status' => 'resolved', 'resolved_at' => now()]);
                            }
                            Notification::make()->title($records->count().' snags resolved')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No Snag Items')
            ->emptyStateDescription('Use "Report Snag" above to log defects.')
            ->emptyStateIcon('heroicon-o-bug-ant')
            ->striped()->paginated([10, 25, 50]);
    }

    /* ── Social Table ─────────────────────────────── */
    private function socialTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('record_number')->label('#')->searchable()->sortable()->weight('bold')->copyable()->toggleable(),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40)->tooltip(fn (SocialRecord $r) => $r->title)->toggleable(),
                Tables\Columns\TextColumn::make('category')->badge()->color('info')->toggleable()
                    ->formatStateUsing(fn ($state) => SocialRecord::$categories[$state] ?? $state),
                Tables\Columns\TextColumn::make('priority')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'urgent' => 'danger', 'high' => 'warning', 'normal' => 'info', default => 'gray'
                    })->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'open' => 'danger', 'in_progress' => 'warning', 'resolved' => 'success', 'closed' => 'gray', default => 'gray'
                    })->sortable(),
                SignOffActions::column(),
                Tables\Columns\TextColumn::make('affected_party')->label('Affected Party')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('record_date')->date('M d, Y')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('assignee.name')->label('Assigned To')->placeholder('—')->toggleable(),
                GovernanceUiHelper::handOffColumn()->toggleable(),
                GovernanceUiHelper::lockBadgeColumn()->toggleable(),
                Tables\Columns\TextColumn::make('reporter.name')->label('Reported By')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('document.document_number')->label('Document')->placeholder('—')->toggleable()
                    ->formatStateUsing(fn (SocialRecord $r) => $r->document ? "{$r->document->document_number} — {$r->document->title}" : '—'),
            ])
            ->defaultSort('record_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('category')->options(SocialRecord::$categories)->multiple(),
                Tables\Filters\SelectFilter::make('status')->options(SocialRecord::$statuses)->multiple(),
                Tables\Filters\SelectFilter::make('priority')->options(SocialRecord::$priorities),
                Tables\Filters\Filter::make('open_only')->label('Open Only')
                    ->query(fn ($query) => $query->whereIn('status', ['open', 'in_progress']))->toggle(),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    \Filament\Actions\Action::make('viewSocialDetail')
                        ->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')
                        ->modalHeading(fn (SocialRecord $r) => $r->record_number.' — '.$r->title)
                        ->schema(fn (SocialRecord $r) => [
                            Forms\Components\Placeholder::make('cat')->label('Category')
                                ->content(SocialRecord::$categories[$r->category] ?? $r->category),
                            Forms\Components\Placeholder::make('pri')->label('Priority')
                                ->content(SocialRecord::$priorities[$r->priority] ?? $r->priority),
                            Forms\Components\Placeholder::make('sta')->label('Status')
                                ->content(SocialRecord::$statuses[$r->status] ?? $r->status),
                            Forms\Components\Placeholder::make('party')->label('Affected Party')
                                ->content($r->affected_party ?: '—'),
                            Forms\Components\Placeholder::make('loc')->label('Location')
                                ->content($r->location ?: '—'),
                            Forms\Components\Placeholder::make('dt')->label('Date')
                                ->content($r->record_date?->format('M d, Y') ?? '—'),
                            Forms\Components\Placeholder::make('desc')->label('Description')
                                ->content(fn () => new \Illuminate\Support\HtmlString($r->description ?: '<em>No description</em>'))
                                ->columnSpanFull(),
                            Forms\Components\Placeholder::make('res_notes')->label('Resolution Notes')
                                ->content($r->resolution_notes ?: '— Not yet resolved')->columnSpanFull(),
                            Forms\Components\Placeholder::make('follow_up')->label('Follow-up Actions')
                                ->content($r->follow_up_actions ?: '— None recorded')->columnSpanFull(),
                        ])
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close'),

                    \Filament\Actions\Action::make('resolveSocial')
                        ->label('Resolve')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (SocialRecord $r) => in_array($r->status, ['open', 'in_progress']))
                        ->schema([
                            Forms\Components\Textarea::make('resolution_notes')->label('Resolution Notes')->rows(3)->required(),
                            Forms\Components\Textarea::make('follow_up_actions')->label('Follow-up Actions')->rows(3),
                        ])
                        ->fillForm(fn (SocialRecord $r) => ['resolution_notes' => $r->resolution_notes, 'follow_up_actions' => $r->follow_up_actions])
                        ->action(function (array $data, SocialRecord $record): void {
                            $record->update(array_merge($data, ['status' => 'resolved', 'resolution_date' => now()]));
                            Notification::make()->title('Social record resolved')->success()->send();
                        }),

                    SignOffActions::viewAction(),

                    \Filament\Actions\Action::make('editSocial')
                        ->label('Edit')->icon('heroicon-o-pencil')->modalWidth('3xl')
                        ->visible(fn (SocialRecord $r) => ! app(SheqSignOff::class)->inReview($r) && ! app(SheqSignOff::class)->isSignedOff($r))
                        ->schema([
                            Section::make('Social Record Details')->schema([
                                Forms\Components\TextInput::make('record_number')->label('#')->required(),
                                Forms\Components\TextInput::make('title')->required()->columnSpanFull(),
                                Forms\Components\Select::make('category')->options(SocialRecord::$categories)->required()->searchable(),
                                Forms\Components\Select::make('priority')->options(SocialRecord::$priorities)->required(),
                                Forms\Components\Select::make('status')->options(SocialRecord::$statuses)->required(),
                                Forms\Components\TextInput::make('affected_party')->label('Affected Party'),
                                Forms\Components\TextInput::make('location'),
                                Forms\Components\DatePicker::make('record_date'),
                                Forms\Components\Select::make('assigned_to')->label('Assign To')
                                    ->options(fn ($record) => $this->peopleOptions($record, 'assigned_to'))->searchable()->nullable(),
                                Forms\Components\RichEditor::make('description')
                                    ->toolbarButtons(['bold', 'italic', 'bulletList'])->columnSpanFull(),
                                Forms\Components\Textarea::make('resolution_notes')->label('Resolution Notes')->rows(2)->columnSpanFull(),
                                Forms\Components\Textarea::make('follow_up_actions')->label('Follow-up Actions')->rows(2)->columnSpanFull(),
                            ])->columns(2),
                        ])
                        ->fillForm(fn (SocialRecord $r) => $r->toArray())
                        ->action(function (array $data, SocialRecord $record): void {
                            $record->update($data);
                            Notification::make()->title('Social record updated')->success()->send();
                        }),

                    \Filament\Actions\Action::make('deleteSocial')
                        ->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (SocialRecord $r) => $r->delete()),
                ]),
            ])
            ->toolbarActions([
                $this->exportCsvAction('social_records', fn () => SocialRecord::query()->where('cde_project_id', $this->pid())->with(['reporter', 'assignee']), [
                    'record_number' => 'Record #',
                    'title' => 'Title',
                    'category' => 'Category',
                    'priority' => 'Priority',
                    'status' => 'Status',
                    'affected_party' => 'Affected Party',
                    'location' => 'Location',
                    'record_date' => 'Date',
                    'reporter.name' => 'Reported By',
                    'assignee.name' => 'Assigned To',
                    'resolution_date' => 'Resolved',
                    'created_at' => 'Created At',
                ]),
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('bulkResolveSocial')->label('Resolve')->icon('heroicon-o-check-circle')->color('success')
                        ->requiresConfirmation()
                        ->action(function ($records): void {
                            foreach ($records as $r) {
                                $r->update(['status' => 'resolved', 'resolution_date' => now()]);
                            }
                            Notification::make()->title($records->count().' records resolved')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No Social Records')
            ->emptyStateDescription('Use "Log Social Record" above to track community and social matters.')
            ->emptyStateIcon('heroicon-o-user-group')
            ->striped()->paginated([10, 25, 50]);
    }

    private function ncrTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ncr_number')->label('#')->searchable()->sortable()->weight('bold')->copyable()->toggleable(),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40)->tooltip(fn (Ncr $r) => $r->title)->toggleable(),
                Tables\Columns\TextColumn::make('type')->badge()->color('info')->toggleable()
                    ->formatStateUsing(fn ($state) => Ncr::$types[$state] ?? $state),
                Tables\Columns\TextColumn::make('severity')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'critical' => 'danger', 'major' => 'warning', 'minor' => 'info', default => 'gray'
                    })->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->toggleable()
                    ->color(fn (string $state) => match ($state) {
                        'open' => 'danger',
                        'investigating' => 'warning',
                        'corrective_action' => 'info',
                        'verified' => 'success',
                        'closed' => 'gray',
                        default => 'gray'
                    })->sortable(),
                SignOffActions::column(),
                Tables\Columns\TextColumn::make('document.document_number')->label('Document')->placeholder('—')->toggleable()
                    ->formatStateUsing(fn (Ncr $r) => $r->document ? "{$r->document->document_number} — {$r->document->title}" : '—'),
                Tables\Columns\TextColumn::make('due_date')->date('M d, Y')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('assignee.name')->label('Assigned To')->placeholder('—')->toggleable(),
                GovernanceUiHelper::handOffColumn()->toggleable(),
                GovernanceUiHelper::lockBadgeColumn()->toggleable(),
                Tables\Columns\TextColumn::make('reporter.name')->label('Reported By')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(Ncr::$types)->multiple(),
                Tables\Filters\SelectFilter::make('severity')->options(Ncr::$severities)->multiple(),
                Tables\Filters\SelectFilter::make('status')->options(Ncr::$statuses)->multiple(),
                Tables\Filters\Filter::make('open_only')->label('Active Only')
                    ->query(fn ($query) => $query->whereIn('status', ['open', 'investigating', 'corrective_action']))->toggle(),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    \Filament\Actions\Action::make('viewNcrDetail')
                        ->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')
                        ->modalHeading(fn (Ncr $r) => $r->ncr_number.' — '.$r->title)
                        ->schema(fn (Ncr $r) => [
                            Forms\Components\Placeholder::make('type_display')->label('Type')
                                ->content(Ncr::$types[$r->type] ?? $r->type),
                            Forms\Components\Placeholder::make('severity_display')->label('Severity')
                                ->content(Ncr::$severities[$r->severity] ?? $r->severity),
                            Forms\Components\Placeholder::make('status_display')->label('Status')
                                ->content(Ncr::$statuses[$r->status] ?? $r->status),
                            Forms\Components\Placeholder::make('due_display')->label('Due Date')
                                ->content($r->due_date?->format('M d, Y') ?? '—'),
                            Forms\Components\Placeholder::make('reported_by')->label('Reported By')
                                ->content($r->reporter?->name ?? '—'),
                            Forms\Components\Placeholder::make('assigned_to')->label('Assigned To')
                                ->content($r->assignee?->name ?? '—'),
                            Forms\Components\Placeholder::make('desc')->label('Description')
                                ->content(fn () => new \Illuminate\Support\HtmlString($r->description ?: '<em>No description</em>'))
                                ->columnSpanFull(),
                            Forms\Components\Placeholder::make('root_cause_display')->label('Root Cause')
                                ->content($r->root_cause ?: '— Not yet determined')->columnSpanFull(),
                            Forms\Components\Placeholder::make('corrective_display')->label('Corrective Action')
                                ->content($r->corrective_action ?: '— Not yet proposed')->columnSpanFull(),
                            Forms\Components\Placeholder::make('preventive_display')->label('Preventive Action')
                                ->content($r->preventive_action ?: '— None recorded')->columnSpanFull(),
                            Forms\Components\Placeholder::make('verification_notes_display')->label('Verification Notes')
                                ->content($r->verification_notes ?: '— Not yet verified')->columnSpanFull(),
                            Forms\Components\Placeholder::make('closure_notes_display')->label('Closure Notes')
                                ->content($r->closure_notes ?: '— Not yet closed')->columnSpanFull(),
                            Forms\Components\Placeholder::make('verified_at_display')->label('Verified At')
                                ->content($r->verified_at?->format('M d, Y H:i') ?? '—'),
                            Forms\Components\Placeholder::make('closed_at_display')->label('Closed At')
                                ->content($r->closed_at?->format('M d, Y H:i') ?? '—'),
                        ])
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close'),

                    \Filament\Actions\Action::make('investigateNcr')
                        ->label('Investigate')->icon('heroicon-o-magnifying-glass')->color('warning')
                        ->visible(fn (Ncr $r) => ! $r->isLocked() && $r->status === 'open' && GovernanceUiHelper::canOnProject($this->record, 'action_ncr'))
                        ->schema([
                            Forms\Components\Textarea::make('root_cause')->label('Root Cause')->rows(3)->required(),
                            Forms\Components\Select::make('assigned_to')->label('Assign Investigator')
                                ->options(fn ($record) => $this->peopleOptions($record, 'assigned_to'))->searchable()->nullable(),
                        ])
                        ->action(function (array $data, Ncr $record): void {
                            $record->update(array_merge($data, ['status' => 'investigating']));
                            Notification::make()->title('NCR investigation started')->success()->send();
                        }),

                    \Filament\Actions\Action::make('proposeCorrectiveAction')
                        ->label('Propose CAPA')->icon('heroicon-o-wrench')->color('info')
                        ->visible(fn (Ncr $r) => ! $r->isLocked() && $r->status === 'investigating' && GovernanceUiHelper::canOnProject($this->record, 'action_ncr'))
                        ->schema([
                            Forms\Components\Textarea::make('corrective_action')->label('Corrective Action')->rows(3)->required(),
                            Forms\Components\Textarea::make('preventive_action')->label('Preventive Action')->rows(3),
                        ])
                        ->fillForm(fn (Ncr $r) => ['corrective_action' => $r->corrective_action, 'preventive_action' => $r->preventive_action])
                        ->action(function (array $data, Ncr $record): void {
                            $record->update(array_merge($data, ['status' => 'corrective_action']));
                            Notification::make()->title('Corrective action proposed')->success()->send();
                        }),

                    \Filament\Actions\Action::make('verifyNcr')
                        ->label('Verify')->icon('heroicon-o-check-badge')->color('success')
                        ->visible(fn (Ncr $r) => ! $r->isLocked() && $r->status === 'corrective_action' && ! app(SheqSignOff::class)->followsWorkflow($r) && GovernanceUiHelper::canOnProject($this->record, 'verify_ncr'))
                        ->schema([
                            Forms\Components\Textarea::make('verification_notes')->label('Verification Notes')->rows(3)->required(),
                        ])
                        ->action(function (array $data, Ncr $record): void {
                            SignOffActions::run(function () use ($data, $record) {
                                $record->update(array_merge($data, ['status' => 'verified', 'verified_by' => auth()->id(), 'verified_at' => now()]));

                                return ['NCR verified', null];
                            });
                        }),

                    \Filament\Actions\Action::make('closeNcr')
                        ->label('Close')->icon('heroicon-o-lock-closed')->color('gray')
                        ->visible(fn (Ncr $r) => ! $r->isLocked() && $r->status === 'verified' && ! app(SheqSignOff::class)->followsWorkflow($r) && GovernanceUiHelper::canOnProject($this->record, 'verify_ncr'))
                        ->schema([
                            Forms\Components\Textarea::make('closure_notes')->label('Closure Notes')->rows(3)->required(),
                        ])
                        ->action(function (array $data, Ncr $record): void {
                            SignOffActions::run(function () use ($data, $record) {
                                \Illuminate\Support\Facades\DB::transaction(function () use ($data, $record): void {
                                    $record->update(array_merge($data, ['status' => 'closed', 'closed_at' => now()]));
                                    $record->approveLinkedDocument(auth()->user());
                                });

                                return ['NCR closed', null];
                            });
                        }),

                    \Filament\Actions\Action::make('reopenNcr')
                        ->label('Reopen')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                        ->visible(fn (Ncr $r) => ! $r->isLocked() && $r->status === 'verified' && ! app(SheqSignOff::class)->followsWorkflow($r) && GovernanceUiHelper::canOnProject($this->record, 'verify_ncr'))
                        ->requiresConfirmation()
                        ->action(function (Ncr $record): void {
                            $record->transitionTo('corrective_action');
                            $record->update(['verified_at' => null, 'closed_at' => null]);
                            Notification::make()->title('NCR reopened')->success()->send();
                        }),

                    SignOffActions::viewAction(),

                    GovernanceUiHelper::reviseAction($this->record),
                    GovernanceUiHelper::revisionHistoryAction(),

                    \Filament\Actions\Action::make('editNcr')
                        ->label('Edit')->icon('heroicon-o-pencil')->modalWidth('3xl')
                        // Verified means checked as it stands: reopen it to change it.
                        ->visible(fn (Ncr $r) => ! $r->isLocked() && ! app(SheqSignOff::class)->inReview($r) && ! in_array($r->status, ['verified', 'closed']) && GovernanceUiHelper::canOnProject($this->record, 'action_ncr'))
                        ->schema([
                            Section::make('NCR Details')->schema([
                                Forms\Components\TextInput::make('ncr_number')->label('#')->required(),
                                Forms\Components\TextInput::make('title')->required()->columnSpanFull(),
                                Forms\Components\Select::make('type')->options(Ncr::$types)->required()->searchable(),
                                Forms\Components\Select::make('severity')->options(Ncr::$severities)->required(),
                                Forms\Components\Select::make('status')->options(fn ($record) => $this->statusChoices(Ncr::$statuses, ['verified', 'closed'], 'verify_ncr', $record instanceof Ncr ? $record->status : null))->required(),
                                Forms\Components\Select::make('assigned_to')->label('Assign To')
                                    ->options(fn ($record) => $this->peopleOptions($record, 'assigned_to'))->searchable()->nullable(),
                                Forms\Components\DatePicker::make('due_date'),
                                Forms\Components\Select::make('cde_document_id')->label('Related Document')
                                    ->options(fn () => $this->documentOptions())->searchable()->nullable(),
                                Forms\Components\RichEditor::make('description')
                                    ->toolbarButtons(['bold', 'italic', 'bulletList'])->columnSpanFull(),
                                Forms\Components\Textarea::make('root_cause')->label('Root Cause')->rows(2)->columnSpanFull(),
                                Forms\Components\Textarea::make('corrective_action')->label('Corrective Action')->rows(2)->columnSpanFull(),
                                Forms\Components\Textarea::make('preventive_action')->label('Preventive Action')->rows(2)->columnSpanFull(),
                                Forms\Components\Textarea::make('verification_notes')->label('Verification Notes')->rows(2)->columnSpanFull(),
                                Forms\Components\Textarea::make('closure_notes')->label('Closure Notes')->rows(2)->columnSpanFull(),
                            ])->columns(2),
                        ])
                        ->fillForm(fn (Ncr $r) => $r->toArray())
                        ->action(function (array $data, Ncr $record): void {
                            $record->update($data);
                            Notification::make()->title('NCR updated')->success()->send();
                        }),

                    \Filament\Actions\Action::make('deleteNcr')
                        ->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (Ncr $r) => $r->delete()),
                ]),
            ])
            ->toolbarActions([
                $this->exportCsvAction('ncrs', fn () => Ncr::query()->where('cde_project_id', $this->pid())->with(['reporter', 'assignee', 'document']), [
                    'ncr_number' => 'NCR #',
                    'title' => 'Title',
                    'type' => 'Type',
                    'severity' => 'Severity',
                    'status' => 'Status',
                    'document.document_number' => 'Document',
                    'due_date' => 'Due Date',
                    'reporter.name' => 'Reported By',
                    'assignee.name' => 'Assigned To',
                    'verified_at' => 'Verified At',
                    'closed_at' => 'Closed At',
                    'created_at' => 'Created At',
                ]),
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('bulkCloseNcr')->label('Close')->icon('heroicon-o-lock-closed')->color('gray')
                        ->requiresConfirmation()
                        ->action(function ($records): void {
                            foreach ($records as $r) {
                                if ($r->status === 'verified') {
                                    $r->update(['status' => 'closed', 'closed_at' => now()]);
                                    $r->approveLinkedDocument(auth()->user());
                                }
                            }
                            Notification::make()->title('Selected NCRs closed')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    \Filament\Actions\DeleteBulkAction::make('bulkDeleteNcr'),
                ]),
            ])
            ->emptyStateHeading('No NCRs')
            ->emptyStateDescription('Use "Report NCR" above to log non-conformances.')
            ->emptyStateIcon('heroicon-o-document-text')
            ->striped()->paginated([10, 25, 50]);
    }
}
