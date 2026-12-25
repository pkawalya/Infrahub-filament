<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Resources\InvoiceResource;
use App\Filament\App\Resources\TaskResource;
use App\Filament\App\Resources\WorkOrderResource;
use App\Support\CurrencyHelper;
use Filament\Widgets\Widget;

class TenantDashboardOverview extends Widget
{
    protected string $view = 'filament.app.widgets.tenant-overview';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    public function getViewData(): array
    {
        $companyId = auth()->user()?->company_id;
        $now = now();

        // Each tile opens a list, so it counts what the person sees there.
        $projects = CdeProjectResource::getEloquentQuery()->toBase()
            ->selectRaw("COUNT(*) as total_count, COALESCE(SUM(cde_projects.status = 'active'), 0) as active_count")->first();
        $orders = WorkOrderResource::getEloquentQuery()->toBase()->selectRaw("
            COALESCE(SUM(status NOT IN ('completed','cancelled')), 0) as open_count,
            COALESCE(SUM(status = 'completed' AND MONTH(completed_at) = ? AND YEAR(completed_at) = ?), 0) as completed_count
        ", [$now->month, $now->year])->first();
        $tasks = TaskResource::getEloquentQuery()->toBase()->selectRaw("
            COALESCE(SUM(status NOT IN ('done','cancelled')), 0) as open_count,
            COALESCE(SUM(status NOT IN ('done','cancelled') AND due_date < ?), 0) as overdue_count
        ", [$now])->first();

        // Company revenue
        $lastMonth = $now->copy()->startOfMonth()->subMonth();
        $revenue = \DB::selectOne("
            SELECT
                COALESCE(SUM(CASE WHEN MONTH(issue_date) = ? AND YEAR(issue_date) = ? THEN total_amount ELSE 0 END), 0) as current_month,
                COALESCE(SUM(CASE WHEN MONTH(issue_date) = ? AND YEAR(issue_date) = ? THEN total_amount ELSE 0 END), 0) as last_month
            FROM invoices WHERE company_id = ? AND status = 'paid'
              AND issue_date >= ?
        ", [$now->month, $now->year, $lastMonth->month, $lastMonth->year, $companyId, $lastMonth]);

        $monthlyRevenue = (float) $revenue->current_month;
        $lastMonthRevenue = (float) $revenue->last_month;

        $revenueChange = $lastMonthRevenue > 0
            ? round((($monthlyRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100)
            : ($monthlyRevenue > 0 ? 100 : 0);

        return [
            'stats' => [
                'projects' => [
                    'active' => (int) $projects->active_count,
                    'total' => (int) $projects->total_count,
                ],
                'tasks' => [
                    'open' => (int) $tasks->open_count,
                    'overdue' => (int) $tasks->overdue_count,
                ],
                'workOrders' => [
                    'open' => (int) $orders->open_count,
                    'completed' => (int) $orders->completed_count,
                ],
                // Only for those who may open the company's invoices.
                'revenue' => ! InvoiceResource::canViewAny() ? null : [
                    'current' => CurrencyHelper::format($monthlyRevenue, 2),
                    'change' => $revenueChange,
                ],
            ],
        ];
    }
}
