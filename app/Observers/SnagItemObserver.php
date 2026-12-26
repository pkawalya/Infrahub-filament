<?php

namespace App\Observers;

use App\Models\SnagItem;
use App\Models\User;
use App\Services\ModuleNotificationService;

class SnagItemObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(SnagItem $snag): void
    {
        if (! $snag->assigned_to) {
            return;
        }

        $assignee = User::find($snag->assigned_to);
        if (! $assignee) {
            return;
        }

        $this->notifications->notifyUser('snag-created', $assignee, [
            'snag_number' => $snag->snag_number ?? '',
            'snag_title' => $snag->title ?? '',
            'severity' => ucfirst($snag->severity ?? ''),
            'location' => $snag->location ?? '',
            'due_date' => $snag->due_date?->format('M d, Y') ?? 'No deadline',
            'project_name' => $snag->project?->name ?? '',
            'reported_by' => auth()->user()?->name ?? 'System',
        ], \App\Support\RecordUrl::for($snag));
    }

    public function updated(SnagItem $snag): void
    {
        if (! $snag->isDirty('status') && ! $snag->isDirty('assigned_to')) {
            return;
        }

        $vars = [
            'snag_number' => $snag->snag_number ?? '',
            'snag_title' => $snag->title ?? '',
            'status' => ucfirst(str_replace('_', ' ', $snag->status)),
            'severity' => ucfirst($snag->severity ?? ''),
            'location' => $snag->location ?? '',
            'due_date' => $snag->due_date?->format('M d, Y') ?? 'No deadline',
            'reported_by' => auth()->user()?->name ?? 'System',
            'project_name' => $snag->project?->name ?? '',
            'actioned_by' => auth()->user()?->name ?? 'System',
        ];

        $url = \App\Support\RecordUrl::for($snag);

        // Put back to open: whoever fixed it has to look again
        if ($snag->isDirty('status') && $snag->status === 'open' && ! $snag->isDirty('assigned_to')) {
            $this->notifications->notifyAbout($snag, 'snag-reopened', [$snag->assigned_to], $vars);
        }

        if ($snag->isDirty('status') && in_array($snag->status, ['resolved', 'verified', 'closed'], true)) {
            // Notify the reporter
            $reporter = User::find($snag->reported_by);
            if ($reporter && $reporter->id !== auth()->id()) {
                $this->notifications->notifyUser('snag-resolved', $reporter, $vars, $url);
            }
        }

        // Notify on reassignment
        if ($snag->isDirty('assigned_to') && $snag->assigned_to) {
            $newAssignee = User::find($snag->assigned_to);
            if ($newAssignee && $newAssignee->id !== auth()->id()) {
                $this->notifications->notifyUser('snag-created', $newAssignee, $vars, $url);
            }
        }
    }
}
