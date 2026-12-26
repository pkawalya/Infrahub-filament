<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\DrawingResource\Pages;
use App\Models\Drawing;
use App\Services\ProjectVisibility;
use Filament\Actions;
use Filament\Forms;
use Filament\Infolists;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class DrawingResource extends Resource
{
    protected static ?string $model = Drawing::class;

    protected static ?string $recordTitleAttribute = 'title';

    /** Fields matched by the global search bar (Ctrl/⌘+K). */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'drawing_number'];
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Drawings';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('company_id', auth()->user()?->company_id);

        return auth()->user() ? app(ProjectVisibility::class)->onOpenProjects($query, auth()->user()) : $query;
    }

    /** Those who upload documents send for review; every other step, and reopening an approved drawing, is the reviewer's. */
    public static function mayMoveTo(Drawing $record, string $status): bool
    {
        $ability = $status === 'for_review' && $record->status !== 'approved' ? 'update' : 'review';

        // At review, the step decides who may approve or return it.
        if ($record->status === 'for_review' && $status !== 'for_review') {
            return $record->canTransitionTo($status) && app(\App\Services\Documents\DocumentReview::class)->canAct($record, auth()->user());
        }

        return $record->status !== $status && $record->canTransitionTo($status) && auth()->user()->can($ability, $record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Drawing Information')->schema([
                Forms\Components\TextInput::make('drawing_number')->required()->maxLength(50)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('company_id', auth()->user()?->company_id)),
                Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpan(2),
                Forms\Components\Select::make('cde_project_id')->label('Project')
                    ->options(fn (?Drawing $record) => app(ProjectVisibility::class)->projectOptions(auth()->user(), 'upload_document', $record?->cde_project_id))
                    ->live()->searchable()->required(),
                Forms\Components\Select::make('discipline')->options(Drawing::$disciplines)->default('architectural')->required(),
                Forms\Components\Select::make('drawing_type')->options(Drawing::$drawingTypes)->default('plan')->required(),
                Forms\Components\TextInput::make('current_revision')->default('A')->maxLength(10),
                Forms\Components\Select::make('status')->options(Drawing::$statuses)->default('wip')
                    ->disabled()->dehydrated(false)
                    ->helperText('Status changes only through workflow actions.'),
                Forms\Components\TextInput::make('scale')->placeholder('1:100')->maxLength(20),
                Forms\Components\Select::make('sheet_size')->options([
                    'A0' => 'A0',
                    'A1' => 'A1',
                    'A2' => 'A2',
                    'A3' => 'A3',
                    'A4' => 'A4',
                ]),
            ])->columns(3),

            Section::make('ISO 19650 Metadata')->schema([
                Forms\Components\Select::make('suitability_code')->options(Drawing::$suitabilityCodes),
                Forms\Components\TextInput::make('originator')->maxLength(50),
                Forms\Components\TextInput::make('zone')->maxLength(50),
                Forms\Components\TextInput::make('level')->maxLength(50),
            ])->columns(4)->collapsed(),

            Section::make('Responsibility')->schema([
                Forms\Components\Select::make('drawn_by')->label('Drawn By')
                    ->options(fn (Get $get, ?Drawing $record) => app(ProjectVisibility::class)->peopleFor($get('cde_project_id'), $record, 'drawn_by'))->searchable(),
                Forms\Components\DatePicker::make('drawn_date'),
                Forms\Components\Select::make('checked_by')->label('Checked By')
                    ->options(fn (Get $get, ?Drawing $record) => app(ProjectVisibility::class)->peopleFor($get('cde_project_id'), $record, 'checked_by'))->searchable(),
                Forms\Components\DatePicker::make('checked_date'),
                Forms\Components\Select::make('approved_by')->label('Approved By')
                    ->options(fn (Get $get, ?Drawing $record) => app(ProjectVisibility::class)->peopleFor($get('cde_project_id'), $record, 'approved_by'))
                    ->disabled()->dehydrated(false)->helperText('Filled in when a reviewer approves the drawing.'),
                Forms\Components\DatePicker::make('approved_date')->disabled()->dehydrated(false),
            ])->columns(3)->collapsed(),

            Section::make('Additional')->schema([
                Forms\Components\TagsInput::make('tags'),
                Forms\Components\Textarea::make('notes')->rows(3),
                Forms\Components\Textarea::make('description')->rows(3),
            ])->collapsed(),

            Forms\Components\Hidden::make('company_id')->default(fn () => auth()->user()?->company_id),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Drawing Information')->schema([
                Infolists\Components\TextEntry::make('drawing_number')->label('Drawing #')->icon('heroicon-o-hashtag')->copyable(),
                Infolists\Components\TextEntry::make('title')->icon('heroicon-o-document-text'),
                Infolists\Components\TextEntry::make('project.name')->label('Project'),
                Infolists\Components\TextEntry::make('discipline')->badge(),
                Infolists\Components\TextEntry::make('current_revision')->badge()->color('warning'),
                Infolists\Components\TextEntry::make('sheet_size')->placeholder('—'),
            ])->columns(2),

            \App\Filament\App\Support\WorkflowUiHelper::getWorkflowTimelineInfolistSection()
                ->visible(fn (Drawing $record) => $record->reviews()->exists()),

            Section::make('Workflow Status')
                ->description(Drawing::workflowLabel())
                ->icon('heroicon-o-arrow-path')
                ->schema([
                    Infolists\Components\TextEntry::make('status')
                        ->label('Current Status')
                        ->badge()
                        ->color(fn (string $state): string => match ($state) {
                            'wip' => 'gray', 'for_review' => 'warning', 'approved' => 'success',
                            'ifc' => 'primary', 'as_built' => 'info', 'superseded' => 'danger', default => 'gray',
                        })
                        ->formatStateUsing(fn (string $state) => Drawing::$statuses[$state] ?? $state),
                    Infolists\Components\TextEntry::make('allowed_transitions')
                        ->label('Allowed Next Steps')
                        ->state(function (Drawing $record): string {
                            $allowed = Drawing::$validTransitions[$record->status] ?? [];
                            if (empty($allowed)) {
                                return '— (terminal state)';
                            }

                            return implode(' → ', array_map(fn ($s) => Drawing::$statuses[$s] ?? $s, $allowed));
                        })
                        ->badge()
                        ->color('info'),
                    Infolists\Components\TextEntry::make('workflow_path')
                        ->label('Full Lifecycle')
                        ->state(function (Drawing $record): string {
                            $all = Drawing::statusFlow();

                            return implode(' → ', array_map(function ($s) use ($record) {
                                $label = Drawing::$statuses[$s] ?? $s;
                                if ($s === $record->status) {
                                    return "<span class=\"font-semibold text-primary-600 underline\">{$label} (current)</span>";
                                }

                                return e($label);
                            }, $all));
                        })
                        ->html()
                        ->columnSpanFull(),
                ])->columns(2),

            Section::make('ISO 19650 Metadata')->schema([
                Infolists\Components\TextEntry::make('suitability_code')->badge()->color('info')->placeholder('—'),
                Infolists\Components\TextEntry::make('originator')->placeholder('—'),
                Infolists\Components\TextEntry::make('zone')->placeholder('—'),
                Infolists\Components\TextEntry::make('level')->placeholder('—'),
            ])->columns(4)->collapsed(),

            Section::make('Responsibility & Dates')->schema([
                Infolists\Components\TextEntry::make('drawnByUser.name')->label('Drawn By')->placeholder('—'),
                Infolists\Components\TextEntry::make('drawn_date')->date('M d, Y')->placeholder('—'),
                Infolists\Components\TextEntry::make('checkedByUser.name')->label('Checked By')->placeholder('—'),
                Infolists\Components\TextEntry::make('checked_date')->date('M d, Y')->placeholder('—'),
                Infolists\Components\TextEntry::make('approvedByUser.name')->label('Approved By')->placeholder('—'),
                Infolists\Components\TextEntry::make('approved_date')->date('M d, Y')->placeholder('—'),
            ])->columns(3)->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('drawing_number')->searchable()->sortable()->weight('bold')->color('primary'),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(35),
                Tables\Columns\TextColumn::make('project.name')->label('Project')->limit(20),
                Tables\Columns\TextColumn::make('discipline')->badge()->color(fn (string $state) => match ($state) {
                    'architectural' => 'primary', 'structural' => 'danger', 'mechanical' => 'warning',
                    'electrical' => 'info', 'civil' => 'success', default => 'gray'
                }),
                Tables\Columns\TextColumn::make('current_revision')->badge()->color('warning')->label('Rev'),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'wip' => 'gray', 'for_review' => 'warning', 'approved' => 'success',
                    'ifc' => 'primary', 'as_built' => 'info', 'superseded' => 'danger', default => 'gray'
                })->formatStateUsing(fn (string $state) => Drawing::$statuses[$state] ?? $state),
                Tables\Columns\TextColumn::make('suitability_code')->badge()->color('info')->placeholder('—'),
                Tables\Columns\TextColumn::make('sheet_size')->placeholder('—'),
                Tables\Columns\TextColumn::make('drawnByUser.name')->label('Drawn By')->limit(15)->placeholder('—'),
                Tables\Columns\TextColumn::make('revisions_count')->counts('revisions')->badge()->color('gray')->label('Revisions'),
            ])
            ->defaultSort('drawing_number')
            ->filters([
                Tables\Filters\TrashedFilter::make(),
                Tables\Filters\SelectFilter::make('discipline')->options(Drawing::$disciplines),
                Tables\Filters\SelectFilter::make('status')->options(Drawing::$statuses),
                Tables\Filters\SelectFilter::make('cde_project_id')->label('Project')
                    ->relationship('project', 'name', fn ($query) => app(ProjectVisibility::class)->openProjects($query, auth()->user())),
            ])
            ->actions([
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
                Actions\RestoreAction::make(),

                // ── ISO 19650 Status Transitions ──
                Actions\Action::make('submitForReview')
                    ->label('Submit for Review')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->action(function (Drawing $record) {
                        \App\Filament\App\Support\ReviewActions::submit($record);
                    })
                    ->visible(fn (Drawing $record) => static::mayMoveTo($record, 'for_review')),

                Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->form([Forms\Components\Textarea::make('note')->label('Note (optional)')->maxLength(2000)])
                    ->action(function (Drawing $record, array $data) {
                        \App\Filament\App\Support\ReviewActions::approve($record, $data['note'] ?? null);
                    })
                    ->visible(fn (Drawing $record) => static::mayMoveTo($record, 'approved')),

                Actions\Action::make('issueForConstruction')
                    ->label('Issue for Construction')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->action(function (Drawing $record) {
                        $record->transitionTo('ifc');
                        Notification::make()->title('Drawing issued for construction')->success()->send();
                    })
                    ->visible(fn (Drawing $record) => static::mayMoveTo($record, 'ifc')),

                Actions\Action::make('markAsBuilt')
                    ->label('Mark As-Built')
                    ->icon('heroicon-o-wrench')
                    ->color('info')
                    ->requiresConfirmation()
                    ->action(function (Drawing $record) {
                        $record->transitionTo('as_built');
                        Notification::make()->title('Drawing marked as as-built')->success()->send();
                    })
                    ->visible(fn (Drawing $record) => static::mayMoveTo($record, 'as_built')),

                Actions\Action::make('supersede')
                    ->label('Supersede')
                    ->icon('heroicon-o-arrow-path')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\Textarea::make('reason')->label('Reason for Superseding')->required(),
                    ])
                    ->action(function (Drawing $record, array $data) {
                        $record->transitionTo('superseded');
                        Notification::make()->title('Drawing superseded')->warning()->send();
                    })
                    ->visible(fn (Drawing $record) => static::mayMoveTo($record, 'superseded')),

                Actions\Action::make('sendBackToWip')
                    ->label('Send Back to WIP')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\Textarea::make('reason')->label('Reason for Returning')->required(),
                    ])
                    ->action(function (Drawing $record, array $data) {
                        \App\Filament\App\Support\ReviewActions::sendBack($record, $data['reason']);
                    })
                    ->visible(fn (Drawing $record) => static::mayMoveTo($record, 'wip')),

                Actions\Action::make('newRevision')
                    ->icon('heroicon-o-arrow-path')->color('warning')->label('New Revision')
                    ->visible(fn (Drawing $record) => auth()->user()->can('revise', $record))
                    ->modalDescription('A new revision goes back to work in progress and has to be reviewed again.')
                    ->form([
                        Forms\Components\TextInput::make('revision_code')->required()->maxLength(10),
                        Forms\Components\Textarea::make('revision_description')->rows(2),
                        Forms\Components\FileUpload::make('file')->directory(fn () => \App\Support\StoragePath::companyUploads('drawings')),
                    ])
                    ->action(function (Drawing $record, array $data): void {
                        $record->addRevision($data);
                        Notification::make()->title('New revision created')->success()->send();
                    }),
                Actions\DeleteAction::make(),
                Actions\ForceDeleteAction::make(),
            ])
            ->bulkActions([
                Actions\DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                Actions\RestoreBulkAction::make()->authorizeIndividualRecords('restore'),
                Actions\ForceDeleteBulkAction::make()->authorizeIndividualRecords('forceDelete'),
            ])
            ->persistFiltersInSession()
            ->persistSearchInSession();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDrawings::route('/'),
            'create' => Pages\CreateDrawing::route('/create'),
            'view' => Pages\ViewDrawing::route('/{record}'),
            'edit' => Pages\EditDrawing::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('status', 'for_review')->count();

        return $count > 0 ? (string) $count : null;
    }
}
