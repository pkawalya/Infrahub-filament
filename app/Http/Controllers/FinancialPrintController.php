<?php

namespace App\Http\Controllers;

use App\Models\CdeProject;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Quotation;
use App\Services\ProjectVisibility;
use Illuminate\Database\Eloquent\Model;

class FinancialPrintController extends Controller
{
    /**
     * The same people as the pages these print buttons are on: those on the
     * project whose party sees such records, and for invoices also staff who
     * may open the company's invoice list.
     */
    private function authorizeProjectRecord(Model $record, string $what): void
    {
        $user = auth()->user();
        $visibility = app(ProjectVisibility::class);
        $project = $record->cde_project_id ? CdeProject::find($record->cde_project_id) : null;

        $allowed = $visibility->sees($user, $record) && (
            $user->canManageCompany()
            || ($project && $visibility->isOpen($user, $project))
            || ($record instanceof Invoice && $user->user_type !== 'client' && ! $user->isExternal() && $user->can('view', $record))
        );

        abort_unless($allowed, 403, "You do not have access to this {$what}.");
    }

    public function printInvoice(Invoice $invoice)
    {
        // SECURITY: Verify the invoice belongs to the user's company
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }
        if (! $user->isSuperAdmin() && $invoice->company_id !== $user->company_id) {
            abort(403, 'You do not have access to this invoice.');
        }
        $this->authorizeProjectRecord($invoice, 'invoice');

        $invoice->load(['client', 'cdeProject', 'workOrder', 'items', 'payments.recorder', 'creator']);
        $company = $invoice->company ?? $user->company;

        return view('print.invoice', compact('invoice', 'company'));
    }

    public function printReceipt(InvoicePayment $payment)
    {
        // SECURITY: Verify the receipt belongs to the user's company
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }

        $payment->load(['invoice.client', 'invoice.company', 'recorder']);

        if (! $user->isSuperAdmin() && ($payment->invoice?->company_id !== $user->company_id)) {
            abort(403, 'You do not have access to this receipt.');
        }
        abort_unless($payment->invoice, 404);
        $this->authorizeProjectRecord($payment->invoice, 'receipt');

        $company = $payment->invoice?->company ?? $user->company;

        return view('print.receipt', compact('payment', 'company'));
    }

    public function printQuotation(Quotation $quotation)
    {
        // SECURITY: Verify the quotation belongs to the user's company
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }
        if (! $user->isSuperAdmin() && $quotation->company_id !== $user->company_id) {
            abort(403, 'You do not have access to this quotation.');
        }
        $this->authorizeProjectRecord($quotation, 'quotation');

        $quotation->load(['client', 'project', 'items', 'creator']);
        $company = $quotation->company ?? $user->company;

        return view('print.quotation', compact('quotation', 'company'));
    }
}
