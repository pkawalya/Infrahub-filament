<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsEveryCompany;
use App\Models\CdeActivityLog;
use App\Models\CdeProject;
use App\Models\DocumentSubmission;
use App\Models\Ncr;
use App\Models\SafetyInspection;
use App\Models\SnagItem;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ModuleNotificationService;
use App\Support\RecordUrl;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Overdue work: one message per person with everything that is late, and one per
 * project for its manager. Sent the day after something becomes overdue and
 * again on Mondays, not every day.
 */
class EscalateOverdueItems extends Command
{
    use ReadsEveryCompany;

    protected $signature = 'sheq:escalate-overdue';

    protected $description = 'Tell people about their overdue tasks, work orders, NCRs, submissions, inspections and snags';

    public function handle(ModuleNotificationService $notifications): int
    {
        $items = $this->overdue();
        $this->info("Found {$items->count()} overdue item(s)");

        foreach ($items->where('new', true) as $item) {
            CdeActivityLog::record($item['record'], 'escalated', "{$item['label']} is overdue (due: {$item['due']->format('M d, Y')})");
        }
        foreach ($items as $item) {
            if ($item['record'] instanceof DocumentSubmission && $item['record']->status !== 'overdue') {
                $item['record']->update(['status' => 'overdue']);
            }
        }

        foreach ($items->whereNotNull('user_id')->groupBy(fn ($i) => $i['user_id'].'-'.$i['record']->company_id) as $mine) {
            $user = $mine->first()['user'];
            if ($user && $this->isTime($mine)) {
                $this->send($notifications, 'overdue-mine', $user, $mine, 'You have '.$this->count($mine).' overdue');
            }
        }

        $projects = CdeProject::withoutGlobalScopes()->whereIn('id', $items->pluck('project_id')->filter()->unique())->get()->keyBy('id');
        foreach ($items->whereNotNull('project_id')->groupBy('project_id') as $projectId => $late) {
            $project = $projects->get($projectId);
            $manager = $this->reachable($project?->manager_id, $project?->company_id, $projectId);
            $others = $late->where('user_id', '!=', $manager?->id); // their own are in the message above
            if ($manager && $others->isNotEmpty() && $this->isTime($others)) {
                $this->send($notifications, 'overdue-project', $manager, $others, "{$projects[$projectId]->name}: ".$this->count($others).' overdue', $projects[$projectId]);
            }
        }

        return self::SUCCESS;
    }

    protected function send(ModuleNotificationService $notifications, string $slug, User $user, Collection $items, string $title, ?CdeProject $project = null): void
    {
        $sorted = $items->sortBy(fn ($i) => $i['due']->timestamp)->values();
        $notifications->notify($slug, [$user], [
            'title' => $title,
            'lines' => $sorted->take(20)->map(fn ($i) => "{$i['label']} (due {$i['due']->format('j M')})")->all(),
        ], RecordUrl::for($project ?? $sorted->first()['record']), $sorted->first()['record']->company_id,
            key: $slug.':'.($project->id ?? 'c'.$sorted->first()['record']->company_id), quietDays: 1);
    }

    /** Something became overdue yesterday, or it is Monday. */
    protected function isTime(Collection $items): bool
    {
        return today()->isMonday() || $items->contains('new', true);
    }

    protected function count(Collection $items): string
    {
        return $items->count().' '.($items->count() === 1 ? 'item' : 'items');
    }

    /** @return Collection<int, array{record: Model, label: string, due: \Carbon\Carbon, user: ?User, user_id: ?int, project_id: ?int, new: bool}> */
    protected function overdue(): Collection
    {
        $late = fn (string $class, string $due) => $this->every($class)
            ->whereNotNull($due)->where($due, '<', today())
            ->where(fn ($q) => $q->whereNull('cde_project_id')->orWhereIn('cde_project_id', CdeProject::withoutGlobalScopes()
                ->whereNull('deleted_at')->whereIn('status', ['active', 'planning'])->select('id')));

        $sets = [
            // NCRs with a turn are chased by handoffs:escalate, those in sign-off by their steps.
            [$late(Ncr::class, 'due_date')->whereIn('status', ['open', 'investigating', 'corrective_action'])
                ->whereNull('ball_in_court_user_id')->whereNull('ball_in_court_party_id')->whereDoesntHave('openReview'),
                'due_date', 'assigned_to', fn ($r) => "NCR {$r->ncr_number} {$r->title}"],
            [$late(DocumentSubmission::class, 'due_date')->whereIn('status', ['pending', 'overdue']),
                'due_date', 'submitted_by', fn ($r) => "Document {$r->title}"],
            [$late(SafetyInspection::class, 'scheduled_date')->whereIn('status', ['scheduled', 'in_progress']),
                'scheduled_date', 'inspector_id', fn ($r) => "Inspection {$r->title}"],
            [$late(SnagItem::class, 'due_date')->whereIn('status', ['open', 'in_progress']),
                'due_date', 'assigned_to', fn ($r) => "Snag {$r->snag_number} {$r->title}"],
            [$late(Task::class, 'due_date')->whereNotIn('status', ['done', 'cancelled'])->where(fn ($q) => $q->whereNull('is_summary')->orWhere('is_summary', false)),
                'due_date', 'assigned_to', fn ($r) => "Task {$r->title}"],
            [$late(WorkOrder::class, 'due_date')->whereNotIn('status', ['completed', 'cancelled']),
                'due_date', 'assigned_to', fn ($r) => "Work order {$r->wo_number} {$r->title}"],
        ];

        return collect($sets)->flatMap(fn (array $set) => $set[0]->get()->map(fn (Model $record) => [
            'record' => $record,
            'label' => trim($set[3]($record)),
            'due' => \Carbon\Carbon::parse($record->{$set[1]}),
            'user' => $user = $this->reachable((int) $record->{$set[2]}, (int) $record->company_id, (int) $record->cde_project_id ?: null),
            'user_id' => $user?->id, // someone who left: only the project manager hears of it
            'project_id' => $record->cde_project_id ? (int) $record->cde_project_id : null,
            'new' => \Carbon\Carbon::parse($record->{$set[1]})->isYesterday(),
        ]));
    }
}
