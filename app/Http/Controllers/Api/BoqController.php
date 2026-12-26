<?php

namespace App\Http\Controllers\Api;

use App\Models\Boq;
use App\Models\CdeProject;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BoqController extends BaseApiController
{
    public function index(Request $request, CdeProject $project): JsonResponse
    {
        $this->requireOpenProject($request, $project);
        $this->requireOnProject($request, $project, 'see_boq');

        $query = $project->boqs()
            ->with(['contract:id,contract_number,title', 'creator:id,name'])
            ->withCount('items');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('contract_id')) {
            $query->where('contract_id', $request->contract_id);
        }
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('boq_number', 'like', "%{$request->search}%");
            });
        }

        return $this->paginated(
            $query->orderBy('created_at', 'desc')->paginate($this->perPage($request))
        );
    }

    public function show(Request $request, CdeProject $project, Boq $boq): JsonResponse
    {
        $this->requireOpenProject($request, $project);
        $this->requireOnProject($request, $project, 'see_boq');
        $this->authorizeBoq($project, $boq);

        $boq->load([
            'contract:id,contract_number,title',
            'creator:id,name',
            'items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
        ]);

        $budgetedTotal = round((float) $boq->items->sum(fn ($item) => (float) $item->quantity * (float) $item->unit_rate), 2);
        $actualTotal = round((float) $boq->items->sum(fn ($item) => (float) $item->actual_cost), 2);
        $varianceAmount = round($actualTotal - $budgetedTotal, 2);
        $variancePercent = $budgetedTotal > 0 ? round(($varianceAmount / $budgetedTotal) * 100, 2) : 0.0;

        $itemsOverBudget = $boq->items->filter(fn ($item) => (float) $item->variance_percent >= 5)->count();
        $itemsUnderBudget = $boq->items->filter(
            fn ($item) => ((float) $item->actual_quantity > 0 || (float) $item->actual_cost > 0)
                && (float) $item->variance_percent <= -5
        )->count();

        $unacknowledgedAlerts = $boq->varianceAlerts()->where('is_acknowledged', false)->count();

        return $this->success([
            ...$boq->toArray(),
            'variance_summary' => [
                'budgeted_total' => $budgetedTotal,
                'actual_total' => $actualTotal,
                'variance_amount' => $varianceAmount,
                'variance_percent' => $variancePercent,
                'items_count' => $boq->items->count(),
                'items_over_budget' => $itemsOverBudget,
                'items_under_budget' => $itemsUnderBudget,
                'unacknowledged_alerts' => $unacknowledgedAlerts,
            ],
        ]);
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

    private function authorizeBoq(CdeProject $project, Boq $boq): void
    {
        if ((int) $boq->cde_project_id !== (int) $project->id) {
            abort(404, 'BOQ not found in this project');
        }
    }
}
