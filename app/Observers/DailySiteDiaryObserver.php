<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\DailySiteDiary;
use App\Models\DailySiteLog;
use App\Services\ModuleNotificationService;
use App\Support\RecordUrl;

/**
 * Site diaries and daily site logs: who has to approve them, and what became of them.
 * A log has a status; a diary has none and counts as approved once approved_at is set.
 */
class DailySiteDiaryObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(DailySiteDiary|DailySiteLog $record): void
    {
        $waiting = $record instanceof DailySiteLog ? $record->status === 'submitted' : ! $record->approved_at;
        if ($waiting) {
            $this->askApproval($record);
        }
    }

    public function updated(DailySiteDiary|DailySiteLog $record): void
    {
        if ($record instanceof DailySiteDiary) {
            if ($record->isDirty('approved_at') && $record->approved_at) {
                $this->decided($record, 'approved');
            }

            return;
        }

        if (! $record->isDirty('status')) {
            return;
        }

        CdeActivityLog::record(
            $record,
            'status_changed',
            "Site log for {$record->log_date?->format('M d, Y')} status changed to '{$record->status}'",
            ['from' => $record->getOriginal('status'), 'to' => $record->status],
        );

        match ($record->status) {
            'submitted' => $this->askApproval($record),
            'approved', 'rejected' => $this->decided($record, $record->status),
            default => null,
        };
    }

    /** The people on the project who may approve site records; the company admins if there is nobody. */
    protected function askApproval(DailySiteDiary|DailySiteLog $record): void
    {
        $people = $this->notifications->projectTeam($record->cde_project_id ? (int) $record->cde_project_id : null, 'approve_site_logs')
            ->where('id', '!=', auth()->id());
        if ($people->isEmpty()) {
            $people = $this->notifications->companyAdmins($record->company_id);
        }

        $this->notifications->notify('site-diary-submitted', $people, $this->vars($record) + [
            'submitted_by' => auth()->user()?->name ?? 'System',
            'weather' => $record->weather ?? '',
            'total_workers' => $record->workers_on_site ?? 0,
        ], RecordUrl::for($record), $record->company_id);
    }

    protected function decided(DailySiteDiary|DailySiteLog $record, string $decision): void
    {
        $author = $record instanceof DailySiteLog ? $record->created_by : $record->prepared_by;
        $by = auth()->user()?->name ?? 'System';

        $this->notifications->notifyAbout($record, "site-diary-{$decision}", [$author], $this->vars($record) + ['approved_by' => $by, 'actioned_by' => $by]);
    }

    protected function vars(DailySiteDiary|DailySiteLog $record): array
    {
        return [
            'diary_date' => ($record instanceof DailySiteLog ? $record->log_date : $record->diary_date)?->format('M d, Y') ?? '',
            'project_name' => $record->project?->name ?? '',
        ];
    }
}
