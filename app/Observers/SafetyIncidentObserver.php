<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\SafetyIncident;
use App\Services\ModuleNotificationService;
use App\Services\Webhooks\WebhookDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SafetyIncidentObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(SafetyIncident $incident): void
    {
        $severity = $incident->severity ?? 'unknown';
        $slug = in_array($severity, ['critical', 'high']) ? 'safety-incident-critical' : 'safety-incident-reported';

        $vars = [
            'incident_title' => $incident->title ?? 'Safety Incident',
            'severity' => ucfirst($severity),
            'location' => $incident->location ?? '',
            'reported_by' => auth()->user()?->name ?? 'System',
            'project_name' => $incident->project?->name ?? '',
            'incident_date' => $incident->incident_date?->format('M d, Y') ?? now()->format('M d, Y'),
        ];

        $url = \App\Support\RecordUrl::for($incident);

        // The project team; for critical/high severity the company admins as well (once each)
        $people = $this->notifications->projectTeam($incident->cde_project_id ? (int) $incident->cde_project_id : null, SafetyIncident::visibilityPermission());
        if (in_array($severity, ['critical', 'high'])) {
            $people = $people->merge($this->notifications->companyAdmins($incident->company_id));
        }

        CdeActivityLog::record(
            $incident,
            'created',
            "Safety incident '{$incident->incident_number}' reported (severity: {$incident->severity})",
        );

        $this->notifications->notify($slug, $people, $vars, $url, $incident->company_id);

        if (! $incident->is_ptw && $incident->company_id) {
            $companyId = (int) $incident->company_id;
            $payload = [
                'id' => $incident->id,
                'incident_number' => $incident->incident_number,
                'title' => $incident->title,
                'severity' => $incident->severity,
                'type' => $incident->type,
                'project_id' => $incident->cde_project_id,
            ];

            DB::afterCommit(function () use ($companyId, $payload): void {
                try {
                    app(WebhookDispatcher::class)->dispatch($companyId, 'sheq.incident_reported', $payload);
                } catch (\Throwable $e) {
                    Log::warning('Failed to dispatch sheq.incident_reported webhook', [
                        'company_id' => $companyId,
                        'incident_id' => $payload['id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        }
    }

    public function updated(SafetyIncident $incident): void
    {
        if (! $incident->isDirty('status')) {
            return;
        }

        CdeActivityLog::record(
            $incident,
            'status_changed',
            "Safety incident '{$incident->incident_number}' status changed to '{$incident->status}'",
            ['from' => $incident->getOriginal('status'), 'to' => $incident->status],
        );

        $this->notifications->notifyAbout($incident, 'safety-incident-status', [$incident->reported_by, $incident->investigated_by], [
            'incident_number' => $incident->incident_number ?? '',
            'incident_title' => $incident->title ?? '',
            'status' => SafetyIncident::$statuses[$incident->status] ?? $incident->status,
            'project_name' => $incident->project?->name ?? '',
            'actioned_by' => auth()->user()?->name ?? 'System',
        ]);
    }
}
