<?php

namespace App\Services\Scheduling;

use App\Models\Boq;
use App\Models\BoqItem;
use App\Models\CdeProject;
use App\Models\Expense;
use App\Models\Milestone;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class EvmService
{
    /**
     * Compute Earned Value Management (EVM) & schedule health metrics for a project.
     *
     * @return array{
     *     bac: float,
     *     pv: float,
     *     ev: float,
     *     ac: float,
     *     sv: float,
     *     cv: float,
     *     spi: float|null,
     *     cpi: float|null,
     *     eac: float|null,
     *     etc: float|null,
     *     vac: float|null,
     *     planned_percent: float,
     *     earned_percent: float,
     *     health: string,
     *     health_label: string,
     *     task_count: int,
     *     completed_tasks: int,
     *     overdue_tasks: int,
     *     critical_tasks: int,
     *     slipping_milestones: int,
     *     as_of: string,
     * }
     */
    public function calculate(CdeProject $project, ?Carbon $asOf = null): array
    {
        $asOfDate = ($asOf ? $asOf->copy() : now())->startOfDay();

        $bac = $this->resolveBudgetAtCompletion($project);
        $tasks = $this->loadWorkTasks($project);

        [$plannedRatio, $earnedRatio] = $this->computeProgressRatios($project, $tasks, $asOfDate);

        $pv = round($bac * $plannedRatio, 2);
        $ev = round($bac * $earnedRatio, 2);
        $ac = $this->resolveActualCost($project);

        $sv = round($ev - $pv, 2);
        $cv = round($ev - $ac, 2);

        $spi = $pv > 0 ? round($ev / $pv, 2) : null;
        $cpi = $ac > 0 ? round($ev / $ac, 2) : null;

        $eac = ($cpi !== null && $cpi > 0) ? round($bac / $cpi, 2) : null;
        $etc = $eac !== null ? max(0.0, round($eac - $ac, 2)) : null;
        $vac = $eac !== null ? round($bac - $eac, 2) : null;

        $completedTasks = $tasks->filter(
            fn (Task $task) => $task->status === 'done' || (int) ($task->progress_percent ?? 0) >= 100
        )->count();

        $overdueTasks = $tasks->filter(
            fn (Task $task) => $task->status !== 'done'
                && $task->due_date !== null
                && $task->due_date->copy()->startOfDay()->lt($asOfDate)
        )->count();

        $criticalTasks = $tasks->filter(
            fn (Task $task) => $task->status !== 'done'
                && (
                    $task->priority === 'urgent'
                    || ($task->due_date !== null && $task->due_date->copy()->startOfDay()->lt($asOfDate))
                )
        )->count();

        $slippingMilestones = Milestone::where('cde_project_id', $project->id)
            ->where(function ($query) use ($asOfDate) {
                $query->where('status', 'delayed')
                    ->orWhere(function ($overdue) use ($asOfDate) {
                        $overdue->whereNotIn('status', ['completed', 'cancelled'])
                            ->whereNotNull('target_date')
                            ->whereDate('target_date', '<', $asOfDate->toDateString());
                    });
            })
            ->count();

        $health = $this->determineHealth($spi, $cpi, $overdueTasks, $slippingMilestones);

        return [
            'bac' => $bac,
            'pv' => $pv,
            'ev' => $ev,
            'ac' => $ac,
            'sv' => $sv,
            'cv' => $cv,
            'spi' => $spi,
            'cpi' => $cpi,
            'eac' => $eac,
            'etc' => $etc,
            'vac' => $vac,
            'planned_percent' => round($plannedRatio * 100, 1),
            'earned_percent' => round($earnedRatio * 100, 1),
            'health' => $health,
            'health_label' => match ($health) {
                'critical' => 'Critical',
                'at_risk' => 'At Risk',
                default => 'On Track',
            },
            'task_count' => $tasks->count(),
            'completed_tasks' => $completedTasks,
            'overdue_tasks' => $overdueTasks,
            'critical_tasks' => $criticalTasks,
            'slipping_milestones' => $slippingMilestones,
            'as_of' => $asOfDate->toDateString(),
        ];
    }

    /**
     * Resolve Budget at Completion (BAC) from project budget or BOQ total value.
     */
    private function resolveBudgetAtCompletion(CdeProject $project): float
    {
        if ((float) ($project->budget ?? 0) > 0) {
            return round((float) $project->budget, 2);
        }

        $boqTotal = (float) Boq::where('cde_project_id', $project->id)->sum('total_value');
        if ($boqTotal > 0) {
            return round($boqTotal, 2);
        }

        $boqIds = Boq::where('cde_project_id', $project->id)->pluck('id');
        if ($boqIds->isEmpty()) {
            return 0.0;
        }

        return round((float) BoqItem::whereIn('boq_id', $boqIds)->sum('amount'), 2);
    }

    /**
     * Resolve Actual Cost (AC) from BOQ item actual costs plus approved/paid project expenses.
     */
    private function resolveActualCost(CdeProject $project): float
    {
        $boqIds = Boq::where('cde_project_id', $project->id)->pluck('id');
        $boqActual = $boqIds->isNotEmpty()
            ? (float) BoqItem::whereIn('boq_id', $boqIds)->sum('actual_cost')
            : 0.0;

        $approvedExpenses = (float) Expense::where('cde_project_id', $project->id)
            ->whereIn('status', ['approved', 'paid'])
            ->sum('amount');

        return round($boqActual + $approvedExpenses, 2);
    }

    /**
     * Load non-cancelled work tasks, excluding WBS summary rows when leaf tasks exist.
     *
     * @return Collection<int, Task>
     */
    private function loadWorkTasks(CdeProject $project): Collection
    {
        $allTasks = Task::where('cde_project_id', $project->id)
            ->where('status', '!=', 'cancelled')
            ->get();

        $leafTasks = $allTasks->filter(fn (Task $task) => ! $task->is_summary)->values();

        return $leafTasks->isNotEmpty() ? $leafTasks : $allTasks->values();
    }

    /**
     * Compute weighted planned and earned progress ratios (0.0 to 1.0).
     *
     * @param  Collection<int, Task>  $tasks
     * @return array{0: float, 1: float}
     */
    private function computeProgressRatios(CdeProject $project, Collection $tasks, Carbon $asOfDate): array
    {
        if ($tasks->isEmpty()) {
            return [$this->dateSpanRatio($project->start_date, $project->end_date, $asOfDate), 0.0];
        }

        $weights = $this->resolveTaskWeights($tasks);
        $totalWeight = array_sum($weights);

        if ($totalWeight <= 0) {
            return [0.0, 0.0];
        }

        $weightedPlanned = 0.0;
        $weightedEarned = 0.0;

        foreach ($tasks as $idx => $task) {
            $weight = $weights[$idx];
            $planned = $this->taskPlannedRatio($task, $asOfDate);
            $earned = $this->taskEarnedRatio($task);

            $weightedPlanned += $planned * $weight;
            $weightedEarned += $earned * $weight;
        }

        return [
            min(1.0, max(0.0, $weightedPlanned / $totalWeight)),
            min(1.0, max(0.0, $weightedEarned / $totalWeight)),
        ];
    }

    /**
     * Pick a consistent weighting unit across tasks (cost -> hours -> duration -> equal).
     *
     * @param  Collection<int, Task>  $tasks
     * @return array<int, float>
     */
    private function resolveTaskWeights(Collection $tasks): array
    {
        $allHaveCost = $tasks->every(fn (Task $t) => (float) ($t->baseline_cost ?: $t->fixed_cost ?: 0) > 0);
        if ($allHaveCost) {
            return $tasks->map(fn (Task $t) => (float) ($t->baseline_cost ?: $t->fixed_cost))->all();
        }

        $allHaveHours = $tasks->every(fn (Task $t) => (float) ($t->estimated_hours ?? 0) > 0);
        if ($allHaveHours) {
            return $tasks->map(fn (Task $t) => (float) $t->estimated_hours)->all();
        }

        $anyHasDuration = $tasks->contains(fn (Task $t) => (int) ($t->duration_days ?? 0) > 0);
        if ($anyHasDuration) {
            return $tasks->map(fn (Task $t) => max(1.0, (float) ($t->duration_days ?? 1)))->all();
        }

        return array_fill(0, $tasks->count(), 1.0);
    }

    private function taskPlannedRatio(Task $task, Carbon $asOfDate): float
    {
        $start = $task->baseline_start ?? $task->start_date;
        $finish = $task->baseline_finish ?? $task->due_date;

        return $this->dateSpanRatio($start, $finish, $asOfDate);
    }

    private function taskEarnedRatio(Task $task): float
    {
        if ($task->status === 'done') {
            return 1.0;
        }

        return min(1.0, max(0.0, ((float) ($task->progress_percent ?? 0)) / 100));
    }

    private function dateSpanRatio(?Carbon $start, ?Carbon $finish, Carbon $asOfDate): float
    {
        if (! $start && ! $finish) {
            return 0.0;
        }

        if (! $start && $finish) {
            return $asOfDate->gte($finish->copy()->startOfDay()) ? 1.0 : 0.0;
        }

        if ($start && ! $finish) {
            return $asOfDate->gte($start->copy()->startOfDay()) ? 1.0 : 0.0;
        }

        $startDay = $start->copy()->startOfDay();
        $finishDay = $finish->copy()->startOfDay();

        if ($asOfDate->lt($startDay)) {
            return 0.0;
        }

        if ($asOfDate->gte($finishDay)) {
            return 1.0;
        }

        $totalDays = max(1, $startDay->diffInDays($finishDay));
        $elapsedDays = $startDay->diffInDays($asOfDate);

        return min(1.0, max(0.0, $elapsedDays / $totalDays));
    }

    private function determineHealth(?float $spi, ?float $cpi, int $overdueTasks, int $slippingMilestones): string
    {
        if (($spi !== null && $spi < 0.85) || ($cpi !== null && $cpi < 0.85)) {
            return 'critical';
        }

        if (($spi !== null && $spi < 0.95) || ($cpi !== null && $cpi < 0.95) || $overdueTasks > 0 || $slippingMilestones > 0) {
            return 'at_risk';
        }

        return 'on_track';
    }
}
