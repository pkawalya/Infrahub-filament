<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $title = 'Platform Dashboard';

    public function getWidgets(): array
    {
        return [
            // 1. Hero KPIs — executive summary
            Widgets\PlatformOverview::class,

            // 2. Growth & Plan distribution (side by side)
            Widgets\UserGrowthChart::class,
            Widgets\CompaniesByPlanChart::class,

            // 3. Recent company activity
            Widgets\RecentCompaniesTable::class,
        ];
    }

    public function getColumns(): int|array
    {
        return [
            'default' => 1,
            'sm' => 2,
            'lg' => 2,
            'xl' => 2,
        ];
    }
}
