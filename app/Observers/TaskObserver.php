<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\Task;
use App\Services\ModuleNotificationService;

class TaskObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    private static bool $noNotice = false;

    /** For work that sends one message about many tasks (TaskAssignment). */
    public static function withoutAssignmentNotice(callable $work): void
    {
        $before = self::$noNotice;
        self::$noNotice = true;
        try {
            $work();
        } finally {
            self::$noNotice = $before;
        }
    }

    public static function tellAssignee(ModuleNotificationService $notifications, Task $task): void
    {
        $notifications->notifyAbout($task, 'task-assigned', [$task->assigned_to], [
            'task_title' => $task->title,
            'task_description' => \Illuminate\Support\Str::limit(trim(strip_tags((string) $task->description)), 300),
            'task_status' => Task::$statuses[$task->status] ?? '',
            'task_priority' => ucfirst($task->priority ?? 'Normal'),
            'task_due_date' => $task->due_date?->format('M d, Y') ?? 'No deadline',
            'project_name' => $task->project?->name ?? '',
            'assigned_by' => auth()->user()?->name ?? 'System',
        ]);
    }

    public function created(Task $task): void
    {
        if ($task->assigned_to && ! self::$noNotice) {
            self::tellAssignee($this->notifications, $task);
        }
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
        if ($task->isDirty('assigned_to') && $task->assigned_to && ! self::$noNotice) {
            self::tellAssignee($this->notifications, $task);
        }
    }
}
