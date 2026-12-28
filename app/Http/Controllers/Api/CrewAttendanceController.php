<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeProject;
use App\Models\CrewAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrewAttendanceController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $cid = $request->user()->company_id;

        $attendance = $this->onOpenProjects($request, CrewAttendance::query())
            ->where('company_id', $cid)
            ->when($request->project_id, fn ($q, $id) => $q->where('cde_project_id', $id))
            ->when($request->date, fn ($q, $d) => $q->whereDate('attendance_date', $d))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->with(['worker:id,name', 'project:id,name'])
            ->orderBy('attendance_date', 'desc')
            ->paginate($request->per_page ?? 30);

        return $this->paginated($attendance);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', $this->teamMemberOf($request->user()->company_id)],
            'cde_project_id' => ['required', 'integer', $this->ownedIn('cde_projects', $request)],
            'attendance_date' => 'required|date',
            'status' => 'required|string|in:present,absent,late,half_day,leave',
            'check_in' => 'nullable|date_format:H:i',
            'check_out' => 'nullable|date_format:H:i',
            'overtime_hours' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $this->requireOnProject($request, CdeProject::find($data['cde_project_id']), 'create_record');
        $data['company_id'] = $request->user()->company_id;
        // The API calls these check_in and check_out; the columns are clock_in and clock_out.
        $data['clock_in'] = $data['check_in'] ?? null;
        $data['clock_out'] = $data['check_out'] ?? null;
        unset($data['check_in'], $data['check_out']);
        $record = CrewAttendance::create($data);

        return $this->success($record->load('worker:id,name'), 'Attendance recorded', 201);
    }

    public function show(Request $request, CrewAttendance $attendance): JsonResponse
    {
        $this->requireOpenRecord($request, $attendance);

        return $this->success($attendance->load(['worker:id,name', 'project:id,name']));
    }

    public function today(Request $request): JsonResponse
    {
        $cid = $request->user()->company_id;

        $attendance = $this->onOpenProjects($request, CrewAttendance::query())
            ->where('company_id', $cid)
            ->whereDate('attendance_date', now())
            ->when($request->project_id, fn ($q, $id) => $q->where('cde_project_id', $id))
            ->with('worker:id,name')
            ->get();

        $summary = [
            'date' => now()->toDateString(),
            'total' => $attendance->count(),
            'present' => $attendance->where('status', 'present')->count(),
            'absent' => $attendance->where('status', 'absent')->count(),
            'late' => $attendance->where('status', 'late')->count(),
            'records' => $attendance,
        ];

        return $this->success($summary);
    }
}
