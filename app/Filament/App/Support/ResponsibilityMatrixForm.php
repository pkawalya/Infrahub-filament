<?php

namespace App\Filament\App\Support;

use App\Models\ProjectParty;
use App\Services\ProjectResponsibilityMatrix as Matrix;
use Filament\Forms;
use Filament\Schemas\Components\Section;

/**
 * The responsibility matrix as a form: per party role, what it may see and what
 * it may do. Used for the company default and for one project.
 */
class ResponsibilityMatrixForm
{
    /** @param  array<string, string>  $roles  role => label */
    public static function fields(array $roles, bool $auditorSees = false): array
    {
        $fields = [];
        foreach (array_keys(ProjectParty::ROLES) as $role) {
            $auditor = $role === 'auditor';
            $fields[] = Section::make($roles[$role] ?? ProjectParty::ROLES[$role])
                ->description(match (true) {
                    $auditor && $auditorSees => 'Always read-only. Tick the money permissions when this project has a funder who is entitled to see its finances.',
                    $auditor => 'Always read-only, without the finances. A project can open them for a funder on its Data health page.',
                    default => null,
                })
                ->schema([
                    Forms\Components\CheckboxList::make("see.{$role}")->label('Can see')
                        ->options($auditor ? array_intersect_key(Matrix::SEES, array_flip(Matrix::AUDITOR_SEES)) : Matrix::SEES)
                        ->columns(3)->disabled($auditor && ! $auditorSees),
                    Forms\Components\CheckboxList::make("do.{$role}")->label('Can do')
                        ->options(Matrix::CAPABILITIES)->columns(3)->bulkToggleable()
                        ->hidden($auditor),
                ])->compact()->collapsible();
        }

        return $fields;
    }

    /** Matrix => form state. */
    public static function state(array $matrix): array
    {
        $on = fn (array $caps, array $list) => array_values(array_intersect(array_keys($list), array_keys(array_filter($caps))));

        return [
            'see' => array_map(fn ($caps) => $on($caps, Matrix::SEES), $matrix),
            'do' => array_map(fn ($caps) => $on($caps, Matrix::CAPABILITIES), $matrix),
        ];
    }

    /** Form state => matrix to save. */
    public static function matrix(array $data, bool $auditorSees = false): array
    {
        $matrix = [];
        foreach (array_keys(ProjectParty::ROLES) as $role) {
            if ($role === 'auditor') {
                if ($auditorSees) {
                    $matrix[$role] = collect(Matrix::AUDITOR_SEES)->mapWithKeys(fn ($cap) => [$cap => in_array($cap, $data['see'][$role] ?? [], true)])->all();
                }

                continue;
            }
            $on = [...($data['see'][$role] ?? []), ...($data['do'][$role] ?? [])];
            $matrix[$role] = collect(Matrix::ALL)->map(fn ($label, $cap) => in_array($cap, $on, true))->all();
        }

        return $matrix;
    }
}
