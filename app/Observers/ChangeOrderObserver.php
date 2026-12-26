<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\ChangeOrder;
use App\Models\User;
use App\Services\ModuleNotificationService;

class ChangeOrderObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(ChangeOrder $co): void
    {
        // Derive project from the linked contract
        $project = $co->project ?? $co->contract?->primaryProject();
        if (! $project) {
            return;
        }

        $this->notifications->notifyProjectTeam(
            'change-order-created',
            $project->id,
            [
                'co_reference' => $co->co_number,
                'co_title' => $co->title,
                'amount' => number_format($co->amount ?? 0, 2),
                'status' => ChangeOrder::$statuses[$co->status] ?? 'New',
                'requested_by' => $co->requester?->name ?? 'Unknown',
            ],
            \App\Support\RecordUrl::for($co),
            auth()->id(),
            'see_contracts',
        );
    }

    public function updated(ChangeOrder $co): void
    {
        if ($co->isDirty('status')) {
            CdeActivityLog::record(
                $co,
                'status_changed',
                "Change order '{$co->co_number}' status changed to '{$co->status}'",
                ['from' => $co->getOriginal('status'), 'to' => $co->status],
            );

            if (in_array($co->status, ['submitted', 'approved', 'rejected', 'implemented'], true)) {
                $project = $co->project ?? $co->contract?->primaryProject();
                $people = collect([$co->requested_by ? User::find($co->requested_by) : null]);
                if (in_array($co->status, ['submitted', 'approved'], true)) {
                    $people = $people->merge($this->notifications->companyAdmins($co->company_id));
                }

                $this->notifications->notify("change-order-{$co->status}", $people, [
                    'co_reference' => $co->co_number,
                    'co_title' => $co->title,
                    'amount' => number_format((float) $co->amount, 2),
                    'status' => ChangeOrder::$statuses[$co->status] ?? $co->status,
                    'project_name' => $project?->name ?? '',
                    'actioned_by' => auth()->user()?->name ?? 'System',
                ], \App\Support\RecordUrl::for($co), $co->company_id);
            }
        }
    }
}
