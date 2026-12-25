<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Quotation;

class FinancialPrintController extends Controller
{
    /** The same "who can see" rules as the project pages (see ProjectVisibility). */
    private function authorizeProjectRecord(\Illuminate\Database\Eloquent\Model $record, string $what): void
    {
        abort_unless(app(\App\Services\ProjectVisibility::class)->sees(auth()->user(), $record), 403, "You do not have access to this {$what}.");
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
