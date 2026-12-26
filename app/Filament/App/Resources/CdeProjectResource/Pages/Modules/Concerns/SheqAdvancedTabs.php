<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages\Modules\Concerns;

use App\Filament\App\Support\SignOffActions;
use App\Models\InspectionTemplate;
use App\Models\Ncr;
use App\Models\SafetyIncident;
use App\Models\SafetyInspection;
use App\Models\SheqRiskAssessment;
use App\Models\SnagItem;
use App\Models\ToolboxTalk;
use App\Services\Sheq\SheqMetrics;
use App\Services\Sheq\SheqSignOff;
use App\Support\RecordNumber;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Advanced SHEQ tabs & actions:
 *  - Permits to Work (PTW) live register
 *  - Risk Register & JSA (likelihood × severity matrix)
 *  - Toolbox Talks & Inductions
 *  - Interactive Inspection Checklist runner & template builder (with auto Snag / NCR)
 *  - ISO 45001 / 14001 / 9001 safety metrics helper
 */
trait SheqAdvancedTabs
{
    public function getIsoMetrics(): array
    {
        return app(SheqMetrics::class)->forProject($this->record);
    }

    /** @return array<int, Action> */
    protected function advancedHeaderActions(): array
    {
        return [
            Action::make('issuePermit')
                ->label('Issue Permit')->icon('heroicon-o-key')->color('warning')
                ->modalWidth('3xl')
                ->schema([
                    Section::make('Permit to Work (PTW)')->schema([
                        Forms\Components\TextInput::make('ptw_number')->label('Permit #')
                            ->default(fn () => RecordNumber::next(SafetyIncident::class, 'ptw_number', 'PTW-', $this->cid(), $this->pid(), 4))
                            ->required()->maxLength(50),
                        Forms\Components\Select::make('ptw_type')->label('Permit Type')
                            ->options(SafetyIncident::$ptwTypes)->required()->searchable(),
                        Forms\Components\TextInput::make('title')->label('Activity / Work Description')
                            ->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\TextInput::make('location')->maxLength(255),
                        Forms\Components\TextInput::make('isolation_method')->label('Isolation Method')
                            ->placeholder('e.g. LOTO, circuit breaker'),
                        Forms\Components\Select::make('ptw_issuer_id')->label('Permit Issuer')
                            ->options(fn () => $this->peopleOptions(null, 'ptw_issuer_id'))->searchable()->default(auth()->id())->required(),
                        Forms\Components\Select::make('ptw_receiver_id')->label('Permit Receiver')
                            ->options(fn () => $this->peopleOptions(null, 'ptw_receiver_id'))->searchable()->required(),
                        Forms\Components\DateTimePicker::make('ptw_valid_from')->label('Valid From')->required()->default(now()),
                        Forms\Components\DateTimePicker::make('ptw_valid_until')->label('Valid Until')->required()->default(now()->addHours(8)),
                        Forms\Components\Textarea::make('isolation_points')->label('Isolation Points')->rows(2)->columnSpanFull(),
                        Forms\Components\Textarea::make('ptw_conditions')->label('Special Conditions')->rows(2)->columnSpanFull(),
                        Forms\Components\Textarea::make('ppe_requirements')->label('PPE Requirements')->rows(2)->columnSpanFull(),
                    ])->columns(2),
                ])
                ->action(function (array $data): void {
                    SafetyIncident::create([
                        ...$data,
                        'company_id' => $this->cid(),
                        'cde_project_id' => $this->pid(),
                        'incident_number' => $data['ptw_number'],
                        'type' => 'other',
                        'severity' => 'low',
                        'status' => 'reported',
                        'incident_date' => $data['ptw_valid_from'],
                        'reported_by' => auth()->id(),
                        'is_ptw' => true,
                        'ptw_status' => 'active',
                    ]);
                    Notification::make()->title('Permit to Work issued')->success()->send();
                }),

            Action::make('createTemplate')
                ->label('New Checklist Template')->icon('heroicon-o-list-bullet')->color('gray')
                ->modalWidth('3xl')
                ->schema([
                    Section::make('Checklist Template')->schema([
                        Forms\Components\TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
                        Forms\Components\Select::make('type')->options(InspectionTemplate::$types)->required()->default('safety'),
                        Forms\Components\Textarea::make('description')->rows(2)->columnSpanFull(),
                    ])->columns(3),
                    Section::make('Checklist Items')->schema([
                        Forms\Components\Repeater::make('items')
                            ->hiddenLabel()
                            ->schema([
                                Forms\Components\TextInput::make('item')->label('Check Item')->required()->maxLength(255)->columnSpan(6),
                                Forms\Components\TextInput::make('category')->label('Category')->placeholder('e.g. PPE, Access')->maxLength(80)->columnSpan(4),
                                Forms\Components\Toggle::make('is_required')->label('Required')->default(true)->inline(false)->columnSpan(2),
                            ])
                            ->columns(12)
                            ->minItems(1)
                            ->defaultItems(3)
                            ->addActionLabel('Add item')
                            ->columnSpanFull(),
                    ]),
                ])
                ->action(function (array $data): void {
                    $template = InspectionTemplate::create([
                        'company_id' => $this->cid(),
                        'name' => $data['name'],
                        'type' => $data['type'],
                        'description' => $data['description'] ?? null,
                        'is_active' => true,
                    ]);
                    foreach (array_values($data['items'] ?? []) as $i => $row) {
                        $template->checklistItems()->create([
                            'item' => $row['item'],
                            'category' => $row['category'] ?? null,
                            'is_required' => (bool) ($row['is_required'] ?? true),
                            'sort_order' => $i + 1,
                        ]);
                    }
                    Notification::make()->title('Checklist template saved')->success()->send();
                }),

            Action::make('logRisk')
                ->label('Add Risk / JSA')->icon('heroicon-o-shield-exclamation')->color('danger')
                ->modalWidth('4xl')
                ->schema($this->riskFormSchema(true))
                ->action(function (array $data): void {
                    SheqRiskAssessment::create([
                        ...$data,
                        'company_id' => $this->cid(),
                        'cde_project_id' => $this->pid(),
                        'created_by' => auth()->id(),
                    ]);
                    Notification::make()->title('Risk assessment added')->success()->send();
                }),

            Action::make('aiDraftJsa')
                ->label('AI Draft JSA')->icon('heroicon-o-sparkles')->color('gray')
                ->modalWidth('xl')
                ->modalHeading('Draft Risk Assessment / JSA with AI')
                ->modalDescription('Creates an Open draft risk assessment for your review before approving or closing.')
                ->schema([
                    Forms\Components\TextInput::make('activity')->label('Work Activity')->placeholder('e.g. Deep trench excavation next to road')->required()->maxLength(255),
                    Forms\Components\Select::make('category')->options(SheqRiskAssessment::$categories)->required()->default('safety'),
                ])
                ->action(function (array $data): void {
                    try {
                        $draft = app(\App\Services\Ai\AiModuleHelpers::class)->draftJsa(auth()->user(), $data['activity'], $data['category']);
                        SheqRiskAssessment::create([
                            'company_id' => $this->cid(),
                            'cde_project_id' => $this->pid(),
                            'risk_number' => RecordNumber::next(SheqRiskAssessment::class, 'risk_number', 'RSK-', $this->cid(), $this->pid(), 4),
                            'title' => $data['activity'],
                            'activity' => $data['activity'],
                            'category' => $data['category'],
                            'hazard' => $draft['hazard'] ?: 'Review and specify hazard.',
                            'controls' => $draft['controls'],
                            'ppe_required' => $draft['ppe_required'],
                            'likelihood' => $draft['likelihood'],
                            'severity' => $draft['severity'],
                            'residual_likelihood' => $draft['residual_likelihood'],
                            'residual_severity' => $draft['residual_severity'],
                            'status' => 'under_review',
                            'created_by' => auth()->id(),
                        ]);
                        Notification::make()->title('AI JSA draft created (Under Review)')->success()->send();
                    } catch (\App\Services\Ai\AiUnavailable $e) {
                        Notification::make()->title('AI unavailable')->body($e->getMessage())->warning()->send();
                    }
                }),

            Action::make('logToolbox')
                ->label('Log Toolbox Talk')->icon('heroicon-o-megaphone')->color('info')
                ->modalWidth('3xl')
                ->schema($this->toolboxFormSchema())
                ->action(function (array $data): void {
                    $attendees = array_values(array_filter(array_map('trim', $data['attendees'] ?? [])));
                    ToolboxTalk::create([
                        ...$data,
                        'company_id' => $this->cid(),
                        'cde_project_id' => $this->pid(),
                        'attendees' => $attendees,
                        'attendee_count' => $attendees ? count($attendees) : (int) ($data['attendee_count'] ?? 0),
                    ]);
                    Notification::make()->title('Toolbox talk logged')->success()->send();
                }),

            Action::make('safetyPack')
                ->label('Safety Pack PDF')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('projects.sheq-report', $this->record))
                ->openUrlInNewTab(),
        ];
    }

    /** Action on SafetyInspection to run its linked checklist template interactively. */
    protected function runChecklistAction(): Action
    {
        return Action::make('runChecklist')
            ->label('Run Checklist')->icon('heroicon-o-clipboard-document-list')->color('primary')
            ->modalWidth('4xl')
            ->modalHeading(fn (SafetyInspection $r) => 'Checklist — '.$r->title)
            ->visible(fn (SafetyInspection $r) => $r->status !== 'completed' && ! app(SheqSignOff::class)->inReview($r) && $r->inspection_template_id !== null)
            ->schema(function (SafetyInspection $r): array {
                $items = $r->template?->checklistItems ?? collect();
                if ($items->isEmpty()) {
                    return [Forms\Components\Placeholder::make('empty')->content('This template has no checklist items yet.')];
                }

                $fields = [];
                foreach ($items as $item) {
                    $fields[] = Section::make($item->item)
                        ->description($item->category ?: null)
                        ->schema([
                            Forms\Components\Radio::make("results.{$item->id}.status")
                                ->hiddenLabel()
                                ->options(['pass' => 'Pass', 'fail' => 'Fail', 'na' => 'N/A'])
                                ->inline()
                                ->default('pass')
                                ->required()
                                ->columnSpan(4),
                            Forms\Components\TextInput::make("results.{$item->id}.note")
                                ->hiddenLabel()
                                ->placeholder('Notes / evidence')
                                ->columnSpan(8),
                        ])->columns(12)->compact();
                }

                $fields[] = Forms\Components\Select::make('on_fail')
                    ->label('For failed items')
                    ->options([
                        'none' => 'Just record in findings',
                        'snag' => 'Automatically raise a Snag for each failed item',
                        'ncr' => 'Automatically raise an NCR for each failed item',
                    ])
                    ->default('snag');
                $fields[] = Forms\Components\Textarea::make('notes')->label('Overall Summary')->rows(2);

                return $fields;
            })
            ->action(function (array $data, SafetyInspection $record): void {
                $items = $record->template?->checklistItems ?? collect();
                $findings = [];
                $passed = 0;
                $graded = 0;
                $failedItems = [];

                foreach ($items as $item) {
                    $res = $data['results'][$item->id] ?? ['status' => 'na', 'note' => null];
                    $status = $res['status'] ?? 'na';
                    if ($status === 'pass') {
                        $passed++;
                        $graded++;
                    } elseif ($status === 'fail') {
                        $graded++;
                        $failedItems[] = ['item' => $item, 'note' => $res['note'] ?? null];
                    }
                    $findings[] = [
                        'item_id' => $item->id,
                        'item' => $item->item,
                        'category' => $item->category,
                        'status' => $status,
                        'note' => $res['note'] ?? null,
                    ];
                }

                $score = $graded > 0 ? (int) round(($passed / $graded) * 100) : 100;

                SignOffActions::run(function () use ($record, $score, $findings, $data) {
                    $record->update([
                        'findings' => $findings,
                        'score' => $score,
                        'notes' => $data['notes'] ?? $record->notes,
                        'status' => 'completed',
                        'completed_date' => now(),
                    ]);

                    return null;
                });

                $created = 0;
                $onFail = $data['on_fail'] ?? 'none';
                foreach ($failedItems as $fail) {
                    $title = "Failed check: {$fail['item']->item}";
                    $desc = trim("Raised from inspection {$record->inspection_number} ({$record->title}).\n".($fail['note'] ?? ''));
                    if ($onFail === 'snag') {
                        SnagItem::create([
                            'company_id' => $this->cid(), 'cde_project_id' => $this->pid(),
                            'snag_number' => RecordNumber::next(SnagItem::class, 'snag_number', 'SNG-', $this->cid(), $this->pid(), 4),
                            'title' => $title, 'description' => $desc, 'category' => 'other', 'severity' => 'major',
                            'status' => 'open', 'location' => $record->location, 'reported_by' => auth()->id(),
                        ]);
                        $created++;
                    } elseif ($onFail === 'ncr') {
                        Ncr::create([
                            'company_id' => $this->cid(), 'cde_project_id' => $this->pid(),
                            'ncr_number' => RecordNumber::next(Ncr::class, 'ncr_number', 'NCR-', $this->cid(), pad: 4),
                            'title' => $title, 'description' => $desc, 'type' => 'process', 'severity' => 'major',
                            'status' => 'open', 'reported_by' => auth()->id(),
                        ]);
                        $created++;
                    }
                }

                $msg = "Inspection completed — Score: {$score}%";
                if ($created > 0) {
                    $msg .= " · {$created} ".($onFail === 'ncr' ? 'NCR(s)' : 'snag(s)').' raised';
                }
                Notification::make()->title($msg)->success()->send();
            });
    }

    /* ── Permits to Work (PTW) Table ────────────────── */
    private function ptwTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ptw_number')->label('Permit #')->searchable()->sortable()->weight('bold')->copyable()
                    ->state(fn (SafetyIncident $r) => $r->ptw_number ?: $r->incident_number),
                Tables\Columns\TextColumn::make('title')->label('Activity')->searchable()->limit(40)->tooltip(fn (SafetyIncident $r) => $r->title),
                Tables\Columns\TextColumn::make('ptw_type')->label('Type')->badge()->color('info')
                    ->formatStateUsing(fn (?string $state) => SafetyIncident::$ptwTypes[$state] ?? $state),
                Tables\Columns\TextColumn::make('ptw_status')->label('Status')->badge()
                    ->state(function (SafetyIncident $r) {
                        if (in_array($r->ptw_status, ['active', 'extended'], true) && $r->ptw_valid_until?->isPast()) {
                            return 'expired';
                        }

                        return $r->ptw_status ?: 'active';
                    })
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success', 'extended' => 'warning', 'expired' => 'danger', 'cancelled' => 'gray', default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                Tables\Columns\TextColumn::make('ptwIssuer.name')->label('Issuer')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('ptwReceiver.name')->label('Receiver')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('ptw_valid_from')->label('Valid From')->dateTime('M d, H:i')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('ptw_valid_until')->label('Valid Until')->dateTime('M d, H:i')->sortable()
                    ->color(fn (SafetyIncident $r) => in_array($r->ptw_status, ['active', 'extended'], true) && $r->ptw_valid_until?->isPast() ? 'danger' : null),
                Tables\Columns\TextColumn::make('location')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('ptw_valid_until', 'asc')
            ->filters([
                Tables\Filters\SelectFilter::make('ptw_type')->label('Type')->options(SafetyIncident::$ptwTypes),
                Tables\Filters\SelectFilter::make('ptw_status')->label('Status')->options(SafetyIncident::$ptwStatuses),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    Action::make('extendPtw')
                        ->label('Extend')->icon('heroicon-o-clock')->color('warning')
                        ->visible(fn (SafetyIncident $r) => in_array($r->ptw_status, ['active', 'extended'], true))
                        ->schema([
                            Forms\Components\DateTimePicker::make('ptw_valid_until')->label('New Valid Until')->required(),
                        ])
                        ->fillForm(fn (SafetyIncident $r) => ['ptw_valid_until' => $r->ptw_valid_until?->copy()->addHours(4) ?? now()->addHours(4)])
                        ->action(function (array $data, SafetyIncident $record): void {
                            $record->update(['ptw_valid_until' => $data['ptw_valid_until'], 'ptw_status' => 'extended']);
                            Notification::make()->title('Permit extended')->success()->send();
                        }),
                    Action::make('closePtw')
                        ->label('Close Permit')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (SafetyIncident $r) => in_array($r->ptw_status, ['active', 'extended'], true))
                        ->requiresConfirmation()
                        ->action(function (SafetyIncident $record): void {
                            $record->update(['ptw_status' => 'closed']);
                            Notification::make()->title('Permit closed')->success()->send();
                        }),
                    Action::make('cancelPtw')
                        ->label('Cancel Permit')->icon('heroicon-o-x-circle')->color('danger')
                        ->visible(fn (SafetyIncident $r) => in_array($r->ptw_status, ['active', 'extended'], true))
                        ->requiresConfirmation()
                        ->action(function (SafetyIncident $record): void {
                            $record->update(['ptw_status' => 'cancelled']);
                            Notification::make()->title('Permit cancelled')->warning()->send();
                        }),
                    SignOffActions::viewAction(),
                    Action::make('deletePtw')
                        ->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (SafetyIncident $r) => $r->delete()),
                ]),
            ])
            ->emptyStateHeading('No Permits to Work')
            ->emptyStateDescription('Use "Issue Permit" above for hot work, confined space, electrical isolation, or working at height.')
            ->emptyStateIcon('heroicon-o-key')
            ->striped()->paginated([10, 25, 50]);
    }

    /* ── Risk Register & JSA Table ──────────────────── */
    private function riskFormSchema(bool $isCreate = false): array
    {
        return [
            Section::make('Hazard & Activity')->schema([
                Forms\Components\TextInput::make('risk_number')->label('Risk #')
                    ->default(fn () => $isCreate ? RecordNumber::next(SheqRiskAssessment::class, 'risk_number', 'RSK-', $this->cid(), $this->pid(), 4) : null)
                    ->required()->maxLength(50),
                Forms\Components\Select::make('category')->options(SheqRiskAssessment::$categories)->required()->default('safety'),
                Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                Forms\Components\TextInput::make('activity')->label('Work Activity / Task')->maxLength(255),
                Forms\Components\TextInput::make('affected_persons')->label('Who Might Be Harmed')->placeholder('e.g. Workers, public, subcontractors'),
                Forms\Components\Textarea::make('hazard')->label('Hazard Description')->required()->rows(2)->columnSpanFull(),
            ])->columns(2),
            Section::make('Inherent Risk (Before Controls)')->schema([
                Forms\Components\Select::make('likelihood')->options(SheqRiskAssessment::$scale)->required()->default(3),
                Forms\Components\Select::make('severity')->options(SheqRiskAssessment::$scale)->required()->default(3),
            ])->columns(2),
            Section::make('Controls & Residual Risk')->schema([
                Forms\Components\Textarea::make('controls')->label('Control Measures')->rows(3)->columnSpanFull(),
                Forms\Components\TextInput::make('ppe_required')->label('PPE Required')->columnSpanFull(),
                Forms\Components\Select::make('residual_likelihood')->label('Residual Likelihood')->options(SheqRiskAssessment::$scale)->required()->default(2),
                Forms\Components\Select::make('residual_severity')->label('Residual Severity')->options(SheqRiskAssessment::$scale)->required()->default(2),
                Forms\Components\Select::make('owner_id')->label('Risk Owner')
                    ->options(fn ($record) => $this->peopleOptions($record, 'owner_id'))->searchable()->nullable(),
                Forms\Components\DatePicker::make('review_date')->label('Next Review Date'),
                Forms\Components\Select::make('status')->options(SheqRiskAssessment::$statuses)->required()->default('open'),
                Forms\Components\Select::make('cde_document_id')->label('Linked Method Statement / Doc')
                    ->options(fn () => $this->documentOptions())->searchable()->nullable(),
            ])->columns(2),
        ];
    }

    private function riskTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('risk_number')->label('#')->searchable()->sortable()->weight('bold')->copyable(),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40)->tooltip(fn (SheqRiskAssessment $r) => $r->title),
                Tables\Columns\TextColumn::make('category')->badge()->color('info')
                    ->formatStateUsing(fn ($state) => SheqRiskAssessment::$categories[$state] ?? $state),
                Tables\Columns\TextColumn::make('risk_score')->label('Inherent')->badge()->sortable()
                    ->formatStateUsing(fn (SheqRiskAssessment $r) => "{$r->risk_score} · ".ucfirst($r->risk_level))
                    ->color(fn (SheqRiskAssessment $r) => match ($r->risk_level) {
                        'critical' => 'danger', 'high' => 'warning', 'medium' => 'info', default => 'success',
                    }),
                Tables\Columns\TextColumn::make('residual_score')->label('Residual')->badge()->sortable()
                    ->formatStateUsing(fn (SheqRiskAssessment $r) => "{$r->residual_score} · ".ucfirst($r->residual_level))
                    ->color(fn (SheqRiskAssessment $r) => match ($r->residual_level) {
                        'critical' => 'danger', 'high' => 'warning', 'medium' => 'info', default => 'success',
                    }),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'controlled' => 'success', 'closed' => 'gray', 'under_review' => 'warning', default => 'danger',
                    }),
                Tables\Columns\TextColumn::make('owner.name')->label('Owner')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('review_date')->date('M d, Y')->sortable()->placeholder('—')
                    ->color(fn (SheqRiskAssessment $r) => $r->status !== 'closed' && $r->review_date?->isPast() ? 'danger' : null),
            ])
            ->defaultSort('residual_score', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('category')->options(SheqRiskAssessment::$categories),
                Tables\Filters\SelectFilter::make('residual_level')->label('Residual Risk')->options(['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low']),
                Tables\Filters\SelectFilter::make('status')->options(SheqRiskAssessment::$statuses),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    Action::make('editRisk')
                        ->label('Edit')->icon('heroicon-o-pencil')->modalWidth('4xl')
                        ->schema($this->riskFormSchema())
                        ->fillForm(fn (SheqRiskAssessment $r) => $r->toArray())
                        ->action(function (array $data, SheqRiskAssessment $record): void {
                            $record->update($data);
                            Notification::make()->title('Risk assessment updated')->success()->send();
                        }),
                    Action::make('deleteRisk')
                        ->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (SheqRiskAssessment $r) => $r->delete()),
                ]),
            ])
            ->emptyStateHeading('No Risk Assessments')
            ->emptyStateDescription('Use "Add Risk / JSA" above to build your project risk register.')
            ->emptyStateIcon('heroicon-o-shield-exclamation')
            ->striped()->paginated([10, 25, 50]);
    }

    /* ── Toolbox Talks & Inductions Table ───────────── */
    private function toolboxFormSchema(): array
    {
        return [
            Section::make('Toolbox Talk / Induction')->schema([
                Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                Forms\Components\Select::make('topic')->options(ToolboxTalk::$topics)->required()->searchable()->default('ppe'),
                Forms\Components\DateTimePicker::make('conducted_date')->label('Date & Time')->required()->default(now()),
                Forms\Components\Select::make('conducted_by')->label('Presenter')
                    ->options(fn ($record) => $this->peopleOptions($record, 'conducted_by'))->searchable()->default(auth()->id())->required(),
                Forms\Components\TextInput::make('location')->maxLength(255),
                Forms\Components\Textarea::make('content')->label('Key Points Covered')->rows(3)->columnSpanFull(),
                Forms\Components\TagsInput::make('attendees')->label('Attendees (names)')
                    ->placeholder('Type a name and press Enter')->columnSpanFull(),
                Forms\Components\TextInput::make('attendee_count')->label('Headcount (if not listed above)')
                    ->numeric()->minValue(0)->default(0),
            ])->columns(2),
        ];
    }

    private function toolboxTable(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40)->weight('bold'),
                Tables\Columns\TextColumn::make('topic')->badge()->color('info')
                    ->formatStateUsing(fn (?string $state) => ToolboxTalk::$topics[$state] ?? $state),
                Tables\Columns\TextColumn::make('conducted_date')->label('Date')->dateTime('M d, Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('presenter.name')->label('Presenter')->placeholder('—'),
                Tables\Columns\TextColumn::make('attendee_count')->label('Attendees')->badge()->color('success')->sortable(),
                Tables\Columns\TextColumn::make('location')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('conducted_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('topic')->options(ToolboxTalk::$topics),
            ])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                    Action::make('editToolbox')
                        ->label('Edit')->icon('heroicon-o-pencil')->modalWidth('3xl')
                        ->schema($this->toolboxFormSchema())
                        ->fillForm(fn (ToolboxTalk $r) => $r->toArray())
                        ->action(function (array $data, ToolboxTalk $record): void {
                            $attendees = array_values(array_filter(array_map('trim', $data['attendees'] ?? [])));
                            $record->update([
                                ...$data,
                                'attendees' => $attendees,
                                'attendee_count' => $attendees ? count($attendees) : (int) ($data['attendee_count'] ?? 0),
                            ]);
                            Notification::make()->title('Toolbox talk updated')->success()->send();
                        }),
                    Action::make('deleteToolbox')
                        ->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->action(fn (ToolboxTalk $r) => $r->delete()),
                ]),
            ])
            ->emptyStateHeading('No Toolbox Talks')
            ->emptyStateDescription('Use "Log Toolbox Talk" above to record briefings and site inductions.')
            ->emptyStateIcon('heroicon-o-megaphone')
            ->striped()->paginated([10, 25, 50]);
    }
}
