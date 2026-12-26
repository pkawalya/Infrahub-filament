<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\Tender;
use App\Models\User;
use App\Services\ModuleNotificationService;

class TenderObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(Tender $tender): void
    {
        if ($tender->assigned_to) {
            $assignee = User::find($tender->assigned_to);
            if ($assignee) {
                $this->notifications->notifyUser('tender-created', $assignee, [
                    'tender_reference' => $tender->reference ?? '',
                    'tender_title' => $tender->title ?? '',
                    'client_name' => $tender->client_name ?? '',
                    'estimated_value' => number_format($tender->estimated_value ?? 0, 2),
                    'submission_deadline' => $tender->submission_deadline?->format('M d, Y') ?? 'No deadline',
                    'created_by' => auth()->user()?->name ?? 'System',
                ], \App\Support\RecordUrl::for($tender));
            }
        }
    }

    public function updated(Tender $tender): void
    {
        if ($tender->isDirty('assigned_to')) {
            $this->notifications->notifyAbout($tender, 'tender-assigned', [$tender->assigned_to], [
                'tender_reference' => $tender->reference ?? '',
                'tender_title' => $tender->title ?? '',
                'client_name' => $tender->client_name ?? '',
                'actioned_by' => auth()->user()?->name ?? 'System',
            ]);
        }

        if (! $tender->isDirty('status')) {
            return;
        }

        $vars = [
            'tender_reference' => $tender->reference ?? '',
            'tender_title' => $tender->title ?? '',
            'status' => Tender::$statuses[$tender->status] ?? ucfirst(str_replace('_', ' ', $tender->status)),
            'client_name' => $tender->client_name ?? '',
            'actioned_by' => auth()->user()?->name ?? 'System',
        ];

        $url = \App\Support\RecordUrl::for($tender);

        CdeActivityLog::record(
            $tender,
            'status_changed',
            "Tender '{$tender->reference}' status changed to '{$tender->status}'",
            ['from' => $tender->getOriginal('status'), 'to' => $tender->status],
        );

        // The person in charge; on award or loss whoever entered the tender as well
        $this->notifications->notifyAbout($tender, "tender-{$tender->status}", [
            $tender->assigned_to,
            in_array($tender->status, ['awarded', 'lost'], true) ? $tender->created_by : null,
        ], $vars);
    }

    public function deleted(Tender $tender): void
    {
        $assignee = $tender->assigned_to ? User::find($tender->assigned_to) : null;
        if ($assignee) {
            $this->notifications->notifyUser('tender-deleted', $assignee, [
                'tender_reference' => $tender->reference ?? '',
                'tender_title' => $tender->title ?? '',
            ]);
        }
    }
}
