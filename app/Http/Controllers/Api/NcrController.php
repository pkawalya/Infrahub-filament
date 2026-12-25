<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeProject;
use App\Models\Ncr;
use App\Services\ProjectResponsibilityMatrix;
use App\Support\RecordNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NcrController extends BaseApiController
{
    public function index(Request $request, CdeProject $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $query = $project->ncrs()->with(['reporter:id,name', 'assignee:id,name', 'document:id,document_number,title']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('severity')) {
            $query->where('severity', $request->severity);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', "%{$request->search}%")
                    ->orWhere('ncr_number', 'like', "%{$request->search}%");
            });
        }

        return $this->paginated(
            $query->orderBy('created_at', 'desc')->paginate($this->perPage($request))
        );
    }

    public function store(Request $request, CdeProject $project): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'report_ncr');

        $data = $request->validate([
            'ncr_number' => ['nullable', 'string', 'max:50', Rule::unique('ncrs')->where('company_id', $project->company_id)],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'nullable|string|in:'.implode(',', array_keys(Ncr::$types)),
            'severity' => 'nullable|string|in:'.implode(',', array_keys(Ncr::$severities)),
            'assigned_to' => ['nullable', 'integer', $this->teamMemberOf($project)],
            'due_date' => 'nullable|date',
            'cde_document_id' => ['nullable', 'integer', $this->documentOf($project)],
        ]);

        $ncr = DB::transaction(fn () => Ncr::create([
            ...$data,
            'ncr_number' => $data['ncr_number'] ?? RecordNumber::next(Ncr::class, 'ncr_number', 'NCR-', $project->company_id, pad: 4),
            'company_id' => $request->user()->company_id,
            'cde_project_id' => $project->id,
            'reported_by' => $request->user()->id,
            'type' => $data['type'] ?? 'product',
            'severity' => $data['severity'] ?? 'minor',
            'status' => 'open',
        ]));

        return $this->success($ncr, 'NCR created', 201);
    }

    public function show(Request $request, CdeProject $project, Ncr $ncr): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->authorizeNcr($project, $ncr);

        return $this->success($ncr->load(['reporter:id,name', 'assignee:id,name', 'verifier:id,name', 'document:id,document_number,title']));
    }

    public function update(Request $request, CdeProject $project, Ncr $ncr): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'action_ncr');
        $this->authorizeNcr($project, $ncr);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'type' => 'sometimes|string|in:'.implode(',', array_keys(Ncr::$types)),
            'severity' => 'sometimes|string|in:'.implode(',', array_keys(Ncr::$severities)),
            'assigned_to' => ['nullable', 'integer', $this->teamMemberOf($project)],
            'due_date' => 'nullable|date',
            'cde_document_id' => ['nullable', 'integer', $this->documentOf($project)],
            'root_cause' => 'nullable|string',
            'corrective_action' => 'nullable|string',
            'preventive_action' => 'nullable|string',
        ]);

        if ($ncr->isLocked()) {
            return $this->error('A closed NCR cannot be changed.', 422);
        }

        $ncr->update($data);

        return $this->success($ncr->fresh(), 'NCR updated');
    }

    public function destroy(Request $request, CdeProject $project, Ncr $ncr): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'verify_ncr');
        $this->authorizeNcr($project, $ncr);

        if ($ncr->isLocked()) {
            return $this->error('A closed NCR cannot be deleted.', 422);
        }

        $ncr->delete();

        return $this->success(message: 'NCR deleted');
    }

    public function investigate(Request $request, CdeProject $project, Ncr $ncr): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'action_ncr');
        $this->authorizeNcr($project, $ncr);

        $data = $request->validate([
            'root_cause' => 'required|string',
        ]);

        return $this->moveOn($ncr, 'open', 'investigating', $data, 'NCR investigation started');
    }

    public function proposeCorrectiveAction(Request $request, CdeProject $project, Ncr $ncr): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'action_ncr');
        $this->authorizeNcr($project, $ncr);

        $data = $request->validate([
            'corrective_action' => 'required|string',
            'preventive_action' => 'nullable|string',
        ]);

        return $this->moveOn($ncr, 'investigating', 'corrective_action', $data, 'Corrective action proposed');
    }

    public function verify(Request $request, CdeProject $project, Ncr $ncr): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'verify_ncr');
        $this->authorizeNcr($project, $ncr);

        $data = $request->validate([
            'verification_notes' => 'required|string',
        ]);

        return $this->moveOn($ncr, 'corrective_action', 'verified', [
            ...$data,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ], 'NCR verified');
    }

    public function closeNcr(Request $request, CdeProject $project, Ncr $ncr): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'verify_ncr');
        $this->authorizeNcr($project, $ncr);

        $data = $request->validate([
            'closure_notes' => 'required|string',
        ]);

        // Closing also approves a linked document under review, if the person may approve documents.
        $document = $ncr->document;
        $approve = $document?->status === 'under_review'
            && app(ProjectResponsibilityMatrix::class)->can($request->user(), $project, 'approve_document');

        return DB::transaction(function () use ($ncr, $data, $document, $approve) {
            $response = $this->moveOn($ncr, 'verified', 'closed', [...$data, 'closed_at' => now()], 'NCR closed');
            if ($approve && $response->isSuccessful()) {
                $document->transitionTo('approved');
            }

            return $response;
        });
    }

    /** One step of the workflow. Saved in one go: closing locks the record against later changes. */
    private function moveOn(Ncr $ncr, string $from, string $to, array $data, string $message): JsonResponse
    {
        if ($ncr->status !== $from) {
            return $this->error("This NCR is '".Ncr::$statuses[$ncr->status]."'; this step needs it to be '".Ncr::$statuses[$from]."'.", 422);
        }

        $ncr->fill($data)->transitionTo($to);

        return $this->success($ncr->fresh(), $message);
    }

    private function authorizeProject(Request $request, CdeProject $project): void
    {
        if ($project->company_id !== $request->user()->company_id) {
            abort(403, 'Access denied');
        }
    }

    private function authorizeNcr(CdeProject $project, Ncr $ncr): void
    {
        if ($ncr->cde_project_id !== $project->id) {
            abort(404, 'NCR not found in this project');
        }
    }
}
