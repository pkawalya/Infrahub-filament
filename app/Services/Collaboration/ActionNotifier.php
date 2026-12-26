<?php

namespace App\Services\Collaboration;

use App\Mail\ActionRequiredMail;
use App\Models\CdeProject;
use App\Models\HandOffTurn;
use App\Models\ProjectGroup;
use App\Models\ProjectParty;
use App\Models\Rfi;
use App\Models\Setting;
use App\Models\SubmittalReview;
use App\Models\Transmittal;
use App\Models\User;
use App\Support\RecordUrl;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Tells people when something needs them: an email with a one-click link to
 * respond (no login needed, valid for a limited time, only while the item is
 * still waiting on them) plus an in-app notification.
 */
class ActionNotifier
{
    /** How long an emailed response link works. */
    public const LINK_DAYS = 14;

    public function turnStarted(Model $record, HandOffTurn $turn): void
    {
        $recipients = $turn->project_group_id
            ? $this->groupPeople((int) $turn->project_group_id)
            : array_filter([(int) $turn->user_id]);

        $kind = $record instanceof Rfi && in_array($record->status, ['open', 'under_review'], true) ? 'rfi' : null;
        $this->send($record, $recipients, $kind, $turn->due_date?->toDateString());
    }

    public function reviewRequested(SubmittalReview $review): void
    {
        $this->send($review->submittal, $this->partyPeople($review->project_party_id), 'review', $review->due_date?->toDateString(), $review);
    }

    public function transmittalIssued(Transmittal $transmittal): void
    {
        $this->send($transmittal, $this->partyPeople($transmittal->project_party_id), 'transmittal', $transmittal->response_due_date?->toDateString(), $transmittal);
    }

    /** A signed link that lets this person respond to this item without logging in. */
    public static function actionUrl(string $kind, int $id, int $userId): string
    {
        return URL::temporarySignedRoute('action-link.show', now()->addDays(self::LINK_DAYS), [
            'kind' => $kind, 'id' => $id, 'user' => $userId,
        ]);
    }

    /** Does this person want action emails? (Profile → Notifications; on by default.) */
    public static function wantsEmails(int $userId): bool
    {
        return (string) Setting::getUserValue('notify_action_email', '1', $userId) !== '0';
    }

    /** A party's lead and its people on the project. @return list<int> */
    public function partyPeople(?int $partyId): array
    {
        if (! $partyId) {
            return [];
        }
        $party = ProjectParty::withoutGlobalScopes()->find($partyId);
        if (! $party) {
            return [];
        }

        return collect([$party->lead_user_id])
            ->merge(DB::table('cde_project_members')->where('cde_project_id', $party->cde_project_id)
                ->where('project_party_id', $partyId)->pluck('user_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return list<int> */
    protected function groupPeople(int $groupId): array
    {
        $group = ProjectGroup::withoutGlobalScopes()->find($groupId);

        return $group ? collect($group->currentMemberIds())->push($group->currentLeadId())->filter()
            ->map(fn ($id) => (int) $id)->unique()->values()->all() : [];
    }

    /**
     * @param  list<int>  $userIds
     */
    protected function send(Model $record, array $userIds, ?string $kind, ?string $due, ?Model $actionTarget = null): void
    {
        try {
            $project = CdeProject::withoutGlobalScopes()->find($record->cde_project_id);
            if (! $project) {
                return;
            }
            $actorId = auth()->id();
            $users = User::withoutGlobalScopes()->whereIn('id', array_diff($userIds, [$actorId]))->where('is_active', true)->get();
            $target = $actionTarget ?? $record;
            $emailPrefs = \App\Models\Setting::whereIn('user_id', $users->pluck('id'))
                ->where('key', 'notify_action_email')
                ->pluck('value', 'user_id');

            foreach ($users as $user) {
                $openUrl = RecordUrl::for($record, $record instanceof Transmittal ? 'distribution' : null);
                $title = self::describe($record);

                Notification::make()
                    ->title('Waiting on you: '.e($title['reference']))
                    ->body(e($title['title']).($due ? ' · due '.\Carbon\Carbon::parse($due)->format('d M') : ''))
                    ->actions([\Filament\Actions\Action::make('open')->label('Open')->url($openUrl)])
                    ->sendToDatabase($user);

                $wantsEmail = $emailPrefs->has($user->id) ? (bool) $emailPrefs->get($user->id) : true;
                if ($user->email && $wantsEmail) {
                    Mail::to($user->email)->queue(new ActionRequiredMail(
                        projectName: $project->name,
                        reference: $title['reference'],
                        typeLabel: $title['type'],
                        title: $title['title'],
                        summary: $title['summary'],
                        due: $due,
                        actionLabel: match ($kind) {
                            'rfi' => 'Answer this RFI',
                            'review' => 'Give your review',
                            'transmittal' => 'Acknowledge receipt',
                            default => null,
                        },
                        actionUrl: $kind ? self::actionUrl($kind, (int) $target->getKey(), $user->id) : null,
                        openUrl: $openUrl,
                        recipientName: $user->name,
                    ));
                }
            }
        } catch (\Throwable $e) {
            // Never let a notification problem stop the record being saved.
            Log::warning('Action notification failed: '.$e->getMessage());
        }
    }

    /** @return array{type: string, reference: string, title: string, summary: string} */
    public static function describe(Model $record): array
    {
        $type = match (class_basename($record)) {
            'Rfi' => 'RFI', 'Submittal' => 'Submittal', 'Ncr' => 'NCR', 'ChangeOrder' => 'Variation',
            'Claim' => 'Claim notice', 'Transmittal' => 'Transmittal', default => class_basename($record),
        };

        return [
            'type' => $type,
            'reference' => $record->rfi_number ?? $record->submittal_number ?? $record->ncr_number ?? $record->co_number
                ?? $record->claim_number ?? $record->transmittal_number ?? ('#'.$record->getKey()),
            'title' => (string) ($record->subject ?? $record->title ?? ''),
            'summary' => \Illuminate\Support\Str::limit(trim(strip_tags((string) ($record->question ?? $record->description ?? ''))), 400),
        ];
    }
}
