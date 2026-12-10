<?php

namespace App\Services\HandOff;

use App\Models\CdeProject;
use App\Models\ChangeOrder;
use App\Models\Claim;
use App\Models\Contract;
use App\Models\Ncr;
use App\Models\ProjectGroup;
use App\Models\ProjectParty;
use App\Models\Rfi;
use App\Models\Submittal;
use App\Models\User;
use App\Services\EmailService;
use App\Services\ProjectStandards;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hand-off ("ball in court") tracking with contract deadlines from ProjectStandards
 * and automated escalation before/after notice & determination deadlines expire.
 */
class HandOffTracker
{
    public const HANDOFF_MODELS = [
        'rfi' => Rfi::class,
        'submittal' => Submittal::class,
        'ncr' => Ncr::class,
        'change_order' => ChangeOrder::class,
        'claim' => Claim::class,
    ];

    /** Module tab that lists each record type (for links). */
    public const MODULE_TABS = ['rfi' => 'rfis', 'submittal' => 'submittals', 'ncr' => 'ncrs'];

    public function __construct(protected ProjectStandards $standards) {}

    public function prepareOnCreating(Model $record): void
    {
        $project = $this->resolveProject($record);
        $this->applyDeadline($record, $project);
        $this->applyTurn($record, $project);
    }

    public function prepareOnUpdating(Model $record): void
    {
        $project = $this->resolveProject($record);

        // When a Claim moves from draft -> submitted, set determination_due_date from standards
        if ($record instanceof Claim && $record->isDirty('status') && in_array($record->status, ['submitted', 'under_review'], true)) {
            if (! $record->submitted_at) {
                $record->submitted_at = now();
            }
            if (! $record->determination_due_date && $project) {
                $days = $this->standards->timeLimit($project, 'determination');
                $record->determination_due_date = now()->addDays($days)->toDateString();
            }
        }

        $this->applyTurn($record, $project);
    }

    protected function resolveProject(Model $record): ?CdeProject
    {
        $projectId = $record->cde_project_id ?? null;
        if (! $projectId && isset($record->contract_id) && $record->contract_id) {
            $projectId = Contract::withoutGlobalScopes()->whereKey($record->contract_id)->value('cde_project_id');
            if ($projectId && $record->isFillable('cde_project_id')) {
                $record->cde_project_id = $projectId;
            }
        }

        return $projectId ? CdeProject::withoutGlobalScopes()->find($projectId) : null;
    }

    protected function applyDeadline(Model $record, ?CdeProject $project): void
    {
        if (! $project) {
            return;
        }

        if ($record instanceof Rfi && ! $record->due_date) {
            $record->due_date = now()->addDays($this->standards->timeLimit($project, 'rfi_response'))->toDateString();
        } elseif ($record instanceof Submittal && ! $record->due_date) {
            $record->due_date = now()->addDays($this->standards->timeLimit($project, 'submittal_review'))->toDateString();
        } elseif ($record instanceof Ncr && ! $record->due_date) {
            $record->due_date = now()->addDays($this->standards->timeLimit($project, 'ncr_closeout'))->toDateString();
        } elseif ($record instanceof ChangeOrder && ! $record->due_date) {
            $record->due_date = now()->addDays($this->standards->timeLimit($project, 'determination'))->toDateString();
        } elseif ($record instanceof Claim) {
            $anchor = $record->notice_date ? Carbon::parse($record->notice_date) : now();
            if (! $record->due_date) {
                $record->due_date = $anchor->copy()->addDays($this->standards->timeLimit($project, 'claim_notice'))->toDateString();
            }
            if (in_array($record->status, ['submitted', 'under_review'], true) && ! $record->determination_due_date) {
                $record->determination_due_date = now()->addDays($this->standards->timeLimit($project, 'determination'))->toDateString();
            }
        }
    }

    protected function applyTurn(Model $record, ?CdeProject $project): void
    {
        [$targetUserId, $fallbackRole] = $this->determineActorAndRole($record, $project);

        // Routed to a project group: the group holds the ball, its lead (or the
        // assigned person) acts, and every member sees it in My actions.
        $groupId = null;
        if ($fallbackRole && str_starts_with($fallbackRole, 'group:')) {
            $group = $project ? ProjectGroup::withoutGlobalScopes()->where('cde_project_id', $project->id)->find((int) substr($fallbackRole, 6)) : null;
            $fallbackRole = null;
            if ($group) {
                $groupId = $group->id;
                $targetUserId = $targetUserId ?: $group->actingUserId();
            }
        }
        $record->ball_in_court_group_id = $groupId;

        if ($targetUserId === null && $fallbackRole === null && $groupId === null) {
            $record->ball_in_court_party_id = null;
            $record->ball_in_court_user_id = null;
            $record->turn_started_at = null;
            $record->escalated_at = null;
            $record->escalation_level = 0;

            return;
        }

        $partyId = null;
        if ($project) {
            if ($targetUserId) {
                $partyId = DB::table('cde_project_members')
                    ->where('cde_project_id', $project->id)
                    ->where('user_id', $targetUserId)
                    ->value('project_party_id');
            }
            if (! $partyId && $fallbackRole) {
                $partyId = ProjectParty::withoutGlobalScopes()
                    ->where('cde_project_id', $project->id)
                    ->where('role', $fallbackRole)
                    ->value('id');
            }
        }

        if (! $targetUserId && $partyId) {
            $targetUserId = ProjectParty::withoutGlobalScopes()->whereKey($partyId)->value('lead_user_id')
                ?? DB::table('cde_project_members')
                    ->where('cde_project_id', $project?->id)
                    ->where('project_party_id', $partyId)
                    ->value('user_id');
        }

        $changed = ((int) $record->ball_in_court_party_id !== (int) $partyId)
            || ((int) $record->ball_in_court_user_id !== (int) $targetUserId)
            || $record->isDirty('ball_in_court_group_id');

        $record->ball_in_court_party_id = $partyId;
        $record->ball_in_court_user_id = $targetUserId;

        if ($changed || ! $record->turn_started_at) {
            $record->turn_started_at = now();
            $record->escalated_at = null;
            $record->escalation_level = 0;
        }
    }

    /**
     * Who holds the ball, from the company / project routing settings
     * (Setup → Workflows & responsibilities). A person explicitly assigned on
     * the record always wins; otherwise the configured party role acts, and
     * 'originator' means whoever raised the record (and their party).
     *
     * @return array{0: ?int, 1: ?string} [userId, fallbackPartyRole]
     */
    protected function determineActorAndRole(Model $record, ?CdeProject $project = null): array
    {
        $type = array_search($record::class, self::HANDOFF_MODELS, true);
        if ($type === false) {
            return [null, null];
        }

        $status = (string) ($record->status ?? '');
        $route = ProjectStandards::ROUTES[$type];
        $role = $this->standards->routeRole($project, $type, $status);
        if ($role === null) {
            return [null, null];
        }

        $stage = collect($route['stages'])->first(fn ($st) => in_array($status, $st['statuses'], true));
        $assigned = $stage['person'] ? $record->{$stage['person']} : null;

        if ($role === 'originator') {
            return [$assigned ?: $record->{$route['originator']}, null];
        }

        return [$assigned ?: null, $role];
    }

    /**
     * Collect all open hand-offs for a project, ordered by urgency (overdue first).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function openHandOffsForProject(CdeProject $project, ?User $for = null): Collection
    {
        $items = collect();
        $partyIds = $for ? $this->userPartyIds($project, $for) : [];
        $groupIds = $for ? ProjectGroup::idsFor($project->id, $for->id) : [];

        foreach (self::HANDOFF_MODELS as $type => $class) {
            $records = $class::withoutGlobalScopes()
                ->with(['ballInCourtParty', 'ballInCourtUser', 'ballInCourtGroup'])
                ->where('cde_project_id', $project->id)
                ->where(function ($q) use ($for, $partyIds, $groupIds) {
                    if ($for) {
                        // Mine: assigned to me, my party's turn, or one of my groups'.
                        $q->where('ball_in_court_user_id', $for->id)
                            ->when($partyIds, fn ($q) => $q->orWhereIn('ball_in_court_party_id', $partyIds))
                            ->when($groupIds, fn ($q) => $q->orWhereIn('ball_in_court_group_id', $groupIds));
                    } else {
                        $q->whereNotNull('ball_in_court_party_id')
                            ->orWhereNotNull('ball_in_court_user_id')
                            ->orWhereNotNull('ball_in_court_group_id');
                    }
                })
                ->get();

            foreach ($records as $record) {
                $due = $record->handOffDueDate();
                $days = $record->handOffDaysRemaining();
                $items->push([
                    'type' => $type,
                    'type_label' => match ($type) {
                        'rfi' => 'RFI',
                        'submittal' => 'Submittal',
                        'ncr' => 'NCR',
                        'change_order' => 'Variation',
                        'claim' => 'Claim Notice',
                    },
                    'reference' => $record->rfi_number
                        ?? $record->submittal_number
                        ?? $record->ncr_number
                        ?? $record->co_number
                        ?? $record->claim_number
                        ?? ('#'.$record->getKey()),
                    'title' => $record->subject ?? $record->title ?? 'Untitled',
                    'status' => $record->status,
                    'party_id' => $record->ball_in_court_party_id,
                    'party_name' => $record->ballInCourtGroup?->name ?? $record->ballInCourtParty?->name ?? 'Unassigned Party',
                    'group_id' => $record->ball_in_court_group_id,
                    'user_name' => $record->ballInCourtUser?->name,
                    'due_date' => $due,
                    'days_remaining' => $days,
                    'is_overdue' => $days !== null && $days < 0,
                    'badge_label' => $record->handOffBadgeLabel(),
                    'badge_color' => $record->handOffBadgeColor(),
                    'escalation_level' => (int) ($record->escalation_level ?? 0),
                    'user_id' => $record->ball_in_court_user_id,
                    'url' => \App\Support\RecordUrl::for($record, self::MODULE_TABS[$type] ?? null),
                ]);
            }
        }

        return $items->sortBy(fn ($i) => $i['days_remaining'] ?? 9999)->values();
    }

    /** Parties the user belongs to (or leads) on a project. */
    public function userPartyIds(CdeProject $project, User $user): array
    {
        return DB::table('cde_project_members')
            ->where('cde_project_id', $project->id)->where('user_id', $user->id)
            ->whereNotNull('project_party_id')->pluck('project_party_id')
            ->merge(ProjectParty::withoutGlobalScopes()->where('cde_project_id', $project->id)->where('lead_user_id', $user->id)->pluck('id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return array{total: int, overdue: int} What is waiting on this user (or their party) — for badges. */
    public function countsForUser(CdeProject $project, User $user): array
    {
        $items = $this->openHandOffsForProject($project, $user);

        return ['total' => $items->count(), 'overdue' => $items->where('is_overdue', true)->count()];
    }

    /**
     * Escalate approaching (<= 2 days for claims) and overdue hand-offs.
     *
     * @return array{warned: int, escalated: int}
     */
    public function escalateOverdue(): array
    {
        $warned = 0;
        $escalated = 0;
        $today = now()->startOfDay();

        foreach (self::HANDOFF_MODELS as $type => $class) {
            $records = $class::withoutGlobalScopes()
                ->with(['ballInCourtParty.lead', 'ballInCourtUser'])
                ->where(function ($q) {
                    $q->whereNotNull('ball_in_court_party_id')
                        ->orWhereNotNull('ball_in_court_user_id');
                })
                ->get();

            foreach ($records as $record) {
                $due = $record->handOffDueDate();
                if (! $due) {
                    continue;
                }

                $days = (int) $today->diffInDays($due, false);
                $isClaimWarning = $record instanceof Claim && $days >= 0 && $days <= 2;
                $isOverdue = $days < 0;

                if (! $isClaimWarning && ! $isOverdue) {
                    continue;
                }

                // Throttle to once per 24 hours per escalation level
                if ($record->escalated_at && Carbon::parse($record->escalated_at)->gt(now()->subHours(24))) {
                    continue;
                }

                $project = $record->cde_project_id
                    ? CdeProject::withoutGlobalScopes()->find($record->cde_project_id)
                    : null;

                $ref = $record->rfi_number
                    ?? $record->submittal_number
                    ?? $record->ncr_number
                    ?? $record->co_number
                    ?? $record->claim_number
                    ?? ('#'.$record->getKey());

                $title = $isOverdue
                    ? "OVERDUE Hand-Off: {$ref} (".abs($days).'d past deadline)'
                    : "URGENT Notice Deadline: {$ref} ({$days}d left)";

                $partyName = $record->ballInCourtParty?->name ?? 'Assigned Party';
                $body = ($project ? "{$project->name} · " : '')
                    ."Turn: {$partyName}. "
                    .($record->subject ?? $record->title ?? '')
                    ." (Deadline: {$due->format('d M Y')}).";

                $recipients = collect([
                    $record->ballInCourtUser,
                    $record->ballInCourtParty?->lead,
                    $project?->manager_id ? User::find($project->manager_id) : null,
                ])->filter()->unique('id');

                foreach ($recipients as $user) {
                    try {
                        Notification::make()
                            ->title($title)
                            ->body($body)
                            ->icon('heroicon-o-clock')
                            ->iconColor($isOverdue ? 'danger' : 'warning')
                            ->sendToDatabase($user);
                    } catch (\Throwable) {
                    }
                }

                $leadEmail = $record->ballInCourtParty?->leadEmail();
                if ($leadEmail) {
                    try {
                        app(EmailService::class)->sendRaw($leadEmail, $title, nl2br(e($body)));
                    } catch (\Throwable) {
                    }
                }

                $record->forceFill([
                    'escalated_at' => now(),
                    'escalation_level' => ((int) $record->escalation_level) + 1,
                ])->saveQuietly();

                if ($isOverdue) {
                    $escalated++;
                } else {
                    $warned++;
                }
            }
        }

        return ['warned' => $warned, 'escalated' => $escalated];
    }
}
