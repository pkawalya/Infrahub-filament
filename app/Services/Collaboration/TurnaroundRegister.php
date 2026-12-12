<?php

namespace App\Services\Collaboration;

use App\Models\CdeProject;
use App\Models\HandOffTurn;
use App\Models\ProjectParty;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who is holding things up: per party, how long they take to pass items on,
 * how often within the time allowed, and what they hold now — from the
 * hand-off history (one row per turn).
 */
class TurnaroundRegister
{
    public const TYPES = [
        'rfi' => 'RFIs',
        'submittal' => 'Submittals',
        'submittal_review' => 'Submittal reviews',
        'ncr' => 'NCRs',
        'change_order' => 'Variations',
        'claim' => 'Claims',
    ];

    public const BUCKETS = ['0–7 days' => [0, 7], '8–14 days' => [8, 14], '15–28 days' => [15, 28], 'Over 28 days' => [29, null]];

    /**
     * One row per party (plus "Unassigned" for turns held by a person outside any party).
     *
     * @param  list<string>  $types
     */
    public function byParty(CdeProject $project, array $types = [], ?int $sinceDays = null): Collection
    {
        $now = now();
        $today = $now->toDateString();
        $rows = $this->base($project, $types)
            ->when($sinceDays, fn ($q) => $q->where(fn ($w) => $w->whereNull('ended_at')->orWhere('ended_at', '>=', $now->copy()->subDays($sinceDays))))
            ->groupBy('project_party_id')
            ->selectRaw('project_party_id,
                SUM(ended_at IS NULL) AS open_now,
                SUM(ended_at IS NULL AND due_date < ?) AS overdue_now,
                SUM(ended_at IS NOT NULL) AS completed,
                AVG(CASE WHEN ended_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, started_at, ended_at) END) / 24 AS avg_days,
                SUM(ended_at IS NOT NULL AND due_date IS NOT NULL) AS completed_with_due,
                SUM(ended_at IS NOT NULL AND due_date IS NOT NULL AND DATE(ended_at) <= due_date) AS on_time,
                MAX(CASE WHEN ended_at IS NULL THEN TIMESTAMPDIFF(HOUR, started_at, ?) END) / 24 AS oldest_open_days', [$today, $now])
            ->get();

        $parties = ProjectParty::withoutGlobalScopes()->where('cde_project_id', $project->id)->get()->keyBy('id');
        $labels = app(\App\Services\ProjectStandards::class)->roleOptions($project);

        return $rows->map(function ($r) use ($parties, $labels) {
            $party = $r->project_party_id ? $parties->get($r->project_party_id) : null;

            return [
                'party_id' => $r->project_party_id ? (int) $r->project_party_id : null,
                'party' => $party?->name ?? 'Individuals (no party)',
                'role' => $party ? ($labels[$party->role] ?? $party->role) : '—',
                'open_now' => (int) $r->open_now,
                'overdue_now' => (int) $r->overdue_now,
                'completed' => (int) $r->completed,
                'avg_days' => $r->avg_days !== null ? round((float) $r->avg_days, 1) : null,
                'on_time_pct' => (int) $r->completed_with_due > 0 ? (int) round($r->on_time / $r->completed_with_due * 100) : null,
                'oldest_open_days' => $r->oldest_open_days !== null ? (int) floor((float) $r->oldest_open_days) : null,
            ];
        })->sortByDesc(fn ($r) => [$r['overdue_now'], $r['open_now']])->values();
    }

    /**
     * Open items by how long they have been waiting, per record type.
     *
     * @return array<string, array<string, int>> type => bucket => count
     */
    public function ageing(CdeProject $project, array $types = []): array
    {
        $cases = collect(self::BUCKETS)->map(function ($range, $label) {
            [$from, $to] = $range;
            $cond = 'DATEDIFF(?, started_at) >= '.$from.($to !== null ? ' AND DATEDIFF(?, started_at) <= '.$to : '');

            return [$cond, $to !== null ? 2 : 1];
        });

        $select = ['record_type'];
        $bindings = [];
        $i = 0;
        foreach ($cases as $label => [$cond, $n]) {
            $select[] = "SUM({$cond}) AS b{$i}";
            array_push($bindings, ...array_fill(0, $n, now()->toDateString()));
            $i++;
        }

        $rows = $this->base($project, $types)->whereNull('ended_at')->groupBy('record_type')
            ->selectRaw(implode(', ', $select), $bindings)->get();

        $out = [];
        foreach ($rows as $row) {
            $i = 0;
            foreach (array_keys(self::BUCKETS) as $label) {
                $out[$row->record_type][$label] = (int) $row->{'b'.$i++};
            }
        }

        return $out;
    }

    /** Everything open now (optionally for one party), oldest first. */
    public function openItems(CdeProject $project, array $types = [], ?int $partyId = null, int $limit = 200): Collection
    {
        return HandOffTurn::withoutGlobalScopes()->with(['turnable', 'party:id,name', 'group:id,name', 'user:id,name'])
            ->where('cde_project_id', $project->id)->whereNull('ended_at')
            ->when($types, fn ($q) => $q->whereIn('record_type', $types))
            ->when($partyId !== null, fn ($q) => $partyId === 0 ? $q->whereNull('project_party_id') : $q->where('project_party_id', $partyId))
            ->orderBy('started_at')->limit($limit)->get()
            ->filter(fn (HandOffTurn $t) => $t->turnable !== null)->values();
    }

    protected function base(CdeProject $project, array $types)
    {
        return DB::table('hand_off_turns')->where('cde_project_id', $project->id)
            ->when($types, fn ($q) => $q->whereIn('record_type', $types));
    }
}
