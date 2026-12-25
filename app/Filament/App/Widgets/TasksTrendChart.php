<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\TaskResource;
use Filament\Widgets\ChartWidget;

class TasksTrendChart extends ChartWidget
{
    protected ?string $heading = 'Tasks Completed (Last 8 Weeks)';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected function getData(): array
    {

        $weeks = collect();
        $created = collect();
        $completed = collect();

        for ($i = 7; $i >= 0; $i--) {
            $start = now()->subWeeks($i)->startOfWeek();
            $end = now()->subWeeks($i)->endOfWeek();
            $label = $start->format('M d');

            $weeks->push($label);
            $created->push(
                TaskResource::getEloquentQuery()
                    ->whereBetween('created_at', [$start, $end])
                    ->count()
            );
            $completed->push(
                TaskResource::getEloquentQuery()
                    ->where('status', 'done')
                    ->whereBetween('updated_at', [$start, $end])
                    ->count()
            );
        }

        return [
            'datasets' => [
                [
                    'label' => 'Created',
                    'data' => $created->toArray(),
                    'borderColor' => '#3b82f6',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.1)',
                    'fill' => true,
                    'tension' => 0.4,
                ],
                [
                    'label' => 'Completed',
                    'data' => $completed->toArray(),
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                    'fill' => true,
                    'tension' => 0.4,
                ],
            ],
            'labels' => $weeks->toArray(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
