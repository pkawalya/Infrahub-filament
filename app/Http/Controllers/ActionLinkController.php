<?php

namespace App\Http\Controllers;

use App\Models\CdeActivityLog;
use App\Models\CdeProject;
use App\Models\ProjectGroup;
use App\Models\RecordMessage;
use App\Models\Rfi;
use App\Models\SubmittalReview;
use App\Models\Transmittal;
use App\Models\User;
use App\Services\Collaboration\DistributionService;
use App\Services\Collaboration\SubmittalReviewService;
use App\Services\HandOff\HandOffTracker;
use App\Services\ProjectResponsibilityMatrix;
use App\Support\RecordUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * One-click responses from emails, for people who rarely sign in: answer an
 * RFI, give a submittal review, acknowledge a transmittal. The link is signed
 * for one person and one item, expires, and only works while that item is
 * still waiting on that person. Nothing else is reachable through it.
 */
class ActionLinkController extends Controller
{
    public function show(Request $request, string $kind, int $id, int $user)
    {
        [$actor, $item, $project, $reason] = $this->resolve($kind, $id, $user);

        return view('action-link.respond', [
            'kind' => $kind, 'item' => $item, 'project' => $project, 'actor' => $actor,
            'blocked' => $reason, 'done' => session('action-link-done'),
            'openUrl' => $item ? RecordUrl::for($item instanceof SubmittalReview ? $item->submittal : $item) : url('/app'),
        ]);
    }

    public function submit(Request $request, string $kind, int $id, int $user)
    {
        [$actor, $item, $project, $reason] = $this->resolve($kind, $id, $user);
        if ($reason) {
            return $this->show($request, $kind, $id, $user);
        }

        $data = $request->validate([
            'answer' => $kind === 'rfi' ? 'required|string|max:20000' : 'nullable',
            'code' => $kind === 'review' ? 'required|in:A,B,C,D' : 'nullable',
            'comments' => 'nullable|string|max:20000',
            'attachment' => 'nullable|file|max:20480|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,ppt,pptx,dwg,dxf,zip,txt,csv',
        ]);

        // Act as this person for this one request only (no session is created).
        Auth::setUser($actor);
        $attachments = $this->storeAttachment($request, $project);

        if ($kind === 'rfi') {
            DB::transaction(function () use ($item, $data, $actor, $attachments, $project) {
                $item->update(['answer' => nl2br(e($data['answer'])), 'status' => 'answered', 'answered_at' => now()]);
                RecordMessage::create([
                    'company_id' => $item->company_id, 'cde_project_id' => $project->id,
                    'messageable_type' => Rfi::class, 'messageable_id' => $item->id,
                    'user_id' => $actor->id, 'project_party_id' => app(HandOffTracker::class)->userPartyIds($project, $actor)[0] ?? null,
                    'kind' => 'response', 'body' => $data['answer'], 'attachments' => $attachments ?: null,
                ]);
                CdeActivityLog::record($item, 'status_changed', "RFI {$item->rfi_number} answered by email link");
            });
            $done = "Thank you — your answer to {$item->rfi_number} has been recorded.";
        } elseif ($kind === 'review') {
            app(SubmittalReviewService::class)->respond($item, $data['code'], $data['comments'] ?? null, $actor, $attachments);
            $done = 'Thank you — your review ('.SubmittalReview::CODES[$data['code']]['label'].') has been recorded.';
        } else {
            app(DistributionService::class)->acknowledge($item, $actor);
            if (! empty($data['comments'])) {
                CdeActivityLog::record($item, 'comment', 'Acknowledgement note: '.\Illuminate\Support\Str::limit($data['comments'], 500));
            }
            $done = "Thank you — receipt of {$item->transmittal_number} has been acknowledged.";
        }

        return redirect()->to($request->fullUrl())->with('action-link-done', $done);
    }

    /** @return array{0: ?User, 1: mixed, 2: ?CdeProject, 3: ?string} actor, item, project, why it cannot be used */
    protected function resolve(string $kind, int $id, int $userId): array
    {
        $actor = User::withoutGlobalScopes()->where('is_active', true)->find($userId);
        $item = match ($kind) {
            'rfi' => Rfi::withoutGlobalScopes()->find($id),
            'review' => SubmittalReview::withoutGlobalScopes()->with('submittal')->find($id),
            'transmittal' => Transmittal::withoutGlobalScopes()->find($id),
            default => null,
        };
        $project = $item ? CdeProject::withoutGlobalScopes()->find($item->cde_project_id) : null;

        if (! $actor || ! $item || ! $project) {
            return [null, null, null, 'This link is no longer valid.'];
        }
        if (! DB::table('cde_project_members')->where('cde_project_id', $project->id)->where('user_id', $actor->id)->exists()) {
            return [$actor, $item, $project, 'You are no longer on this project.'];
        }

        // Work in the project's company (people can belong to several).
        if ((int) $actor->company_id !== (int) $project->company_id) {
            $level = DB::table('company_user')->where('company_id', $project->company_id)->where('user_id', $actor->id)->value('user_type');
            if (! $level) {
                return [$actor, $item, $project, 'You are no longer a member of this company.'];
            }
            $actor->company_id = $project->company_id;
            $actor->user_type = $level;
        }

        $reason = match ($kind) {
            'rfi' => $this->rfiBlocked($item, $actor, $project),
            'review' => app(SubmittalReviewService::class)->canRespond($actor, $item) ? null : 'This review has already been given, or is no longer waiting on you.',
            'transmittal' => app(DistributionService::class)->canAcknowledge($actor, $item) ? null : 'This transmittal has already been acknowledged.',
        };

        return [$actor, $item, $project, $reason];
    }

    protected function rfiBlocked(Rfi $rfi, User $actor, CdeProject $project): ?string
    {
        if ($rfi->isLocked() || ! in_array($rfi->status, ['open', 'under_review'], true)) {
            return 'This RFI has already been answered or closed.';
        }
        if (! app(ProjectResponsibilityMatrix::class)->can($actor, $project, 'answer_rfi')) {
            return 'Your role on this project cannot answer RFIs.';
        }
        $parties = app(HandOffTracker::class)->userPartyIds($project, $actor);
        $waitingOnYou = (int) $rfi->ball_in_court_user_id === $actor->id
            || (int) $rfi->assigned_to === $actor->id
            || ($rfi->ball_in_court_party_id && in_array((int) $rfi->ball_in_court_party_id, $parties, true))
            || ($rfi->ball_in_court_group_id && in_array((int) $rfi->ball_in_court_group_id, ProjectGroup::idsFor($project->id, $actor->id), true));

        return $waitingOnYou ? null : 'This RFI is no longer waiting on you.';
    }

    /** @return list<array{path: string, name: string, size: int}> */
    protected function storeAttachment(Request $request, CdeProject $project): array
    {
        $file = $request->file('attachment');
        if (! $file) {
            return [];
        }
        $path = $file->store(\App\Support\StoragePath::project($project).'/record-files', \App\Services\DocumentStorage::DISK);

        return [['path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 200), 'size' => (int) $file->getSize()]];
    }
}
