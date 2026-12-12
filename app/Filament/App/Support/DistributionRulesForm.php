<?php

namespace App\Filament\App\Support;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Transmittal;
use App\Services\ProjectStandards;
use Filament\Forms;
use Filament\Schemas\Components\Grid;

/** Distribution rule fields, shared by Setup → Workflows & responsibilities and a project's Settings. */
class DistributionRulesForm
{
    /** @return list<\Filament\Schemas\Components\Component> */
    public static function fields(Company|CdeProject|null $scope, string $prefix = '', ?\Closure $visible = null): array
    {
        $roles = app(ProjectStandards::class)->roleOptions($scope);
        unset($roles['auditor']);

        $rows = collect(ProjectStandards::DISTRIBUTION_DEFAULTS)->keys()->map(fn ($purpose) => Grid::make(4)->schema([
            Forms\Components\CheckboxList::make("{$prefix}distribution.{$purpose}.roles")
                ->label(Transmittal::$purposes[$purpose] ?? $purpose)
                ->options($roles)->columns(3)->columnSpan(3),
            Forms\Components\TextInput::make("{$prefix}distribution.{$purpose}.days")
                ->label('Days to reply')->numeric()->minValue(0)->maxValue(365)
                ->placeholder(in_array($purpose, ['for_review', 'for_approval'], true) ? 'Review period' : 'No reply needed')
                ->columnSpan(1),
        ])->visible($visible ?? true))->all();

        $triggers = collect(ProjectStandards::DISTRIBUTION_TRIGGER_STATUSES)->map(fn ($label, $status) => Forms\Components\Select::make("{$prefix}distribution_triggers.{$status}")
            ->label("When a document becomes \"{$label}\"")
            ->options(collect(Transmittal::$purposes)->except('as_requested')->map(fn ($l) => "Send it out {$l}")->all())
            ->placeholder('Do nothing (send manually)')->native(false))->values()->all();

        return [...$rows, Grid::make(3)->schema($triggers)->visible($visible ?? true)];
    }

    /** Form state from saved rules. */
    public static function fill(array $standards): array
    {
        return [
            'distribution' => $standards['distribution'] ?? ProjectStandards::DISTRIBUTION_DEFAULTS,
            'distribution_triggers' => $standards['distribution_triggers'] ?? [],
        ];
    }
}
