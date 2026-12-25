<?php

namespace App\Services\Collaboration;

use App\Models\CdeActivityLog;
use App\Models\CdeProject;
use App\Models\ProjectParty;
use App\Models\RecordMessage;
use App\Models\Submittal;
use App\Models\SubmittalReview;
use App\Models\User;
use App\Services\HandOff\HandOffTracker;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Parallel review: several parties review the same submittal revision at the
 * same time, each giving a code (A/B/C/D). When the last one responds, the
 * codes combine into the formal response — the most severe code wins — and
 * the submittal moves on. The project manager can also issue the response
 * early (e.g. a party never replied).
 */
class SubmittalReviewService
{
    public function __construct(protected TurnLog $turns, protected ActionNotifier $notifier) {}

    /**
     * Send the current revision to these parties for review.
     *
     * @param  list<int>  $partyIds
     * @return Collection<int, SubmittalReview>
     */
    public function request(Submittal $submittal, array $partyIds, ?string $dueDate, User $by): Collection
    {
        if ($submittal->isLocked()) {
            throw new \DomainException('This submittal is locked.');
        }
        $project = CdeProject::withoutGlobalScopes()->findOrFail($submittal->cde_project_id);
        $parties = ProjectParty::withoutGlobalScopes()->where('cde_project_id', $project->id)
            ->whereIn('id', $partyIds)->where('role', '!=', 'auditor')->get();
        if ($parties->isEmpty()) {
            throw new \DomainException('Choose at least one party to review.');
        }
        $dueDate ??= $submittal->due_date?->toDateString()
            ?? now()->addDays(app(\App\Services\ProjectStandards::class)->timeLimit($project, 'submittal_review'))->toDateString();
        $revision = (string) ($submittal->current_revision ?? '0');

        $reviews = DB::transaction(function () use ($submittal, $parties, $dueDate, $revision, $by) {
            // A new round replaces anything still pending from an earlier one.
            $this->cancelPending($submittal);

            // The parties hold the ball through their own reviews, so the submittal itself waits on
            // no one: written quietly so the usual single-party routing doesn't hand it (and email) elsewhere.
            $submittal->forceFill([
                'status' => 'under_review', 'review_code' => null,
                'ball_in_court_party_id' => null, 'ball_in_court_user_id' => null, 'ball_in_court_group_id' => null,
            ])->saveQuietly();
            $this->turns->close($submittal);

            $reviews = $parties->map(function (ProjectParty $party) use ($submittal, $dueDate, $revision, $by) {
                $review = SubmittalReview::create([
                    'company_id' => $submittal->company_id,
                    'cde_project_id' => $submittal->cde_project_id,
                    'submittal_id' => $submittal->id,
                    'project_party_id' => $party->id,
                    'revision' => $revision,
                    'status' => 'pending',
                    'due_date' => $dueDate,
                    'requested_by' => $by->id,
                ]);
                $this->turns->start($review, 'submittal_review', $submittal->company_id, $submittal->cde_project_id, $party->id, $dueDate, 'pending');

                return $review;
            });

            $this->message($submittal, $by, 'system', 'Sent Rev '.$revision.' for review to '.$parties->pluck('name')->join(', ').' (due '.\Carbon\Carbon::parse($dueDate)->format('d M Y').').');
            CdeActivityLog::record($submittal, 'under_review', "Submittal {$submittal->submittal_number} Rev {$revision} sent to {$parties->count()} part(ies) for review");

            return $reviews;
        });

        $reviews->each(fn (SubmittalReview $review) => $this->notifier->reviewRequested($review));

        return $reviews;
    }

    /** May this person give this party's review? Their own party, or someone who manages the project. */
    public function canRespond(User $user, SubmittalReview $review): bool
    {
        if ($review->status !== 'pending') {
            return false;
        }
        $project = CdeProject::withoutGlobalScopes()->find($review->cde_project_id);
        if (! $project) {
            return false;
        }
        $matrix = app(ProjectResponsibilityMatrix::class);
        if ($matrix->isAuditor($user, $project)) {
            return false;
        }
        if (in_array((int) $review->project_party_id, app(HandOffTracker::class)->userPartyIds($project, $user), true)) {
            return true;
        }

        return $user->isSuperAdmin() || $user->canManageCompany() || (int) $project->manager_id === (int) $user->id;
    }

    /** One party's response. Consolidates when it was the last one outstanding. */
    public function respond(SubmittalReview $review, string $code, ?string $comments, User $by, array $attachments = []): SubmittalReview
    {
        if (! isset(SubmittalReview::CODES[$code])) {
            throw new \DomainException('Unknown review code.');
        }
        if (! $this->canRespond($by, $review)) {
            throw new \DomainException('This review is not waiting on you.');
        }

        return DB::transaction(function () use ($review, $code, $comments, $by, $attachments) {
            $review->update([
                'status' => 'responded',
                'code' => $code,
                'comments' => $comments,
                'attachments' => $attachments ?: null,
                'responded_by' => $by->id,
                'responded_at' => now(),
            ]);
            $this->turns->close($review);

            $submittal = Submittal::withoutGlobalScopes()->findOrFail($review->submittal_id);
            $partyName = ProjectParty::withoutGlobalScopes()->whereKey($review->project_party_id)->value('name') ?? 'Reviewer';
            $this->message($submittal, $by, 'review', "{$partyName}: ".SubmittalReview::CODES[$code]['label'].($comments ? "\n".trim(strip_tags($comments)) : ''), $attachments, $review->project_party_id);

            if (! SubmittalReview::withoutGlobalScopes()->where('submittal_id', $submittal->id)->where('status', 'pending')->exists()) {
                $this->consolidate($submittal, $by);
            }

            return $review->fresh();
        });
    }

    /** Close the round now with the responses so far (or a chosen code). */
    public function issueNow(Submittal $submittal, User $by, ?string $code = null): void
    {
        if ($code === null && $this->currentRound($submittal)->where('status', 'responded')->isEmpty()) {
            throw new \DomainException('No review responses have been submitted yet. Choose a review code to issue anyway.');
        }

        DB::transaction(function () use ($submittal, $by, $code) {
            $this->cancelPending($submittal);
            $this->consolidate($submittal, $by, $code);
        });
    }

    /** Reviews of the current round (latest revision sent). */
    public function currentRound(Submittal $submittal): Collection
    {
        $latest = SubmittalReview::withoutGlobalScopes()->where('submittal_id', $submittal->id)
            ->where('status', '!=', 'cancelled')->latest('id')->value('revision');

        return SubmittalReview::withoutGlobalScopes()->with(['party', 'responder'])
            ->where('submittal_id', $submittal->id)->where('revision', $latest)
            ->where('status', '!=', 'cancelled')->orderBy('id')->get();
    }

    protected function consolidate(Submittal $submittal, User $by, ?string $override = null): void
    {
        $round = $this->currentRound($submittal)->where('status', 'responded');
        $code = $override ?? SubmittalReview::consolidate($round->pluck('code'));
        if (! $code) {
            return; // nothing to issue yet
        }

        $summary = $round->map(fn ($r) => '<p><strong>'.e($r->party?->name ?? 'Reviewer').' — '.e(SubmittalReview::CODES[$r->code]['label']).'</strong>'
            .($r->comments ? '<br>'.nl2br(e(strip_tags($r->comments))) : '').'</p>')->implode('');

        $submittal->update([
            'status' => SubmittalReview::CODES[$code]['status'],
            'review_code' => $code,
            'review_comments' => $summary ?: null,
            'reviewed_at' => now(),
            'reviewer_id' => $submittal->reviewer_id ?? $by->id,
        ]);

        $this->message($submittal, $by, 'response', 'Formal response issued: '.SubmittalReview::CODES[$code]['label'].($override ? ' (issued by the project manager)' : ' (combined from '.$round->count().' review(s))').'.');
        CdeActivityLog::record($submittal, SubmittalReview::CODES[$code]['status'], "Submittal {$submittal->submittal_number}: ".SubmittalReview::CODES[$code]['label']);
    }

    protected function cancelPending(Submittal $submittal): void
    {
        SubmittalReview::withoutGlobalScopes()->where('submittal_id', $submittal->id)->where('status', 'pending')->get()
            ->each(function (SubmittalReview $r) {
                $r->update(['status' => 'cancelled']);
                $this->turns->close($r);
            });
    }

    protected function message(Submittal $submittal, User $by, string $kind, string $body, array $attachments = [], ?int $partyId = null): void
    {
        RecordMessage::create([
            'company_id' => $submittal->company_id,
            'cde_project_id' => $submittal->cde_project_id,
            'messageable_type' => Submittal::class,
            'messageable_id' => $submittal->id,
            'user_id' => $by->id,
            'project_party_id' => $partyId,
            'kind' => $kind,
            'body' => $body,
            'attachments' => $attachments ?: null,
        ]);
    }
}
