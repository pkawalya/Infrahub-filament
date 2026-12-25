<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\TaskResource\Pages;
use App\Filament\Concerns\UIStandards;
use App\Models\CdeProject;
use App\Models\Task;
use App\Services\ProjectResponsibilityMatrix;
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

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $recordTitleAttribute = 'title';

    /** Fields matched by the global search bar (Ctrl/⌘+K). */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'wbs_code'];
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static ?string $navigationLabel = 'Tasks';

    protected static ?int $navigationSort = 2;

    protected static bool $shouldRegisterNavigation = false;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->where('company_id', auth()->user()?->company_id);

        return auth()->user() ? app(ProjectVisibility::class)->onOpenProjects($query, auth()->user()) : $query;
    }

    /**
     * Projects this person may put a task on, plus the one it is on now.
     *
     * @return array<int, string>
     */
    public static function projectOptions(?int $current = null): array
    {
        $user = auth()->user();
        $query = CdeProject::where('company_id', $user?->company_id);
        if (! $user->canManageCompany()) {
            ProjectVisibility::openTo($query, $user);
        }

        return $query->orderBy('name')->get()
            ->filter(fn (CdeProject $project) => $project->id === $current || app(ProjectResponsibilityMatrix::class)->allows($user, $project, 'create_record'))
            ->pluck('name', 'id')->all();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Task Details')->schema([
                Infolists\Components\TextEntry::make('title')
                    ->icon('heroicon-o-clipboard-document-check'),
                Infolists\Components\TextEntry::make('project.name')
                    ->label('Project')
                    ->icon('heroicon-o-building-office')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('workOrder.wo_number')
                    ->label('Work Order')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('parent.title')
                    ->label('Parent Task')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('priority')
                    ->badge()
                    ->color(fn (string $state): string => UIStandards::priorityColor($state)),
                Infolists\Components\TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => UIStandards::statusColor($state)),
            ])->columns(2),

            Schemas\Components\Section::make('Assignment & Progress')->schema([
                Infolists\Components\TextEntry::make('assignee.name')
                    ->label('Assigned To')
                    ->icon('heroicon-o-user')
                    ->placeholder('Unassigned'),
                Infolists\Components\TextEntry::make('due_date')
                    ->date(UIStandards::DATE_FORMAT)
                    ->icon('heroicon-o-calendar')
                    ->placeholder(UIStandards::PLACEHOLDER_DATE),
                Infolists\Components\TextEntry::make('estimated_hours')
                    ->suffix(' hrs')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('progress_percent')
                    ->suffix('%')
                    ->placeholder('0'),
                Infolists\Components\TextEntry::make('created_at')
                    ->label('Created')
                    ->dateTime(UIStandards::DATETIME_FORMAT),
                Infolists\Components\TextEntry::make('updated_at')
                    ->label('Last Updated')
                    ->dateTime(UIStandards::DATETIME_FORMAT),
            ])->columns(3),

            Schemas\Components\Section::make('Description')->schema([
                Infolists\Components\TextEntry::make('description')
                    ->html()
                    ->columnSpanFull()
                    ->placeholder('No description provided.'),
            ])->collapsible(),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Task Details')->schema([
                Forms\Components\TextInput::make('title')->required(),
                Forms\Components\Select::make('cde_project_id')
                    ->options(fn (?Task $record) => static::projectOptions($record?->cde_project_id))
                    ->searchable()->live()->label('Project'),
                Forms\Components\Select::make('work_order_id')
                    ->relationship('workOrder', 'wo_number', fn ($query) => app(ProjectVisibility::class)->onOpenProjects($query->where('company_id', auth()->user()?->company_id), auth()->user()))
                    ->searchable()->preload()->label('Work Order'),
                Forms\Components\Select::make('parent_id')
                    ->relationship('parent', 'title', fn ($query) => app(ProjectVisibility::class)->onOpenProjects($query->where('company_id', auth()->user()?->company_id), auth()->user()))
                    ->searchable()->preload()->label('Parent Task'),
                Forms\Components\Select::make('assigned_to')
                    ->options(function (Get $get, ?Task $record) {
                        $projectId = (int) $get('cde_project_id') ?: null;

                        // Whoever has the task keeps it, unless it moves to another project.
                        return app(ProjectVisibility::class)->assigneeOptions((int) auth()->user()?->company_id, $projectId,
                            $record && (int) $record->cde_project_id === (int) $projectId ? $record->assigned_to : null);
                    })
                    ->searchable()->helperText('Only people on the chosen project.'),
                Forms\Components\Select::make('priority')
                    ->options(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'])
                    ->default('medium'),
                Forms\Components\Select::make('status')
                    ->options(Task::$statuses)->default('to_do'),
                Forms\Components\DatePicker::make('due_date'),
                Forms\Components\TextInput::make('estimated_hours')->numeric()->suffix('hrs'),
                Forms\Components\TextInput::make('progress_percent')->numeric()->minValue(0)->maxValue(100)->suffix('%')
                    ->default(0)->dehydrateStateUsing(fn ($state) => $state ?? 0),
                Forms\Components\RichEditor::make('description')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')->searchable()->sortable()->weight('bold')->limit(UIStandards::LIMIT_TITLE),
                Tables\Columns\TextColumn::make('project.name')->label('Project')->limit(UIStandards::LIMIT_PROJECT),
                Tables\Columns\TextColumn::make('assignee.name')->label('Assigned To')->limit(UIStandards::LIMIT_NAME),
                Tables\Columns\TextColumn::make('priority')->badge()
                    ->color(fn (string $state) => UIStandards::priorityColor($state)),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => UIStandards::statusColor($state)),
                Tables\Columns\TextColumn::make('progress_percent')->suffix('%'),
                Tables\Columns\TextColumn::make('due_date')->date(UIStandards::DATE_FORMAT)->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Task::$statuses),
                Tables\Filters\SelectFilter::make('assigned_to')
                    ->relationship('assignee', 'name', fn ($query) => $query->memberOf(auth()->user()?->company_id))
                    ->label('Assignee'),
            ])
            ->actions([Actions\ViewAction::make(), Actions\EditAction::make()])
            ->bulkActions([Actions\DeleteBulkAction::make()->authorizeIndividualRecords('delete')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTasks::route('/'),
            'create' => Pages\CreateTask::route('/create'),
            'view' => Pages\ViewTask::route('/{record}'),
            'edit' => Pages\EditTask::route('/{record}/edit'),
        ];
    }
}
