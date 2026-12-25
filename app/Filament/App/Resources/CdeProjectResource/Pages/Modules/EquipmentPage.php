<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages\Modules;

use App\Filament\App\Concerns\ExportsTableCsv;
use App\Filament\App\Resources\CdeProjectResource\Pages\BaseModulePage;
use App\Models\Asset;
use App\Models\EquipmentAllocation;
use App\Models\EquipmentFuelLog;
use App\Support\CurrencyHelper;
use Filament\Actions;
use Filament\Forms;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class EquipmentPage extends BaseModulePage implements HasTable
{
    use ExportsTableCsv, InteractsWithTable;

    protected static string $moduleCode = 'equipment';

    protected static ?string $title = 'Plant & Equipment';

    protected string $view = 'filament.app.pages.modules.equipment';

    protected static ?string $navigationLabel = 'Equipment';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected function pid(): int
    {
        return $this->record->id;
    }

    protected function cid(): int
    {
        return $this->record->company_id;
    }

    public function getStats(): array
    {
        $pid = $this->pid();
        $cid = $this->cid();

        $allocAgg = EquipmentAllocation::where('cde_project_id', $pid)->toBase()
            ->selectRaw("COUNT(*) AS total, SUM(status = 'active') AS active_count, SUM(CASE WHEN status = 'active' THEN daily_rate ELSE 0 END) AS active_daily_rate")
            ->first();
        $totalAllocations = (int) ($allocAgg->total ?? 0);
        $activeCount = (int) ($allocAgg->active_count ?? 0);
        $totalDailyRate = (float) ($allocAgg->active_daily_rate ?? 0);

        $fuelAgg = EquipmentFuelLog::where('cde_project_id', $pid)
            ->whereMonth('log_date', now()->month)
            ->whereYear('log_date', now()->year)
            ->toBase()
            ->selectRaw('COALESCE(SUM(total_cost), 0) AS total_cost, COALESCE(SUM(liters), 0) AS total_liters')
            ->first();
        $fuelThisMonth = (float) ($fuelAgg->total_cost ?? 0);
        $fuelLitersMonth = (float) ($fuelAgg->total_liters ?? 0);

        return [
            [
                'label' => 'Active Equipment',
                'value' => $activeCount,
                'sub' => $totalAllocations.' total allocations',
                'sub_type' => 'neutral',
                'icon_svg' => \Illuminate\Support\Facades\Blade::render('<x-heroicon-o-truck class="w-5 h-5 text-violet-600 dark:text-violet-400" />'),
                'icon_bg' => '#ede9fe',
                'primary' => true,
            ],
            [
                'label' => 'Daily Rate Total',
                'value' => CurrencyHelper::format($totalDailyRate, 0),
                'sub' => 'For active allocations',
                'sub_type' => 'neutral',
                'icon_svg' => \Illuminate\Support\Facades\Blade::render('<x-heroicon-o-currency-dollar class="w-5 h-5 text-emerald-600 dark:text-emerald-400" />'),
                'icon_bg' => '#d1fae5',
                'primary' => false,
            ],
            [
                'label' => 'Fuel Cost (MTD)',
                'value' => CurrencyHelper::format($fuelThisMonth, 0),
                'sub' => number_format($fuelLitersMonth, 0).' liters consumed',
                'sub_type' => 'neutral',
                'icon_svg' => \Illuminate\Support\Facades\Blade::render('<x-heroicon-o-fire class="w-5 h-5 text-orange-600 dark:text-orange-400" />'),
                'icon_bg' => '#ffedd5',
                'primary' => false,
            ],
        ];
    }

    public function getHeaderActions(): array
    {
        $pid = $this->pid();
        $cid = $this->cid();

        return [
            Actions\Action::make('allocateEquipment')
                ->label('Allocate Equipment')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->form([
                    Forms\Components\Select::make('asset_id')
                        ->label('Equipment')
                        ->options(fn () => Asset::where('company_id', $cid)->pluck('name', 'id'))
                        ->searchable()->preload()->required()
                        ->createOptionForm([
                            Forms\Components\TextInput::make('name')->required()->maxLength(255),
                            Forms\Components\TextInput::make('asset_tag')->label('Asset Tag')->maxLength(100),
                            Forms\Components\TextInput::make('serial_number')->maxLength(100),
                            Forms\Components\Select::make('status')
                                ->options(['available' => 'Available', 'in_use' => 'In Use', 'maintenance' => 'Maintenance'])
                                ->default('available'),
                        ])
                        ->createOptionUsing(function (array $data) use ($cid): int {
                            return Asset::create(array_merge($data, [
                                'company_id' => $cid,
                                'condition' => 'good',
                            ]))->id;
                        }),
                    Forms\Components\Select::make('operator_id')
                        ->label('Operator')
                        ->options(fn () => \App\Models\User::memberOf($cid)->pluck('name', 'id'))
                        ->searchable()->preload(),
                    Forms\Components\DatePicker::make('start_date')->default(now())->required(),
                    Forms\Components\DatePicker::make('end_date'),
                    Forms\Components\TextInput::make('daily_rate')->numeric()
                        ->prefix(fn () => CurrencyHelper::prefix())->suffix(fn () => CurrencyHelper::suffix()),
                    Forms\Components\Textarea::make('notes')->rows(2),
                ])
                ->action(function (array $data) use ($pid, $cid) {
                    EquipmentAllocation::create(array_merge($data, [
                        'company_id' => $cid,
                        'cde_project_id' => $pid,
                        'status' => 'active',
                        'created_by' => auth()->id(),
                    ]));
                }),

            Actions\Action::make('logFuel')
                ->label('Log Fuel')
                ->icon('heroicon-o-fire')
                ->color('warning')
                ->form([
                    Forms\Components\Select::make('asset_id')
                        ->label('Equipment')
                        ->options(fn () => Asset::where('company_id', $cid)->pluck('name', 'id'))
                        ->searchable()->preload()->required()
                        ->createOptionForm([
                            Forms\Components\TextInput::make('name')->required()->maxLength(255),
                            Forms\Components\TextInput::make('asset_tag')->label('Asset Tag')->maxLength(100),
                            Forms\Components\TextInput::make('serial_number')->maxLength(100),
                        ])
                        ->createOptionUsing(function (array $data) use ($cid): int {
                            return Asset::create(array_merge($data, [
                                'company_id' => $cid,
                                'status' => 'available',
                                'condition' => 'good',
                            ]))->id;
                        }),
                    Forms\Components\DatePicker::make('log_date')->default(now())->required(),
                    Forms\Components\TextInput::make('liters')->numeric()->suffix('L')->required(),
                    Forms\Components\TextInput::make('cost_per_liter')->numeric()
                        ->prefix(fn () => CurrencyHelper::prefix()),
                    Forms\Components\TextInput::make('total_cost')->numeric()
                        ->prefix(fn () => CurrencyHelper::prefix()),
                    Forms\Components\TextInput::make('meter_reading')->numeric()->suffix('hrs/km'),
                    Forms\Components\TextInput::make('filled_by'),
                ])
                ->action(function (array $data) use ($pid, $cid) {
                    EquipmentFuelLog::create(array_merge($data, [
                        'company_id' => $cid,
                        'cde_project_id' => $pid,
                        'created_by' => auth()->id(),
                    ]));
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $this->guardTable($this->moduleTable($table));
    }

    private function moduleTable(Table $table): Table
    {
        $pid = $this->pid();

        return $table
            ->query(EquipmentAllocation::query()->where('cde_project_id', $pid)->with(['asset', 'operator']))
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->columns([
                Tables\Columns\TextColumn::make('asset.name')->label('Equipment')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('operator.name')->label('Operator')->placeholder('—'),
                Tables\Columns\TextColumn::make('start_date')->date('M d')->sortable(),
                Tables\Columns\TextColumn::make('end_date')->date('M d')->placeholder('Ongoing'),
                Tables\Columns\TextColumn::make('daily_rate')->formatStateUsing(CurrencyHelper::formatter())->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success', 'completed' => 'info', default => 'gray'
                    }),
            ])
            ->defaultSort('start_date', 'desc')
            ->recordActions([
                Actions\EditAction::make()
                    ->visible(fn () => $this->canOnProject())
                    ->form([
                        Forms\Components\Select::make('status')
                            ->options(['active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'])->required(),
                        Forms\Components\DatePicker::make('end_date'),
                        Forms\Components\Textarea::make('notes')->rows(2),
                    ]),
                Actions\DeleteAction::make()
                    ->visible(fn () => $this->canOnProject()),
            ])
            ->emptyStateHeading('No equipment allocated')
            ->emptyStateDescription('Allocate equipment to this project to track utilization and fuel logs.')
            ->emptyStateIcon('heroicon-o-truck');
    }
}
