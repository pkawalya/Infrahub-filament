<?php

namespace App\Filament\App\Pages;

use App\Services\Obligations\RecordTypes;
use App\Services\ProjectStandards;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Setup → Project standards: the company's defaults for every project —
 * contract time limits, working calendar, required records, ISO 19650
 * naming and missed-record notifications. Projects can override the
 * contract and working days (Project → Data health → Project settings).
 */
class ProjectStandardsPage extends Page
{
    use \App\Filament\Concerns\CompanyAdminOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Project standards';

    protected static ?string $title = 'Project standards';

    protected static ?string $slug = 'settings/project-standards';

    protected string $view = 'filament.app.pages.project-standards';

    public ?array $data = [];

    public function mount(): void
    {
        $standards = app(ProjectStandards::class)->company(auth()->user()->company);

        // Repeaters need lists.
        $standards['records_template'] = collect($standards['records_template'])
            ->only(array_keys(RecordTypes::options()))
            ->map(fn ($rule, $key) => ['type' => $key] + $rule)->values()->all();

        $this->form->fill($standards);
    }

    public function form(Schema $schema): Schema
    {
        $limits = collect(ProjectStandards::TIME_LIMITS)->map(fn ($meta, $key) => Forms\Components\TextInput::make("time_limits.{$key}")
            ->label($meta['label'])->helperText($meta['hint'])->numeric()->minValue(0)->maxValue(365)->suffix('days')->required())->values()->all();

        return $schema->statePath('data')->components([
            Section::make('Contract and time limits')
                ->description('Sets default due dates for new RFIs, submittals and NCRs. Presets are typical values — check them against each contract\'s Particular Conditions or Contract Data.')
                ->schema([
                    Forms\Components\Select::make('contract_form')->label('Usual contract form')
                        ->options(collect(ProjectStandards::CONTRACT_FORMS)->map(fn ($f) => $f['label']))
                        ->required()->live()
                        ->afterStateUpdated(fn ($state, $set) => collect(ProjectStandards::CONTRACT_FORMS[$state]['limits'] ?? [])
                            ->each(fn ($days, $key) => $set("time_limits.{$key}", $days)))
                        ->helperText('Choosing a form fills in its typical time limits below.'),
                    ...$limits,
                ])->columns(2),

            Section::make('Working calendar')
                ->description('Daily required records (diaries, site logs, attendance) are only expected on working days; public holidays are marked "not needed" automatically.')
                ->schema([
                    Forms\Components\CheckboxList::make('working_days')->label('Working days')
                        ->options([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'])
                        ->columns(7)->required(),
                    Forms\Components\Repeater::make('holidays')->label('Public holidays')
                        ->schema([
                            Forms\Components\DatePicker::make('date')->required(),
                            Forms\Components\TextInput::make('name')->required()->maxLength(80)->placeholder('Independence Day'),
                        ])
                        ->columns(2)->addActionLabel('Add holiday')->defaultItems(0)->collapsible()
                        ->itemLabel(fn (array $state) => trim(($state['date'] ?? '').' '.($state['name'] ?? '')) ?: null),
                ]),

            Section::make('Required records template')
                ->description('What "Standard setup" adds to a project, and how often.')
                ->schema([
                    Forms\Components\Repeater::make('records_template')->hiddenLabel()
                        ->schema([
                            Forms\Components\Hidden::make('type'),
                            Forms\Components\Toggle::make('enabled')->label(fn ($get) => RecordTypes::get((string) $get('type'))['label'] ?? $get('type'))->inline(false),
                            Forms\Components\Select::make('frequency')->options(\App\Models\ProjectObligation::FREQUENCIES)->required(),
                            Forms\Components\TextInput::make('grace_days')->label('Days allowed after the period')->numeric()->minValue(0)->maxValue(31)->required(),
                        ])
                        ->columns(3)->addable(false)->deletable(false)->reorderable(false),
                ]),

            Section::make('Names and notifications')->schema([
                Forms\Components\Radio::make('role_labels')->label('Party role names')
                    ->options(['plain' => 'Plain (Client, Consultant, Main contractor…)', 'iso19650' => 'ISO 19650 (Appointing party, Lead appointed party, Appointed party…)'])
                    ->required(),
                Forms\Components\Toggle::make('notify_missed')->label('Notify the responsible party when a required record is missing'),
                Forms\Components\Toggle::make('notify_project_manager')->label('Also notify the project manager'),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $data['working_days'] = array_map('intval', $data['working_days'] ?? []);
        $data['time_limits'] = array_map('intval', $data['time_limits'] ?? []);
        $data['holidays'] = array_values(array_map(fn ($h) => ['date' => $h['date'], 'name' => trim((string) $h['name'])], $data['holidays'] ?? []));
        $data['records_template'] = collect($data['records_template'] ?? [])
            ->filter(fn ($r) => RecordTypes::get((string) ($r['type'] ?? '')))
            ->mapWithKeys(fn ($r) => [$r['type'] => ['enabled' => (bool) $r['enabled'], 'frequency' => $r['frequency'], 'grace_days' => (int) $r['grace_days']]])
            ->all();

        app(ProjectStandards::class)->saveCompany(auth()->user()->company, $data);

        Notification::make()->success()->title('Project standards saved')->send();
    }
}
