<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeProject;
use App\Models\EquipmentAllocation;
use App\Models\EquipmentFuelLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EquipmentController extends BaseApiController
{
    public function allocations(Request $request): JsonResponse
    {
        $cid = $request->user()->company_id;

        $items = $this->onOpenProjects($request, EquipmentAllocation::query())
            ->where('company_id', $cid)
            ->when($request->project_id, fn ($q, $id) => $q->where('cde_project_id', $id))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->with(['asset:id,name', 'operator:id,name', 'project:id,name'])
            ->orderBy('start_date', 'desc')
            ->paginate($request->per_page ?? 20);

        return $this->paginated($items);
    }

    public function storeAllocation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'asset_id' => ['required', 'integer', $this->ownedIn('assets', $request)],
            'cde_project_id' => ['required', 'integer', $this->ownedIn('cde_projects', $request)],
            'operator_id' => ['nullable', 'integer', $this->teamMemberOf($request->user()->company_id)],
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'daily_rate' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $this->requireOnProject($request, CdeProject::find($data['cde_project_id']), 'create_record');
        $data['company_id'] = $request->user()->company_id;
        $data['status'] = 'active';
        $data['created_by'] = $request->user()->id;
        $alloc = EquipmentAllocation::create($data);

        return $this->success($alloc->load('asset:id,name'), 'Equipment allocated', 201);
    }

    public function fuelLogs(Request $request): JsonResponse
    {
        $cid = $request->user()->company_id;

        $logs = $this->onOpenProjects($request, EquipmentFuelLog::query())
            ->where('company_id', $cid)
            ->when($request->project_id, fn ($q, $id) => $q->where('cde_project_id', $id))
            ->when($request->asset_id, fn ($q, $id) => $q->where('asset_id', $id))
            ->with(['asset:id,name'])
            ->orderBy('log_date', 'desc')
            ->paginate($request->per_page ?? 20);

        return $this->paginated($logs);
    }

    public function storeFuelLog(Request $request): JsonResponse
    {
        $data = $request->validate([
            'asset_id' => ['required', 'integer', $this->ownedIn('assets', $request)],
            'cde_project_id' => ['required', 'integer', $this->ownedIn('cde_projects', $request)],
            'log_date' => 'required|date',
            'liters' => 'required|numeric|min:0.1',
            'cost_per_liter' => 'nullable|numeric|min:0',
            'total_cost' => 'nullable|numeric|min:0',
            'meter_reading' => 'nullable|numeric',
            'filled_by' => 'nullable|string|max:255',
        ]);

        $this->requireOnProject($request, CdeProject::find($data['cde_project_id']), 'create_record');
        $data['company_id'] = $request->user()->company_id;
        $data['created_by'] = $request->user()->id;
        if (! isset($data['total_cost']) && isset($data['cost_per_liter'])) {
            $data['total_cost'] = $data['liters'] * $data['cost_per_liter'];
        }

        $log = EquipmentFuelLog::create($data);

        return $this->success($log->load('asset:id,name'), 'Fuel log recorded', 201);
    }
}
