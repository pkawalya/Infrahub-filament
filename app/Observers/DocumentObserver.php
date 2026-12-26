<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\CdeDocument;
use App\Services\ModuleNotificationService;

class DocumentObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(CdeDocument $document): void
    {
        $project = $document->project;
        if (! $project) {
            return;
        }

        $this->tellTeam($document, 'document-created', [
            'document_number' => $document->document_number ?? '',
            'document_title' => $document->title ?? '',
            'project_name' => $project->name ?? '',
            'uploaded_by' => auth()->user()?->name ?? 'System',
        ], \App\Support\RecordUrl::for($document));
    }

    /** A new or replaced file is read in the background, so its text can be searched. */
    public function saved(CdeDocument $document): void
    {
        if ($document->file_path && ($document->wasRecentlyCreated || $document->wasChanged('file_path'))) {
            \App\Jobs\IndexDocumentText::dispatch($document->id)->afterCommit();
        }
    }

    public function updated(CdeDocument $document): void
    {
        if (! $document->isDirty('status')) {
            return;
        }

        $fromStatus = $document->getOriginal('status');
        $newStatus = $document->status;
        $project = $document->project;

        $vars = [
            'document_number' => $document->document_number ?? '',
            'document_title' => $document->title ?? '',
            'project_name' => $project?->name ?? '',
            'from_status' => CdeDocument::$statuses[$fromStatus] ?? $fromStatus,
            'to_status' => CdeDocument::$statuses[$newStatus] ?? $newStatus,
            'actioned_by' => auth()->user()?->name ?? 'System',
        ];

        $url = $project ? \App\Support\RecordUrl::for($document) : null;

        // Log the status change
        CdeActivityLog::record(
            $document,
            'status_changed',
            "Document '{$document->document_number}' status changed from '{$fromStatus}' to '{$newStatus}'",
            ['from' => $fromStatus, 'to' => $newStatus],
        );

        // Notify project team on key transitions
        $notifySlug = "document-{$newStatus}";
        if ($project) {
            // In a workflow, the people whose step it is are told; the rest of the team is not.
            if (! $document->openReview()->exists()) {
                $this->tellTeam($document, $notifySlug, $vars, $url);
            }

            // Notify linked RFI submitters
            $linkedRfis = $document->rfis()->whereNotNull('assigned_to')->get();
            foreach ($linkedRfis as $rfi) {
                $assignee = $rfi->assignee;
                if ($assignee && (int) $assignee->id !== (int) auth()->id()) {
                    $this->notifications->notifyUser("document-{$newStatus}-linked-rfi", $assignee, $vars, $url);
                }
            }

            // Notify linked submittal reviewers
            $linkedSubmittals = $document->submittals()->whereNotNull('reviewer_id')->get();
            foreach ($linkedSubmittals as $submittal) {
                $reviewer = $submittal->reviewer;
                if ($reviewer && (int) $reviewer->id !== (int) auth()->id()) {
                    $this->notifications->notifyUser("document-{$newStatus}-linked-submittal", $reviewer, $vars, $url);
                }
            }
        }
    }

    public function deleted(CdeDocument $document): void
    {
        $project = $document->project;
        if (! $project) {
            return;
        }

        $this->tellTeam($document, 'document-deleted', [
            'document_number' => $document->document_number ?? '',
            'document_title' => $document->title ?? '',
            'project_name' => $project->name ?? '',
        ], null);
    }

    /** The project team, without those who may not open the document. */
    private function tellTeam(CdeDocument $document, string $slug, array $vars, ?string $url): void
    {
        $project = $document->project;
        $matrix = app(\App\Services\ProjectResponsibilityMatrix::class);
        $issued = in_array($document->status, CdeDocument::ISSUED, true);
        $people = $project->members()->where('is_active', true)->get()->filter(fn ($user) => (int) $user->id !== (int) auth()->id()
            && ((int) $document->uploaded_by === (int) $user->id || $matrix->allows($user, $project, 'see_documents')
                || ($issued && $matrix->allows($user, $project, 'see_issued_documents'))));

        $this->notifications->notify($slug, $people->all(), $vars + ['project_code' => $project->project_code], $url, $project->company_id);
    }
}
