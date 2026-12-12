<?php

namespace App\Filament\App\Support;

use App\Models\ProjectObligation;
use App\Services\Obligations\RecordTypes;
use App\Services\ProjectStandards;
use Filament\Forms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * Project → Settings → Standards. Each section follows the company standard
 * (Setup → Project standards) until "Set for this project only" is switched
 * on; it is then pre-filled with the company's values to adjust for this
 * project. Stored in cde_projects.standards; resolved by ProjectStandards.
 */
class ProjectStandardsTab
{
    public static function make(): Tab
    {
        return Tab::make('Standards')
            ->icon('heroicon-o-scale')
            ->schema([
                static::contract(),
                static::calendar(),
                static::records(),
                static::routes(),
                static::distribution(),
                static::notifications(),
            ]);
    }

    protected static function company(): array
    {
        return app(ProjectStandards::class)->company(auth()->user()?->company);
    }

    /**
     * "Set for this project only" — off (the default, also when nothing was
     * ever saved) means the section follows the company standard. Switching
     * it on pre-fills the section with the company's values to adjust.
     */
    protected static function follow(string $section, string $summary, \Closure $prefill): Forms\Components\Toggle
    {
        return Forms\Components\Toggle::make("standards.own_{$section}")
            ->label('Set for this project only')
            ->helperText($summary)
            ->live()
            ->afterStateUpdated(fn ($state, $set) => $state ? $prefill($set) : null);
    }

    protected static function overriding(string $section): \Closure
    {
        return fn ($get) => (bool) $get("standards.own_{$section}");
    }

    protected static function contract(): Section
    {
        $c = static::company();
        $summary = (ProjectStandards::CONTRACT_FORMS[$c['contract_form']]['label'] ?? '—')
            .' · RFI '.$c['time_limits']['rfi_response'].'d · Submittal '.$c['time_limits']['submittal_review'].'d · Claim notice '.$c['time_limits']['claim_notice'].'d';

        $fillLimits = fn ($set, array $limits) => collect($limits)->each(fn ($days, $key) => $set("standards.time_limits.{$key}", $days));

        return Section::make('Contract and time limits')
            ->description('Sets default due dates for new RFIs, submittals and NCRs on this project.')
            ->schema([
                static::follow('contract', "Company standard: {$summary}", function ($set) use ($c, $fillLimits) {
                    $set('standards.contract_form', $c['contract_form']);
                    $fillLimits($set, $c['time_limits']);
                }),
                Forms\Components\Select::make('standards.contract_form')->label('Contract form')
                    ->options(collect(ProjectStandards::CONTRACT_FORMS)->map(fn ($f) => $f['label']))
                    ->live()
                    ->afterStateUpdated(fn ($state, $set) => $fillLimits($set, ProjectStandards::CONTRACT_FORMS[$state]['limits'] ?? []))
                    ->helperText('Typical values for the form — check them against this contract\'s Particular Conditions / Contract Data.')
                    ->visible(static::overriding('contract')),
                ...collect(ProjectStandards::TIME_LIMITS)->map(fn ($meta, $key) => Forms\Components\TextInput::make("standards.time_limits.{$key}")
                    ->label($meta['label'])->helperText($meta['hint'])->numeric()->minValue(0)->maxValue(365)->suffix('days')
                    ->visible(static::overriding('contract')))->values()->all(),
            ])->columns(2);
    }

    protected static function calendar(): Section
    {
        $c = static::company();
        $days = collect($c['working_days'])->map(fn ($d) => ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$d] ?? $d)->implode(', ');

        return Section::make('Working calendar')
            ->description('Daily required records are only expected on working days. Company public holidays always apply.')
            ->schema([
                static::follow('calendar', "Company working days: {$days}", fn ($set) => $set('standards.working_days', $c['working_days'])),
                Forms\Components\CheckboxList::make('standards.working_days')->label('Working days on this site')
                    ->options([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'])
                    ->columns(7)
                    ->visible(static::overriding('calendar')),
                Forms\Components\Repeater::make('standards.extra_holidays')->label('Site non-working days')
                    ->helperText('Shutdowns, local holidays — added to the company\'s public holidays for this project only.')
                    ->schema([
                        Forms\Components\DatePicker::make('date')->required(),
                        Forms\Components\TextInput::make('name')->required()->maxLength(80)->placeholder('Christmas shutdown'),
                    ])
                    ->columns(2)->defaultItems(0)->addActionLabel('Add a non-working day')->collapsible()
                    ->itemLabel(fn (array $state) => trim(($state['date'] ?? '').' '.($state['name'] ?? '')) ?: null),
            ]);
    }

    protected static function records(): Section
    {
        $c = static::company();
        $on = collect($c['records_template'])->filter(fn ($r) => $r['enabled'] ?? false)->keys()
            ->map(fn ($k) => RecordTypes::get($k)['label'] ?? $k)->implode(', ');

        return Section::make('Required records template')
            ->description('What "Standard setup" on the Data health page adds for this project.')
            ->schema([
                static::follow('records', 'Company template: '.($on ?: 'nothing switched on'),
                    fn ($set) => $set('standards.records_template', ProjectStandards::templateRows($c['records_template']))),
                Forms\Components\Repeater::make('standards.records_template')->hiddenLabel()
                    ->schema([
                        Forms\Components\Hidden::make('type'),
                        Forms\Components\Toggle::make('enabled')->label(fn ($get) => RecordTypes::get((string) $get('type'))['label'] ?? $get('type'))->inline(false),
                        Forms\Components\Select::make('frequency')->options(ProjectObligation::FREQUENCIES)->required(),
                        Forms\Components\TextInput::make('grace_days')->label('Days allowed after the period')->numeric()->minValue(0)->maxValue(31)->required(),
                    ])
                    ->columns(3)->addable(false)->deletable(false)->reorderable(false)
                    ->visible(static::overriding('records')),
            ]);
    }

    protected static function routes(): Section
    {
        $c = static::company();
        $choices = ProjectStandards::routeChoices(auth()->user()?->company);
        $summary = collect(ProjectStandards::ROUTES)->map(fn ($r, $type) => $r['label'].' → '
            .collect($c['routes'][$type] ?? [])->map(fn ($role) => $choices[$role] ?? $role)->unique()->implode(' / '))->implode(' · ');

        return Section::make('Review routing')
            ->description('Who acts next at each stage of RFIs, submittals, NCRs, variations and claims (ball-in-court). Groups from Data health can be chosen too.')
            ->schema([
                static::follow('routes', "Company routing (Setup → Workflows & responsibilities): {$summary}",
                    fn ($set) => $set('standards.routes', $c['routes'])),
                ...collect(ProjectStandards::ROUTES)->flatMap(fn ($route, $type) => collect($route['stages'])->map(
                    fn ($stage, $key) => Forms\Components\Select::make("standards.routes.{$type}.{$key}")
                        ->label($route['label'].' — '.$stage['label'])
                        // On a saved project its groups can be chosen too ("Group: QA team").
                        ->options(fn (?\App\Models\CdeProject $record) => $record ? ProjectStandards::projectRouteChoices($record) : $choices)
                        ->native(false)
                        ->visible(static::overriding('routes'))
                )->values())->all(),
            ])->columns(2);
    }

    protected static function distribution(): Section
    {
        $c = static::company();
        $roles = app(ProjectStandards::class)->roleOptions(auth()->user()?->company);
        $summary = collect($c['distribution'])->filter(fn ($r) => $r['roles'])
            ->map(fn ($r, $p) => (\App\Models\Transmittal::$purposes[$p] ?? $p).' → '.collect($r['roles'])->map(fn ($x) => $roles[$x] ?? $x)->implode(', '))->implode(' · ');

        return Section::make('Document distribution')
            ->description('Which parties receive documents issued for each purpose, and whether documents go out automatically when they reach a status.')
            ->schema([
                static::follow('distribution', "Company rules (Setup → Workflows & responsibilities): {$summary}", function ($set) use ($c) {
                    $set('standards.distribution', $c['distribution']);
                    $set('standards.distribution_triggers', $c['distribution_triggers']);
                }),
                ...\App\Filament\App\Support\DistributionRulesForm::fields(auth()->user()?->company, 'standards.', static::overriding('distribution')),
            ])->collapsible();
    }

    protected static function notifications(): Section
    {
        $c = static::company();
        $summary = ($c['role_labels'] === 'iso19650' ? 'ISO 19650 role names' : 'Plain role names')
            .' · missed-record alerts '.($c['notify_missed'] ? 'on' : 'off');

        return Section::make('Names and notifications')
            ->schema([
                static::follow('notifications', "Company standard: {$summary}", function ($set) use ($c) {
                    $set('standards.role_labels', $c['role_labels']);
                    $set('standards.notify_missed', (bool) $c['notify_missed']);
                    $set('standards.notify_project_manager', (bool) $c['notify_project_manager']);
                }),
                Forms\Components\Radio::make('standards.role_labels')->label('Party role names')
                    ->options(['plain' => 'Plain (Client, Consultant, Main contractor…)', 'iso19650' => 'ISO 19650 (Appointing party, Lead appointed party…)'])
                    ->visible(static::overriding('notifications')),
                Forms\Components\Toggle::make('standards.notify_missed')->label('Notify the responsible party when a required record is missing')
                    ->visible(static::overriding('notifications')),
                Forms\Components\Toggle::make('standards.notify_project_manager')->label('Also notify the project manager')
                    ->visible(static::overriding('notifications')),
            ]);
    }
}
