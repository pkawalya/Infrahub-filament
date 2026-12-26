<?php

namespace App\Services\Obligations;

use App\Models\CdeProject;
use App\Models\ProjectObligation;
use App\Models\ProjectObligationItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Turns "a diary every working day" into one expected entry per day, then
 * checks each against the records actually entered:
 *
 *   due     → period not over yet (or within grace)
 *   met     → a record exists for the period (met_late if entered after due)
 *   missed  → grace passed and nothing recorded  (notified once)
 *   waived  → a person marked it not needed, with a reason (e.g. holiday)
 *
 * A missed entry turns "met (late)" if the record is added afterwards, so
 * the history shows late submissions instead of hiding them.
 * Runs daily (obligations:track) and whenever the Data health page opens.
 */
class ObligationTracker
{
    /** Misses older than this are recorded but not notified (e.g. a backdated start). */
    protected const NOTIFY_WINDOW_DAYS = 7;

    public function sync(?CdeProject $project = null, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $stats = ['created' => 0, 'met' => 0, 'missed' => 0, 'notified' => 0];

        $obligations = ProjectObligation::withoutGlobalScopes()
            ->where('is_active', true)
            ->when($project, fn ($q) => $q->where('cde_project_id', $project->id))
            ->get();

        foreach ($obligations as $obligation) {
            $type = RecordTypes::get($obligation->record_type);
            if (! $type || ! Schema::hasTable($type['table'])) {
                continue;
            }

            $this->standards = $this->standardsFor($obligation);
            $stats['created'] += $this->generate($obligation, $today);
            $this->waiveHolidays($obligation);
            [$met, $missed] = $this->evaluate($obligation, $type, $today);
            $stats['met'] += $met;
            $stats['missed'] += $missed;
            $stats['notified'] += $this->notifyMissed($obligation, $type, $today);
        }

        return $stats;
    }

    /** Create the expected entries from the start date up to today (idempotent). */
    protected function generate(ProjectObligation $o, CarbonImmutable $today): int
    {
        $rows = [];
        $until = $o->ends_on && $o->ends_on->lt($today) ? CarbonImmutable::parse($o->ends_on) : $today;

        foreach ($this->periods($o, CarbonImmutable::parse($o->starts_on), $until) as [$start, $end, $due]) {
            $rows[] = [
                'company_id' => $o->company_id, 'project_obligation_id' => $o->id, 'cde_project_id' => $o->cde_project_id,
                'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'due_date' => $due->toDateString(),
                'status' => 'due', 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        $created = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $created += DB::table('project_obligation_items')->insertOrIgnore($chunk);
        }

        return $created;
    }

    /** @return iterable<array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable}> */
    /** Project standards in effect for the obligation being processed. */
    protected array $standards = [];

    protected function standardsFor(ProjectObligation $o): array
    {
        $project = CdeProject::withoutGlobalScopes()->find($o->cde_project_id);

        return $project ? app(\App\Services\ProjectStandards::class)->forProject($project) : \App\Services\ProjectStandards::defaults();
    }

    /** Daily entries falling on a public holiday need no record. */
    protected function waiveHolidays(ProjectObligation $o): void
    {
        if ($o->frequency !== 'daily' || empty($this->standards['holidays'])) {
            return;
        }

        foreach ($this->standards['holidays'] as $holiday) {
            if (empty($holiday['date'])) {
                continue;
            }
            ProjectObligationItem::withoutGlobalScopes()
                ->where('project_obligation_id', $o->id)
                ->where('period_start', $holiday['date'])
                ->whereIn('status', ['due', 'missed'])
                ->update(['status' => 'waived', 'waived_reason' => 'Public holiday: '.($holiday['name'] ?: $holiday['date']), 'updated_at' => now()]);
        }
    }

    public function periods(ProjectObligation $o, CarbonImmutable $from, CarbonImmutable $until): iterable
    {
        $grace = (int) $o->grace_days;

        if ($o->frequency === 'daily') {
            // The requirement's own days, else the project's working days.
            $days = $o->weekdays ?: ($this->standards['working_days'] ?? [1, 2, 3, 4, 5, 6]);
            for ($d = $from; $d->lte($until); $d = $d->addDay()) {
                if (in_array($d->isoWeekday(), $days, true)) {
                    yield [$d, $d, $d->addDays($grace)];
                }
            }

            return;
        }

        $unit = $o->frequency === 'monthly' ? 'month' : 'week';
        for ($start = $from->startOf($unit); $start->lte($until); $start = $start->add(1, $unit)) {
            $end = $start->endOf($unit)->startOfDay();
            yield [$start, $end, $end->addDays($grace)];
        }
    }

    /** @return array{0: int, 1: int} [newly met, newly missed] */
    protected function evaluate(ProjectObligation $o, array $type, CarbonImmutable $today): array
    {
        $met = $missed = 0;
        $softDeletes = Schema::hasColumn($type['table'], 'deleted_at');
        $authorCol = $type['author'] ?? null;
        $hasAuthorCol = $authorCol && Schema::hasColumn($type['table'], $authorCol);

        // When an obligation is assigned to a specific project party, only records
        // entered by members of that party satisfy the requirement.
        $partyUserIds = null;
        if ($o->project_party_id && $hasAuthorCol) {
            $partyUserIds = DB::table('cde_project_members')
                ->where('cde_project_id', $o->cde_project_id)
                ->where('project_party_id', $o->project_party_id)
                ->pluck('user_id');
        }

        $open = ProjectObligationItem::withoutGlobalScopes()
            ->where('project_obligation_id', $o->id)
            ->whereIn('status', ['due', 'missed'])
            ->where('period_start', '<=', $today->toDateString())
            ->get();

        foreach ($open as $item) {
            $record = null;
            if ($partyUserIds === null || $partyUserIds->isNotEmpty()) {
                $record = DB::table($type['table'])
                    ->where('cde_project_id', $o->cde_project_id)
                    ->whereDate($type['date'], '>=', $item->period_start)
                    ->whereDate($type['date'], '<=', $item->period_end)
                    ->when($partyUserIds !== null, fn ($q) => $q->whereIn($authorCol, $partyUserIds))
                    ->when($softDeletes, fn ($q) => $q->whereNull('deleted_at'))
                    ->orderBy('created_at')
                    ->first(['id', 'created_at']);
            }

            if ($record) {
                $enteredAt = CarbonImmutable::parse($record->created_at ?? now());
                $item->update([
                    'status' => 'met',
                    'met_by_id' => $record->id,
                    'met_at' => $enteredAt,
                    'met_late' => $enteredAt->gt($item->due_date->copy()->endOfDay()),
                ]);
                $met++;
            } elseif ($item->status === 'due' && $today->gt($item->due_date)) {
                $item->update(['status' => 'missed']);
                $missed++;
            }
        }

        return [$met, $missed];
    }

    /** Tell the responsible party (and the project manager) once per miss. */
    protected function notifyMissed(ProjectObligation $o, array $type, CarbonImmutable $today): int
    {
        $items = ProjectObligationItem::withoutGlobalScopes()
            ->where('project_obligation_id', $o->id)->where('status', 'missed')->whereNull('missed_notified_at')
            ->orderBy('period_start')->get();

        if ($items->isEmpty()) {
            return 0;
        }

        $recent = $items->filter(fn ($i) => $i->due_date->gte($today->subDays(self::NOTIFY_WINDOW_DAYS)));
        ProjectObligationItem::withoutGlobalScopes()->whereIn('id', $items->pluck('id'))->update(['missed_notified_at' => now()]);

        if ($recent->isEmpty() || ! ($this->standards['notify_missed'] ?? true)) {
            return 0;
        }

        $project = CdeProject::withoutGlobalScopes()->find($o->cde_project_id);
        $recipients = User::query()
            ->where(fn ($q) => $q
                ->whereIn('id', DB::table('cde_project_members')->where('cde_project_id', $o->cde_project_id)
                    ->when($o->project_party_id, fn ($m) => $m->where('project_party_id', $o->project_party_id))->pluck('user_id'))
                ->when($project?->manager_id && ($this->standards['notify_project_manager'] ?? true), fn ($m) => $m->orWhere('id', $project->manager_id)))
            ->where('is_active', true) // (party members OR manager) AND active
            ->get();

        $periods = $recent->map(fn ($i) => $i->periodLabel())->implode(', ');
        $party = $o->project_party_id ? optional($o->party()->withoutGlobalScopes()->first())->name : null;

        foreach ($recipients as $user) {
            try {
                Notification::make()
                    ->title(e("Missing {$type['label']} — {$project?->name}"))
                    ->body(e(($party ? "{$party}: " : '')."nothing recorded for {$periods}."))
                    ->icon('heroicon-o-exclamation-triangle')->iconColor('danger')
                    ->actions([\Filament\Actions\Action::make('add')->label('Add it')->url(RecordTypes::addUrl($o->record_type, $project))])
                    ->sendToDatabase($user);
            } catch (\Throwable $e) {
                Log::warning("ObligationTracker: notify {$user->email} failed: {$e->getMessage()}");
            }
        }

        return $recipients->count();
    }

    /** Numbers for the Data health page (last $days days). */
    public function summary(CdeProject $project, int $days = 30, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $since = $today->subDays($days)->toDateString();

        $items = ProjectObligationItem::withoutGlobalScopes()->with(['obligation' => fn ($q) => $q->withoutGlobalScopes()->with(['party' => fn ($p) => $p->withoutGlobalScopes()])])
            ->where('cde_project_id', $project->id)
            ->where('period_start', '>=', $since)
            ->where('period_start', '<=', $today->toDateString())
            ->get();

        $met = $items->where('status', 'met');
        $missed = $items->where('status', 'missed');
        $assessed = $met->count() + $missed->count();

        $byParty = $items->groupBy(fn ($i) => $i->obligation?->party?->name ?? 'Unassigned')->map(fn ($group) => [
            'met' => $group->where('status', 'met')->count(),
            'late' => $group->where('status', 'met')->where('met_late', true)->count(),
            'missed' => $group->where('status', 'missed')->count(),
            'due' => $group->where('status', 'due')->count(),
        ])->sortByDesc('missed');

        return [
            'completeness' => $assessed ? (int) round($met->count() / $assessed * 100) : null,
            'met' => $met->count(),
            'late' => $met->where('met_late', true)->count(),
            'missed' => $missed->count(),
            'due' => $items->where('status', 'due')->count(),
            'waived' => $items->where('status', 'waived')->count(),
            'by_party' => $byParty->all(),
            'missed_items' => $missed->sortByDesc('period_start')->values(),
        ];
    }
}
