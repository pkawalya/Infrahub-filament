<?php

namespace App\Filament\Admin\Widgets;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Module;
use App\Models\Subscription;
use App\Models\User;
use Filament\Widgets\Widget;

class PlatformOverview extends Widget
{
    protected string $view = 'filament.admin.widgets.platform-overview';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $totalCompanies = Company::count();
        $activeCompanies = Company::where('is_active', true)->count();
        $trialCompanies = Company::where('is_trial', true)->count();
        $pendingCompanies = Company::where('is_active', false)->where('is_trial', false)->count();

        $totalUsers = User::count();
        $totalProjects = CdeProject::count();
        $activeProjects = CdeProject::where('status', 'active')->count();
        $activePlans = Subscription::where('is_active', true)->count();
        $activeModules = Module::where('is_active', true)->count();
        $totalModules = Module::count();

        $mrr = Company::join('subscriptions', 'companies.subscription_id', '=', 'subscriptions.id')
            ->where('companies.is_active', true)
            ->sum('subscriptions.monthly_price');

        return [
            'stats' => [
                'companies' => [
                    'total' => $totalCompanies,
                    'active' => $activeCompanies,
                    'trial' => $trialCompanies,
                    'pending' => $pendingCompanies,
                ],
                'users' => [
                    'total' => $totalUsers,
                ],
                'revenue' => [
                    'mrr' => '$' . number_format((float) $mrr, 2),
                    'plans' => $activePlans,
                ],
                'projects' => [
                    'active' => $activeProjects,
                    'total' => $totalProjects,
                ],
                'modules' => [
                    'active' => $activeModules,
                    'total' => $totalModules,
                ],
            ],
        ];
    }
}
