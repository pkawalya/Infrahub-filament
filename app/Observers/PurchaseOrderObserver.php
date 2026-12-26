<?php

namespace App\Observers;

use App\Models\CdeActivityLog;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\ModuleNotificationService;

class PurchaseOrderObserver
{
    public function __construct(protected ModuleNotificationService $notifications) {}

    public function updated(PurchaseOrder $po): void
    {
        if (! $po->isDirty('status')) {
            return;
        }

        CdeActivityLog::record(
            $po,
            'status_changed',
            "Purchase order '{$po->po_number}' status changed to '{$po->status}'",
            ['from' => $po->getOriginal('status'), 'to' => $po->status],
        );

        $vars = [
            'po_number' => $po->po_number ?? '',
            'status' => PurchaseOrder::$statuses[$po->status] ?? $po->status,
            'total_amount' => number_format($po->total_amount ?? 0, 2),
            'supplier' => $po->supplier?->name ?? '',
            'project_name' => $po->cdeProject?->name ?? '',
            'actioned_by' => auth()->user()?->name ?? 'System',
        ];

        $url = \App\Support\RecordUrl::for($po);

        match ($po->status) {
            'submitted' => $this->notifications->notifyCompanyAdmins(
                'po-submitted',
                $po->company_id,
                $vars,
                $url
            ),
            'approved' => $this->notifyCreator($po, 'po-approved', $vars, $url),
            'rejected' => $this->notifyCreator($po, 'po-rejected', array_merge($vars, [
                'rejection_reason' => $po->rejection_reason ?? '',
            ]), $url),
            'received' => $this->notifyCreator($po, 'po-received', $vars, $url),
            'ordered', 'partially_received', 'cancelled' => $this->notifyCreator($po, "po-{$po->status}", $vars, $url),
            default => null,
        };
    }

    protected function notifyCreator(PurchaseOrder $po, string $slug, array $vars, string $url): void
    {
        $creator = User::find($po->created_by);
        if ($creator && $creator->id !== auth()->id()) {
            $this->notifications->notifyUser($slug, $creator, $vars, $url);
        }
    }
}
