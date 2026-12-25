<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\CrewAttendanceResource;
use App\Filament\App\Resources\EquipmentAllocations\EquipmentAllocationResource;
use App\Filament\App\Resources\EquipmentFuelLogs\EquipmentFuelLogResource;
use App\Support\CurrencyHelper;
use Filament\Widgets\Widget;

class ContractorOverviewWidget extends Widget
{
    protected string $view = 'filament.app.widgets.contractor-overview';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    public function getViewData(): array
    {
        $cid = auth()->user()?->company_id;
        $today = now()->toDateString();

        $data = \DB::selectOne("
            SELECT
                (SELECT COUNT(*) FROM assets WHERE company_id = ? AND status = 'available') as idle_equipment,
                (SELECT COUNT(*) FROM tenders WHERE company_id = ? AND status IN ('identified','preparing') AND deleted_at IS NULL) as pipeline_tenders,
                (SELECT COUNT(*) FROM tenders WHERE company_id = ? AND status = 'submitted' AND deleted_at IS NULL) as submitted_tenders,
                (SELECT COALESCE(SUM(bid_amount), 0) FROM tenders WHERE company_id = ? AND status IN ('identified','preparing','submitted','shortlisted') AND deleted_at IS NULL) as pipeline_value,
                (SELECT COUNT(*) FROM tenders WHERE company_id = ? AND status = 'awarded' AND deleted_at IS NULL) as won_tenders,
                (SELECT COUNT(*) FROM subcontractors WHERE company_id = ? AND status = 'active' AND deleted_at IS NULL AND (insurance_expiry IS NOT NULL AND insurance_expiry < DATE_ADD(?, INTERVAL 30 DAY))) as expiring_subs,
                (SELECT COUNT(*) FROM worker_certifications WHERE company_id = ? AND expiry_date IS NOT NULL AND expiry_date < DATE_ADD(?, INTERVAL 30 DAY)) as expiring_certs
        ", [$cid, $cid, $cid, $cid, $cid, $cid, $today, $cid, $today]);

        // Plant, fuel and attendance of the projects this person may open.
        $fuel = EquipmentFuelLogResource::getEloquentQuery()->whereYear('log_date', now()->year)->whereMonth('log_date', now()->month)->sum('total_cost');
        $crew = CrewAttendanceResource::getEloquentQuery()->whereDate('attendance_date', $today)->toBase()
            ->selectRaw("COALESCE(SUM(status = 'present'), 0) as present_count, COALESCE(SUM(status = 'absent'), 0) as absent_count")->first();

        return [
            'equipment' => [
                'active' => (int) EquipmentAllocationResource::getEloquentQuery()->where('status', 'active')->count(),
                'idle' => (int) $data->idle_equipment,
                'fuel_cost' => CurrencyHelper::format((float) $fuel, 0),
            ],
            'tenders' => [
                'pipeline' => (int) $data->pipeline_tenders,
                'submitted' => (int) $data->submitted_tenders,
                'won' => (int) $data->won_tenders,
                'pipeline_value' => CurrencyHelper::format((float) $data->pipeline_value, 0),
            ],
            'crew' => [
                'present' => (int) $crew->present_count,
                'absent' => (int) $crew->absent_count,
            ],
            'compliance' => [
                'expiring_subs' => (int) $data->expiring_subs,
                'expiring_certs' => (int) $data->expiring_certs,
            ],
        ];
    }
}
