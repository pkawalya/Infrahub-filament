<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeDocument;
use App\Models\CdeProject;
use App\Services\Documents\DocumentReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentController extends BaseApiController
{
    public function __construct(private DocumentReview $review) {}

    /**
     * GET /api/v1/projects/{project}/documents
     */
    public function index(Request $request, CdeProject $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $query = $project->documents()->with(['folder:id,name', 'uploadedBy:id,name']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('discipline')) {
            $query->where('discipline', $request->discipline);
        }
        if ($request->filled('folder_id')) {
            $query->where('cde_folder_id', $request->folder_id);
        }
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', "%{$request->search}%")
                    ->orWhere('document_number', 'like', "%{$request->search}%");
            });
        }

        $allowedSorts = ['created_at', 'updated_at', 'title', 'document_number', 'status', 'discipline'];
        $sort = in_array($request->sort, $allowedSorts, true) ? $request->sort : 'created_at';
        $direction = strtolower((string) $request->direction) === 'asc' ? 'asc' : 'desc';
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $docs = $query->orderBy($sort, $direction)
            ->paginate($perPage);

        return $this->paginated($docs);
    }

    /**
     * GET /api/v1/documents or /api/v1/drawings
     * Mobile / global list of company documents.
     */
    public function allDocuments(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = $this->onOpenProjects($request, CdeDocument::where('company_id', $user->company_id))
            ->with(['project:id,name,code', 'folder:id,name', 'uploadedBy:id,name']);

        if ($request->filled('project_id')) {
            $query->where('cde_project_id', $request->project_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('discipline')) {
            $query->where('discipline', $request->discipline);
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', "%{$request->search}%")
                    ->orWhere('document_number', 'like', "%{$request->search}%");
            });
        }

        $allowedSorts = ['created_at', 'updated_at', 'title', 'document_number', 'status', 'discipline'];
        $sort = in_array($request->sort, $allowedSorts, true) ? $request->sort : 'created_at';
        $direction = strtolower((string) $request->direction) === 'asc' ? 'asc' : 'desc';
        $perPage = min(max((int) $request->input('per_page', 30), 1), 100);

        $docs = $query->orderBy($sort, $direction)
            ->paginate($perPage);

        return $this->paginated($docs);
    }

    /**
     * POST /api/v1/projects/{project}/documents
     */
    public function store(Request $request, CdeProject $project): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'upload_document');

        $data = $request->validate([
            'document_number' => 'required|string|max:100',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'discipline' => 'nullable|string|max:50',
            'type' => 'nullable|string|max:50',
            'status' => 'nullable|string|in:'.implode(',', array_keys(CdeDocument::$statuses ?? ['draft' => 'Draft'])),
            'revision' => 'nullable|string|max:10',
            'cde_folder_id' => ['nullable', \Illuminate\Validation\Rule::exists('cde_folders', 'id')->where('cde_project_id', $project->id)],
        ]);

        // A document cannot arrive already approved, except from a reviewer.
        if (in_array($data['status'] ?? null, CdeDocument::REVIEWED, true)) {
            $this->requireOnProject($request, $project, 'approve_document');
        }

        $status = $this->review->startingStatus($project, $data['discipline'] ?? null, $data['status'] ?? 'wip', $request->user());
        $doc = CdeDocument::create([
            ...$data,
            'company_id' => $request->user()->company_id,
            'cde_project_id' => $project->id,
            'uploaded_by' => $request->user()->id,
            'status' => $status === 'under_review' ? 'draft' : $status,
        ]);
        if ($status === 'under_review') {
            $this->review->submit($doc, $request->user());
        }

        return $this->success($doc, 'Document created', 201);
    }

    /**
     * GET /api/v1/projects/{project}/documents/{document}
     */
    public function show(Request $request, CdeProject $project, CdeDocument $document): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->authorizeDocument($project, $document);

        return $this->success(
            $document->load(['folder:id,name', 'uploadedBy:id,name'])
        );
    }

    /**
     * PUT /api/v1/projects/{project}/documents/{document}
     */
    public function update(Request $request, CdeProject $project, CdeDocument $document): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'upload_document');
        $this->authorizeDocument($project, $document);
        $this->authorizeCreatorOrAdmin($request, $document);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'discipline' => 'nullable|string|max:50',
            'type' => 'nullable|string|max:50',
            'revision' => 'nullable|string|max:10',
            'cde_folder_id' => ['nullable', \Illuminate\Validation\Rule::exists('cde_folders', 'id')->where('cde_project_id', $project->id)],
        ]);

        $document->update($data);

        return $this->success($document->fresh(), 'Document updated');
    }

    /**
     * DELETE /api/v1/projects/{project}/documents/{document}
     */
    public function destroy(Request $request, CdeProject $project, CdeDocument $document): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'upload_document');
        $this->authorizeDocument($project, $document);
        $this->authorizeCreatorOrAdmin($request, $document);

        $document->delete();

        return $this->success(message: 'Document deleted');
    }

    /* ═══════════════════════════════════════════════════════════
     *  Document Workflow Actions
     * ═══════════════════════════════════════════════════════════ */

    /**
     * POST /api/v1/projects/{project}/documents/{document}/submit-for-review
     *
     * Transition: WIP / Revision → Under Review
     */
    public function submitForReview(Request $request, CdeProject $project, CdeDocument $document): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'upload_document');
        $this->authorizeDocument($project, $document);
        $data = $request->validate(['reviewer_notes' => 'nullable|string|max:1000']);

        $allowedFrom = ['wip', 'draft', 'revision'];
        if (! in_array(CdeDocument::normalizeStatus($document->status), $allowedFrom, true)) {
            return $this->error("Cannot submit document with status '{$document->status}'. Allowed statuses: ".implode(', ', $allowedFrom), 422);
        }
        $this->review->submit($document, $request->user(), $data['reviewer_notes'] ?? null);

        return $this->success($document->fresh(), 'Document submitted for review');
    }

    /**
     * POST /api/v1/projects/{project}/documents/{document}/approve
     *
     * Transition: Under Review → Approved (Published)
     */
    public function approve(Request $request, CdeProject $project, CdeDocument $document): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->authorizeDocument($project, $document);
        $data = $request->validate(['comments' => 'nullable|string|max:2000']);
        if ($refused = $this->mayDecide($request, $document, 'approved')) {
            return $refused;
        }

        if ($next = $this->review->approve($document, $request->user(), $data['comments'] ?? null)) {
            return $this->success($document->fresh(), "Step approved. Next: {$next}");
        }

        return $this->success($document->fresh(), 'Document approved');
    }

    /**
     * POST /api/v1/projects/{project}/documents/{document}/reject
     *
     * Transition: Under Review → Revision (needs rework)
     */
    public function reject(Request $request, CdeProject $project, CdeDocument $document): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->authorizeDocument($project, $document);
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        if ($refused = $this->mayDecide($request, $document, 'rejected')) {
            return $refused;
        }
        $this->review->sendBack($document, $request->user(), $data['reason']);

        return $this->success($document->fresh(), 'Document rejected and sent back for revision');
    }

    /** Who decides depends on the step the document is at (see DocumentReview). */
    private function mayDecide(Request $request, CdeDocument $document, string $what): ?JsonResponse
    {
        if (! $this->review->inReview($document)) {
            return $this->error("Only documents under review can be {$what}. Current status: '{$document->status}'", 422);
        }
        abort_unless($this->review->canAct($document, $request->user()), 403, 'You cannot approve or return this document at its present step.');

        return null;
    }

    /* ─── Authorization helpers ─────────────────────────────── */

    private function authorizeProject(Request $request, CdeProject $project): void
    {
        if ($project->company_id !== $request->user()->company_id) {
            abort(403, 'You do not have access to this project.');
        }
        $this->requireOpenProject($request, $project);
    }

    private function authorizeDocument(CdeProject $project, CdeDocument $document): void
    {
        if ($document->cde_project_id !== $project->id) {
            abort(404, 'Document not found in this project.');
        }
    }

    private function authorizeCreatorOrAdmin(Request $request, CdeDocument $document): void
    {
        $user = $request->user();

        if ($user->isSuperAdmin() || $user->isCompanyAdmin()) {
            return;
        }

        if ((int) $document->uploaded_by !== (int) $user->id) {
            abort(403, 'Only the document creator or a company admin can modify this document.');
        }
    }
}
