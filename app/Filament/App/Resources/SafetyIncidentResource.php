<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\SafetyIncidentResource\Pages;
use App\Filament\Concerns\UIStandards;
use App\Models\CdeActivityLog;
use App\Models\SafetyIncident;
use App\Services\ProjectVisibility;
use Filament\Actions;
use Filament\Forms;
use Filament\Infolists;
use Filament\Resources\Resource;
use Filament\Schemas;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SafetyIncidentResource extends Resource
{
    protected static ?string $model = SafetyIncident::class;

    protected static ?string $recordTitleAttribute = 'title';

    /** Fields matched by the global search bar (Ctrl/⌘+K). */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'incident_number'];
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static string|\UnitEnum|null $navigationGroup = 'Site';

    protected static ?string $navigationLabel = 'Safety Incidents';

    protected static ?int $navigationSort = 2;

    protected static bool $shouldRegisterNavigation = false;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->where('company_id', auth()->user()?->company_id);

        return auth()->user() ? app(ProjectVisibility::class)->onOpenProjects($query, auth()->user()) : $query;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Incident Details')->schema([
                Infolists\Components\TextEntry::make('incident_number')
                    ->label('Incident #')
                    ->icon('heroicon-o-hashtag')
                    ->copyable(),
                Infolists\Components\TextEntry::make('title')
                    ->icon('heroicon-o-exclamation-triangle'),
                Infolists\Components\TextEntry::make('project.name')
                    ->label('Project')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('type')
                    ->badge(),
                Infolists\Components\TextEntry::make('severity')
                    ->badge()
                    ->color(fn (string $state): string => UIStandards::priorityColor($state)),
                Infolists\Components\TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => UIStandards::statusColor($state)),
                Infolists\Components\TextEntry::make('location')
                    ->icon('heroicon-o-map-pin')
                    ->placeholder(UIStandards::PLACEHOLDER_SHORT),
                Infolists\Components\TextEntry::make('incident_date')
                    ->dateTime(UIStandards::DATETIME_FORMAT)
                    ->icon('heroicon-o-calendar'),
            ])->columns(2),

            Schemas\Components\Section::make('Description')->schema([
                Infolists\Components\TextEntry::make('description')
                    ->html()
                    ->columnSpanFull()
                    ->placeholder('No description provided.'),
            ])->collapsible(),

            Schemas\Components\Section::make('Root Cause Analysis')->schema([
                Infolists\Components\TextEntry::make('root_cause')
                    ->label('Root Cause')
                    ->html()
                    ->columnSpanFull()
                    ->placeholder('Root cause analysis not yet completed.'),
            ])->collapsible(),

            Schemas\Components\Section::make('Corrective Actions')->schema([
                Infolists\Components\TextEntry::make('corrective_action')
                    ->html()
                    ->columnSpanFull()
                    ->placeholder('No corrective actions documented.'),
            ])->collapsible(),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Incident Details')->schema([
                Forms\Components\TextInput::make('incident_number')
                    ->default(fn () => 'INC-'.str_pad(SafetyIncident::where('company_id', auth()->user()?->company_id)->withTrashed()->count() + 1, 4, '0', STR_PAD_LEFT))
                    ->disabled()->dehydrated(),
                Forms\Components\TextInput::make('title')->required(),
                Forms\Components\Select::make('cde_project_id')
                    ->options(fn (?SafetyIncident $record) => app(ProjectVisibility::class)->projectOptions(auth()->user(), 'create_record', $record?->cde_project_id))
                    ->searchable()->live()->label('Project'),
                Forms\Components\Select::make('type')
                    ->options(['near_miss' => 'Near Miss', 'first_aid' => 'First Aid', 'medical' => 'Medical Treatment', 'lost_time' => 'Lost Time', 'fatality' => 'Fatality']),
                Forms\Components\Select::make('severity')
                    ->options(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'])
                    ->default('low'),
                Forms\Components\Select::make('status')
                    ->options(SafetyIncident::$statuses)->default('reported'),
                Forms\Components\TextInput::make('location'),
                Forms\Components\DateTimePicker::make('incident_date')->default(now()),
                Forms\Components\RichEditor::make('description')->columnSpanFull(),
                Forms\Components\RichEditor::make('root_cause')->label('Root Cause Analysis')->columnSpanFull(),
                Forms\Components\RichEditor::make('corrective_action')->columnSpanFull(),
            ])->columns(2),

            // ── Permit to Work (PTW) — toggle to show ──
            Schemas\Components\Section::make('🔒 Permit to Work (PTW)')
                ->icon('heroicon-o-shield-check')
                ->description('Issue a safety permit for high-risk activities')
                ->schema([
                    Forms\Components\Toggle::make('is_ptw')
                        ->label('This is a Permit to Work')
                        ->reactive()
                        ->columnSpanFull(),

                    Schemas\Components\Fieldset::make('PTW Details')
                        ->schema([
                            Forms\Components\TextInput::make('ptw_number')
                                ->label('PTW Number')
                                ->placeholder('PTW-2026-001'),
                            Forms\Components\Select::make('ptw_type')
                                ->label('Permit Type')
                                ->options(SafetyIncident::$ptwTypes)
                                ->searchable(),
                            Forms\Components\TextInput::make('isolation_method')
                                ->label('Isolation Method')
                                ->placeholder('e.g. LOTO, circuit breaker'),
                            Forms\Components\Textarea::make('isolation_points')
                                ->label('Isolation Points')
                                ->rows(2)
                                ->placeholder('List all isolation points'),
                            Forms\Components\Select::make('ptw_issuer_id')
                                ->label('Permit Issuer')
                                ->options(fn (Get $get, ?SafetyIncident $record) => app(ProjectVisibility::class)->peopleFor($get('cde_project_id'), $record, 'ptw_issuer_id'))
                                ->searchable(),
                            Forms\Components\Select::make('ptw_receiver_id')
                                ->label('Permit Receiver')
                                ->options(fn (Get $get, ?SafetyIncident $record) => app(ProjectVisibility::class)->peopleFor($get('cde_project_id'), $record, 'ptw_receiver_id'))
                                ->searchable(),
                            Forms\Components\DateTimePicker::make('ptw_valid_from')
                                ->label('Valid From'),
                            Forms\Components\DateTimePicker::make('ptw_valid_until')
                                ->label('Valid Until'),
                            Forms\Components\Select::make('ptw_status')
                                ->label('Permit Status')
                                ->options(SafetyIncident::$ptwStatuses)
                                ->default('active'),
                            Forms\Components\Textarea::make('ptw_conditions')
                                ->label('Special Conditions')
                                ->rows(2)
                                ->columnSpanFull(),
                            Forms\Components\Textarea::make('ppe_requirements')
                                ->label('PPE Requirements')
                                ->rows(2)
                                ->columnSpanFull()
                                ->placeholder('Hard hat, safety goggles, arc flash suit, insulated gloves...'),
                        ])->columns(2)
                        ->visible(fn ($get) => $get('is_ptw')),
                ])->collapsed(),

            // ── Traffic Management (Road Projects) — toggle to show ──
            Schemas\Components\Section::make('🚧 Traffic / Road Work Zone')
                ->icon('heroicon-o-exclamation-triangle')
                ->description('For incidents involving traffic or road work zones')
                ->schema([
                    Forms\Components\Toggle::make('is_traffic_incident')
                        ->label('This is a traffic / road work zone incident')
                        ->reactive()
                        ->columnSpanFull(),

                    Schemas\Components\Fieldset::make('Traffic Details')
                        ->schema([
                            Forms\Components\Select::make('traffic_control_type')
                                ->label('Traffic Control Type')
                                ->options(SafetyIncident::$trafficControlTypes)
                                ->searchable(),
                            Forms\Components\TextInput::make('incident_chainage')
                                ->label('Chainage')
                                ->placeholder('e.g. 15+200'),
                            Forms\Components\Toggle::make('third_party_involved')
                                ->label('Third Party (Public) Involved'),
                            Forms\Components\Toggle::make('road_closure_required')
                                ->label('Road Closure Required')
                                ->reactive(),
                            Forms\Components\TextInput::make('closure_duration_hours')
                                ->label('Closure Duration')
                                ->numeric()
                                ->suffix('hours')
                                ->visible(fn ($get) => $get('road_closure_required')),
                        ])->columns(2)
                        ->visible(fn ($get) => $get('is_traffic_incident')),
                ])->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('incident_number')->label('#')->searchable()->sortable()->weight('bold')->color('primary'),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(UIStandards::LIMIT_TITLE),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('severity')->badge()
                    ->color(fn (string $state) => UIStandards::priorityColor($state)),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => UIStandards::statusColor($state)),
                Tables\Columns\TextColumn::make('workflow_step_name')
                    ->label('Workflow Step')
                    ->placeholder('None')
                    ->badge()
                    ->color('info')
                    ->state(fn ($record) => $record->workflowInstance?->currentStep()?->name),
                Tables\Columns\TextColumn::make('project.name')->label('Project')->limit(UIStandards::LIMIT_PROJECT),
                Tables\Columns\TextColumn::make('incident_date')->dateTime(UIStandards::DATETIME_FORMAT)->sortable(),
            ])
            ->defaultSort('incident_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(SafetyIncident::$statuses),
                Tables\Filters\SelectFilter::make('severity')
                    ->options(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical']),
            ])
            ->actions([
                Actions\Action::make('workflow_approve')
                    ->label(fn ($record) => $record->workflowInstance?->currentStep()?->name ?? 'Approve Step')
                    ->icon('heroicon-o-shield-check')
                    ->color('success')
                    ->visible(fn ($record) => $record->workflowInstance &&
                        $record->workflowInstance->status === 'pending' &&
                        $record->workflowInstance->canUserApprove(auth()->user())
                    )
                    ->form([
                        Forms\Components\Select::make('decision')
                            ->options([
                                'approved' => 'Approve',
                                'rejected' => 'Reject',
                            ])
                            ->required(),
                        Forms\Components\Textarea::make('comments')
                            ->label('Comments')
                            ->placeholder('Add comments...'),
                    ])
                    ->action(function (array $data, SafetyIncident $record): void {
                        $instance = $record->workflowInstance;
                        $currentStep = $instance->currentStep();

                        // Record log
                        $instance->logs()->create([
                            'workflow_step_id' => $currentStep->id,
                            'performed_by' => auth()->id(),
                            'action' => $data['decision'],
                            'comments' => $data['comments'] ?? null,
                        ]);

                        if ($data['decision'] === 'approved') {
                            $nextStepExists = $instance->template->steps()
                                ->where('step_sequence', $instance->current_step_sequence + 1)
                                ->exists();

                            if ($nextStepExists) {
                                $instance->increment('current_step_sequence');
                            } else {
                                $instance->update(['status' => 'approved']);
                                $record->update(['status' => 'resolved']);
                            }

                            \Filament\Notifications\Notification::make()
                                ->title('Step Approved')
                                ->success()
                                ->send();
                        } else {
                            $instance->update(['status' => 'rejected']);
                            $record->update(['status' => 'reported']);

                            \Filament\Notifications\Notification::make()
                                ->title('Step Rejected')
                                ->danger()
                                ->send();
                        }

                        CdeActivityLog::record($record, 'status_changed', "Safety Incident {$record->incident_number} workflow step {$currentStep->name} processed: ".$data['decision']);
                    }),
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
            ])
            ->bulkActions([Actions\DeleteBulkAction::make()->authorizeIndividualRecords('delete')])
            ->persistFiltersInSession()
            ->persistSearchInSession();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSafetyIncidents::route('/'),
            'create' => Pages\CreateSafetyIncident::route('/create'),
            'view' => Pages\ViewSafetyIncident::route('/{record}'),
            'edit' => Pages\EditSafetyIncident::route('/{record}/edit'),
        ];
    }
}
