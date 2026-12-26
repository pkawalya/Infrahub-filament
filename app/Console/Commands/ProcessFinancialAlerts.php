<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Quotation;
use App\Services\ModuleNotificationService;
use Illuminate\Console\Command;

class ProcessFinancialAlerts extends Command
{
    protected $signature = 'financial:process-alerts';

    protected $description = 'Flag overdue invoices and warn about quotations that are about to lapse';

    public function handle(ModuleNotificationService $notifications): int
    {
        // One by one, so InvoiceObserver logs the change and tells the company admins.
        $overdue = Invoice::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('status', ['sent', 'partially_paid'])
            ->whereNotNull('due_date')->where('due_date', '<', today())->get();
        $overdue->each(fn (Invoice $invoice) => $invoice->update(['status' => 'overdue']));

        // Offers about to lapse without an answer (subscriptions: infrahub:deadline-reminders).
        $lapsing = Quotation::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('status', ['sent', 'viewed'])
            ->whereDate('valid_until', today()->addDays(3))->get();
        foreach ($lapsing as $quotation) {
            $notifications->notifyAbout($quotation, 'expiring-soon', [$quotation->created_by], [
                'title' => "Quotation {$quotation->quotation_number} lapses in 3 days",
                'body' => trim(($quotation->client?->name ?? '').' · '.$quotation->title, ' ·'),
            ]);
        }

        $this->info("Overdue invoices flagged: {$overdue->count()}. Quotations about to lapse: {$lapsing->count()}.");

        return self::SUCCESS;
    }
}
