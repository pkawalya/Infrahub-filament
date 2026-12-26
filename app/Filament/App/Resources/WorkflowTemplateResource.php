<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\WorkflowTemplateResource\Pages;
use App\Models\CdeProject;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Services\Documents\DocumentReview;
use App\Services\ProjectStandards;
use App\Services\Sheq\SheqSignOff;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WorkflowTemplateResource extends Resource
{
    use \App\Filament\Concerns\CompanyAdminOnly;

    protected static ?string $model = WorkflowTemplate::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Approval workflows';

    protected static ?string $modelLabel = 'approval workflow';

    public static array $moduleTypes = [
        'Document' => 'Documents & drawings',
        'Sheq' => 'SHEQ (safety, health, environment & quality)',
        'MaterialRequisition' => 'Material Requisitions',
        'PaymentCertificate' => 'Payment Certificates',
        'Invoice' => 'Invoices & Billing',
        'ChangeOrder' => 'Change Orders',
        'Rfi' => 'RFIs (Request for Information)',
        'WorkOrder' => 'Work Orders',
        'Tender' => 'Tenders & Bidding',
    ];

    private static function inSteps(?string $module): bool
    {
        return in_array($module, [DocumentReview::MODULE, SheqSignOff::MODULE], true);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('company_id', auth()->user()?->company_id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Workflow')->schema([
                Forms\Components\TextInput::make('name')
                    ->placeholder('e.g. Design documents: check, then client approval')
                    ->required()
                    ->maxLength(255),

                Forms\Components\Select::make('module_type')
                    ->label('Used for')
                    ->options(self::$moduleTypes)
                    ->default(DocumentReview::MODULE)
                    ->required()
                    ->live()
                    ->native(false)->selectablePlaceholder(false),

                Forms\Components\Toggle::make('is_active')
                    ->label('In use')
                    ->default(true)
                    ->inline(false)
                    ->helperText(fn (Get $get) => self::inSteps($get('module_type'))
                        ? ($get('module_type') === SheqSignOff::MODULE ? 'Sign-offs already going on keep the steps they started with.' : 'Reviews already going on keep the steps they started with.')
                        : 'Only one workflow of this kind can be in use. Switching this on switches the other off.'),
            ])->columns(3)->columnSpanFull(),

            Section::make('Which documents')
                ->description('Leave a field empty for all. If several workflows fit a document, one that names the project comes first, then one that names the discipline.')
                ->visible(fn (Get $get) => $get('module_type') === DocumentReview::MODULE)
                ->schema([
                    Forms\Components\CheckboxList::make('settings.registers')->label('Kind')->options(DocumentReview::REGISTERS),
                    Forms\Components\Select::make('settings.projects')->label('Projects')->multiple()->searchable()->placeholder('All projects')
                        ->options(fn () => CdeProject::where('company_id', auth()->user()?->company_id)->orderBy('name')->pluck('name', 'id')),
                    Forms\Components\Select::make('settings.disciplines')->label('Disciplines')->multiple()->placeholder('All disciplines')->options(DocumentReview::DISCIPLINES),
                    Forms\Components\Toggle::make('settings.self_approval')->label('People may approve their own documents')
                        ->helperText('Off: someone other than the person who uploaded or submitted it has to approve each step.')->columnSpanFull(),
                ])->columns(3)->columnSpanFull(),

            Section::make('Which SHEQ records')
                ->description('Sign-off starts by itself when the work is reported done; the last step closes the record. Leave a field empty for all. If several workflows fit, one that names the project comes first, then one that names the seriousness.')
                ->visible(fn (Get $get) => $get('module_type') === SheqSignOff::MODULE)
                ->schema([
                    Forms\Components\CheckboxList::make('settings.registers')->label('Kind')->options(SheqSignOff::REGISTERS),
                    Forms\Components\Select::make('settings.projects')->label('Projects')->multiple()->searchable()->placeholder('All projects')
                        ->options(fn () => CdeProject::where('company_id', auth()->user()?->company_id)->orderBy('name')->pluck('name', 'id')),
                    Forms\Components\Select::make('settings.level')->label('How serious')->placeholder('Any severity / priority')->options(SheqSignOff::LEVELS),
                    Forms\Components\Toggle::make('settings.self_approval')->label('People may sign off their own records')
                        ->helperText('Off: someone other than the person who did the work or submitted it has to sign off each step.')->columnSpanFull(),
                ])->columns(3)->columnSpanFull(),

            Section::make('Steps')
                ->description(fn (Get $get) => 'Each step starts when the one before it is approved. One person\'s approval is enough for a step.'
                    .(self::inSteps($get('module_type')) ? ' Company admins and the project manager can act at any step, so it never gets stuck.' : ''))
                ->schema([
                    Forms\Components\Repeater::make('steps')
                        ->hiddenLabel()
                        ->relationship('steps')
                        ->schema([
                            Forms\Components\TextInput::make('name')->label('Step')->placeholder('e.g. Technical check')->required()->maxLength(255)->columnSpan(3),

                            Forms\Components\Select::make('approver_type')->label('Who approves')
                                ->options(fn (Get $get) => (self::inSteps($get('../../module_type')) ? ['party' => 'A party on the project'] : [])
                                    + ['user' => 'One person', 'group' => 'A project group', 'role' => 'A role in our company'])
                                ->required()->live()->native(false)->selectablePlaceholder(false)->columnSpan(3),

                            Forms\Components\Select::make('approver_party')->label('Party')
                                ->options(fn () => collect(app(ProjectStandards::class)->roleOptions(auth()->user()?->company))->except('auditor')->all())
                                ->visible(fn (Get $get) => $get('approver_type') === 'party')->required()->native(false)->selectablePlaceholder(false)->columnSpan(3),
                            Forms\Components\Select::make('assigned_user_id')->label('Person')
                                ->options(fn () => User::memberOf(auth()->user()?->company_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                                ->visible(fn (Get $get) => $get('approver_type') === 'user')->required()->searchable()->columnSpan(3),
                            Forms\Components\TextInput::make('approver_group')->label('Group')->placeholder('e.g. QA team')->maxLength(80)
                                ->datalist(fn () => \App\Models\ProjectGroup::namesInCompany(auth()->user()?->company_id))
                                ->helperText('The group with this name on the record\'s project.')
                                ->visible(fn (Get $get) => $get('approver_type') === 'group')->required()->columnSpan(3),
                            Forms\Components\Select::make('approver_role')->label('Role')
                                ->options([
                                    'company_admin' => 'Company Admin',
                                    'manager' => 'Project Manager / Lead',
                                    'engineer' => 'Engineer / Technical',
                                    'finance' => 'Finance / Accountant',
                                    'safety_officer' => 'Safety Officer',
                                ])
                                ->visible(fn (Get $get) => $get('approver_type') === 'role')->required()->native(false)->selectablePlaceholder(false)->columnSpan(3),

                            Forms\Components\TextInput::make('days')->label('Days to answer')->numeric()->integer()->minValue(1)->maxValue(365)->placeholder('No limit')
                                ->visible(fn (Get $get) => self::inSteps($get('../../module_type')))->columnSpan(3),
                        ])
                        ->columns(12)
                        ->orderColumn('step_sequence')
                        ->reorderableWithButtons()
                        ->minItems(1)
                        ->default([
                            ['name' => 'Technical check', 'approver_type' => 'party', 'approver_party' => 'consultant', 'days' => 5],
                            ['name' => 'Client approval', 'approver_type' => 'party', 'approver_party' => 'client', 'days' => 5],
                        ])
                        ->addActionLabel('Add step')
                        ->columnSpanFull(),
                ])->columnSpanFull(),

            Forms\Components\Hidden::make('company_id')
                ->default(fn () => auth()->user()?->company_id),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->color('primary'),

                Tables\Columns\TextColumn::make('module_type')
                    ->label('Used for')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => self::$moduleTypes[$state] ?? $state)
                    ->color('info'),

                Tables\Columns\TextColumn::make('steps_count')
                    ->label('Steps')
                    ->counts('steps')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('In use')
                    ->boolean(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime('M d, Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('module_type')
            ->actions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWorkflowTemplates::route('/'),
            'create' => Pages\CreateWorkflowTemplate::route('/create'),
            'edit' => Pages\EditWorkflowTemplate::route('/{record}/edit'),
        ];
    }
}
