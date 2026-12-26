<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeProject;
use App\Models\ChangeOrder;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChangeOrderController extends BaseApiController
{
    public function index(Request $request, CdeProject $project): JsonResponse
    {
        $this->requireOpenProject($request, $project);
        $this->requireOnProject($request, $project, 'see_contracts');

        $query = ChangeOrder::where('cde_project_id', $project->id)
            ->with(['contract:id,contract_number,title', 'requester:id,name', 'approver:id,name']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('contract_id')) {
            $query->where('contract_id', $request->contract_id);
        }
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', "%{$request->search}%")
                    ->orWhere('co_number', 'like', "%{$request->search}%");
            });
        }

        return $this->paginated(
            $query->orderBy('created_at', 'desc')->paginate($this->perPage($request))
        );
    }

    public function show(Request $request, CdeProject $project, ChangeOrder $changeOrder): JsonResponse
    {
        $this->requireOpenProject($request, $project);
        $this->requireOnProject($request, $project, 'see_contracts');
        $this->authorizeChangeOrder($project, $changeOrder);

        return $this->success(
            $changeOrder->load(['contract:id,contract_number,title', 'requester:id,name', 'approver:id,name'])
        );
    }

    protected function requireOnProject(Request $request, ?CdeProject $project, string $capability): void
    {
        $label = ProjectResponsibilityMatrix::ALL[$capability] ?? $capability;

        abort_unless(
            $project && app(ProjectResponsibilityMatrix::class)->can($request->user(), $project, $capability),
            403,
            'Your role on this project does not allow this: '.lcfirst($label).'.'
        );
    }

    private function authorizeChangeOrder(CdeProject $project, ChangeOrder $changeOrder): void
    {
        if ((int) $changeOrder->cde_project_id !== (int) $project->id) {
            abort(404, 'Change order not found in this project');
        }
    }
}
