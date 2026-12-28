<?php

namespace App\Http\Controllers\Api;

use App\Models\DailySiteDiary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DailySiteDiaryController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $cid = $request->user()->company_id;
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $diaries = $this->onOpenProjects($request, DailySiteDiary::query())
            ->where('company_id', $cid)
            ->when($request->project_id, fn ($q, $id) => $q->where('cde_project_id', $id))
            ->when($request->status, fn ($q, $s) => $s === 'pending' ? $q->whereNull('approved_by') : $q->whereNotNull('approved_by'))
            ->with(['project:id,name', 'preparer:id,name', 'approver:id,name'])
            ->orderBy('diary_date', 'desc')
            ->paginate($perPage);

        return $this->paginated($diaries);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cde_project_id' => ['required', Rule::exists('cde_projects', 'id')->where('company_id', $request->user()->company_id)],
            'diary_date' => 'required|date',
            'weather' => 'nullable|string|max:50',
            'temperature' => 'nullable|numeric',
            'workforce_own' => 'nullable|integer|min:0',
            'workforce_sub' => 'nullable|integer|min:0',
            'equipment_on_site' => 'nullable|integer|min:0',
            'work_performed' => 'nullable|string',
            'issues_delays' => 'nullable|string',
            'safety_notes' => 'nullable|string',
            'visitor_log' => 'nullable|string',
        ]);

        $data['company_id'] = $request->user()->company_id;
        $data['prepared_by'] = $request->user()->id;
        $this->requireOnProject($request, \App\Models\CdeProject::find($data['cde_project_id']), 'create_record');
        $diary = DailySiteDiary::create($this->columns($data));

        return $this->success($diary->load('project:id,name'), 'Site diary created', 201);
    }

    public function show(Request $request, DailySiteDiary $diary): JsonResponse
    {
        $this->requireOpenRecord($request, $diary);

        return $this->success($diary->load(['project:id,name', 'preparer:id,name', 'approver:id,name']));
    }

    public function update(Request $request, DailySiteDiary $diary): JsonResponse
    {
        $this->requireOpenRecord($request, $diary);
        $this->requireOnProject($request, $diary->project, 'create_record');
        if ($diary->approved_by) {
            return $this->error('Cannot edit an approved diary', 422);
        }

        $data = $request->validate([
            'weather' => 'nullable|string|max:50',
            'temperature' => 'nullable|numeric',
            'workforce_own' => 'nullable|integer|min:0',
            'workforce_sub' => 'nullable|integer|min:0',
            'equipment_on_site' => 'nullable|integer|min:0',
            'work_performed' => 'nullable|string',
            'issues_delays' => 'nullable|string',
            'safety_notes' => 'nullable|string',
        ]);

        $diary->update($this->columns($data));

        return $this->success($diary->fresh());
    }

    /** The API's names for these columns. */
    private function columns(array $data): array
    {
        foreach (['workforce_own' => 'workers_on_site', 'workforce_sub' => 'subcontractor_workers', 'issues_delays' => 'delays', 'safety_notes' => 'safety_observations'] as $name => $column) {
            if (array_key_exists($name, $data)) {
                $data[$column] = $data[$name] ?? (str_starts_with($name, 'workforce') ? 0 : null);
                unset($data[$name]);
            }
        }

        return $data;
    }

    public function approve(Request $request, DailySiteDiary $diary): JsonResponse
    {
        $this->requireOpenRecord($request, $diary);

        $this->requireOnProject($request, $diary->project, 'approve_site_logs');

        if ($diary->approved_by) {
            return $this->error('Already approved', 422);
        }

        $diary->update([
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return $this->success($diary->fresh()->load('approver:id,name'), 'Diary approved');
    }
}
