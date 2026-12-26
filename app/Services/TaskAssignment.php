<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use App\Observers\TaskObserver;
use Illuminate\Support\Collection;

/** Gives many tasks to people at once, with one message per person instead of one per task. */
class TaskAssignment
{
    public function __construct(protected ModuleNotificationService $notifications, protected ProjectVisibility $visibility) {}

    /**
     * Summary tasks are headings and stay without a person.
     *
     * @param  Collection<int, Task>  $tasks  of one project
     * @return int how many tasks were given to someone else than before
     */
    public function assign(Collection $tasks, User $to): int
    {
        $tasks = $tasks->filter(fn (Task $task) => ! $task->is_summary && (int) $task->assigned_to !== (int) $to->id)->values();
        TaskObserver::withoutAssignmentNotice(fn () => $tasks->each(fn (Task $task) => $task->update(['assigned_to' => $to->id])));

        $open = $tasks->reject(fn (Task $task) => in_array($task->status, ['done', 'cancelled'], true))
            ->sortBy(fn (Task $task) => $task->due_date?->timestamp ?? PHP_INT_MAX)->values();
        if ($open->count() === 1) {
            TaskObserver::tellAssignee($this->notifications, $open->first());
        } elseif ($open->isNotEmpty()) {
            $first = $open->first();
            $this->notifications->notifyAbout($first, 'tasks-assigned', [$to->id], [
                'title' => $open->count().' tasks assigned to you'.($first->project ? ' · '.$first->project->name : ''),
                'lines' => $open->take(20)->map(fn (Task $task) => $task->title.($task->due_date ? ' (due '.$task->due_date->format('j M').')' : ''))
                    ->when($open->count() > 20, fn ($lines) => $lines->push('and '.($open->count() - 20).' more'))->all(),
            ], $first->project);
        }

        return $tasks->count();
    }

    /**
     * Imported schedules name their people: give the tasks to those who are on the project.
     *
     * @param  array<int, list<array{name: string, email: string}>>  $people  task id => people in the file
     */
    public function matchImported(int $companyId, int $projectId, array $people): int
    {
        $team = $this->visibility->assignable($companyId, $projectId)->get();
        $byEmail = $team->keyBy(fn (User $user) => mb_strtolower($user->email));
        $key = fn (string $name) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
        $byName = $team->groupBy(fn (User $user) => $key($user->name))->filter(fn ($same) => $same->count() === 1)->map->first();

        $found = [];
        foreach ($people as $taskId => $named) {
            foreach ($named as $person) {
                if ($user = $byEmail[mb_strtolower(trim($person['email']))] ?? $byName[$key($person['name'])] ?? null) {
                    $found[$user->id][] = $taskId;
                    break;
                }
            }
        }

        $assigned = 0;
        foreach ($found as $userId => $taskIds) {
            $tasks = Task::withoutGlobalScope('visibility')->where('cde_project_id', $projectId)->whereIn('id', $taskIds)->get();
            $assigned += $this->assign($tasks, $team->firstWhere('id', $userId));
        }

        return $assigned;
    }
}
