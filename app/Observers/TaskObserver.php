<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\Task;
use App\Models\User;
use App\Services\ModuleNotificationService;

class TaskObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(Task $task): void
    {
        if (! $task->assigned_to) {
            return;
        }

        $assignee = User::find($task->assigned_to);
        if (! $assignee) {
            return;
        }

        $this->notifications->notifyUser('task-assigned', $assignee, [
            'task_title' => $task->title,
            'task_priority' => $task->priority ?? 'Normal',
            'task_due_date' => $task->due_date?->format('M d, Y') ?? 'No deadline',
            'project_name' => $task->project?->name ?? '',
            'assigned_by' => auth()->user()?->name ?? 'System',
        ], \App\Support\RecordUrl::for($task));
    }

    public function updated(Task $task): void
    {
        if ($task->isDirty('status')) {
            CdeActivityLog::record(
                $task,
                'status_changed',
                "Task '{$task->title}' status changed to '{$task->status}'",
                ['from' => $task->getOriginal('status'), 'to' => $task->status],
            );
        }

        // Tell whoever set the task when it is done, needs checking or is stuck
        $slug = $task->isDirty('status') ? ['done' => 'task-completed', 'review' => 'task-review', 'blocked' => 'task-blocked'][$task->status] ?? null : null;
        if ($slug) {
            $by = auth()->user()?->name ?? 'System';
            $this->notifications->notifyAbout($task, $slug, [$task->created_by, $task->status === 'blocked' ? $task->project?->manager_id : null], [
                'task_title' => $task->title,
                'completed_by' => $by,
                'actioned_by' => $by,
                'project_name' => $task->project?->name ?? '',
            ]);
        }

        // Notify on reassignment
        if ($task->isDirty('assigned_to') && $task->assigned_to) {
            $newAssignee = User::find($task->assigned_to);
            if ($newAssignee && $newAssignee->id !== auth()->id()) {
                $this->notifications->notifyUser('task-assigned', $newAssignee, [
                    'task_title' => $task->title,
                    'task_priority' => $task->priority ?? 'Normal',
                    'task_due_date' => $task->due_date?->format('M d, Y') ?? 'No deadline',
                    'project_name' => $task->project?->name ?? '',
                    'assigned_by' => auth()->user()?->name ?? 'System',
                ], \App\Support\RecordUrl::for($task));
            }
        }
    }
}
