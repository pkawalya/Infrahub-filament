<?php

namespace App\Observers;

use App\Models\Appointment;
use App\Models\BoqVarianceAlert;
use App\Models\CdeDocumentComment;
use App\Models\CdeProject;
use App\Models\Claim;
use App\Models\Contract;
use App\Models\ContractPayment;
use App\Models\DocumentShare;
use App\Models\DrawingPin;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Milestone;
use App\Models\Quotation;
use App\Models\RecordMessage;
use App\Models\Rfi;
use App\Models\SheqRiskAssessment;
use App\Models\SubcontractorPackage;
use App\Models\TenderBid;
use App\Models\Transmittal;
use App\Models\User;
use App\Services\ModuleNotificationService;
use App\Services\ProjectResponsibilityMatrix;
use App\Support\RecordUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Who hears about records that have no observer of their own. One method per
 * model and moment (claimUpdated, expenseCreated…); the wording is in
 * config/notifications.php. Registered for MODELS in AppServiceProvider.
 */
class RecordNotificationObserver
{
    public const MODELS = [
        Appointment::class, BoqVarianceAlert::class, CdeDocumentComment::class, CdeProject::class, Claim::class,
        ContractPayment::class, DocumentShare::class, DrawingPin::class, Expense::class, InvoicePayment::class,
        Milestone::class, Quotation::class, RecordMessage::class, SheqRiskAssessment::class,
        SubcontractorPackage::class, TenderBid::class, Transmittal::class,
    ];

    public function __construct(protected ModuleNotificationService $notifications) {}

    public function created(Model $record): void
    {
        $this->run($record, 'Created');
    }

    public function updated(Model $record): void
    {
        $this->run($record, 'Updated');
    }

    /** A notification that cannot be made never stops the record being saved. */
    protected function run(Model $record, string $moment): void
    {
        $method = lcfirst(class_basename($record)).$moment;
        if (method_exists($this, $method)) {
            rescue(fn () => $this->{$method}($record));
        }
    }

    // ─── Conversations ──────────────────────────────────────────────

    /** Everyone already involved in the RFI or submittal. */
    protected function recordMessageCreated(RecordMessage $message): void
    {
        $record = $message->messageable;
        if (! $record || ! in_array($message->kind, ['comment', 'response'], true)) {
            return;
        }

        $people = $record instanceof Rfi ? [$record->raised_by, $record->assigned_to] : [$record->submitted_by, $record->reviewer_id];
        $earlier = RecordMessage::withoutGlobalScopes()->where('messageable_type', $message->messageable_type)
            ->where('messageable_id', $message->messageable_id)->pluck('user_id')->all();

        $this->notifications->notifyAbout($record, 'record-message', array_diff([...$people, $record->ball_in_court_user_id, ...$earlier], [$message->user_id]), [
            'author' => $message->user?->name ?? 'Someone',
            'reference' => $record->rfi_number ?? $record->submittal_number ?? 'a record',
            'message' => $this->excerpt($message->body),
        ]);
    }

    /** The document's owner and everyone in the conversation, if they may still open the document. */
    protected function cdeDocumentCommentCreated(CdeDocumentComment $comment): void
    {
        $document = $comment->document;
        $project = $document?->project;
        if (! $project) {
            return;
        }

        $matrix = app(ProjectResponsibilityMatrix::class);
        $earlier = CdeDocumentComment::withoutGlobalScopes()->where('cde_document_id', $document->id)->pluck('user_id')->all();
        $allowed = User::withoutGlobalScopes()->whereIn('id', array_filter([$document->uploaded_by, ...$earlier]))->get()
            ->filter(fn (User $user) => (int) $user->id === (int) $document->uploaded_by || $matrix->can($user, $project, 'see_documents')
                || (in_array($document->status, \App\Models\CdeDocument::ISSUED, true) && $matrix->can($user, $project, 'see_issued_documents')));

        $this->notifications->notifyAbout($document, 'document-comment', $allowed->pluck('id')->reject(fn ($id) => (int) $id === (int) $comment->user_id)->all(), [
            'author' => $comment->user?->name ?? 'Someone',
            'reference' => $document->document_number ?: $document->title,
            'message' => $this->excerpt($comment->comment),
        ]);
    }

    protected function documentShareCreated(DocumentShare $share): void
    {
        $document = $share->document;
        if ($document && $share->shared_with) {
            $this->notifications->notifyAbout($document, 'document-shared', [$share->shared_with], [
                'document_number' => $document->document_number ?? '',
                'document_title' => $document->title ?? '',
                'project_name' => $document->project?->name ?? '',
                'actioned_by' => $share->sharedBy?->name ?? $this->actor(),
            ]);
        }
    }

    protected function drawingPinCreated(DrawingPin $pin): void
    {
        $drawing = $pin->drawing;
        if ($drawing) {
            $this->notifications->notifyAbout($drawing, 'drawing-pin', [$drawing->drawn_by], [
                'drawing_number' => $drawing->drawing_number ?? '',
                'message' => $this->excerpt($pin->title),
            ] + $this->about($pin));
        }
    }

    protected function transmittalUpdated(Transmittal $transmittal): void
    {
        if ($transmittal->wasChanged('status') && $transmittal->status === 'acknowledged') {
            $this->notifications->notifyAbout($transmittal, 'transmittal-acknowledged', [$transmittal->from_user_id], [
                'reference' => $transmittal->transmittal_number ?? 'Transmittal',
                'message' => $transmittal->subject ?? '',
            ] + $this->about($transmittal));
        }
    }

    // ─── Commercial ─────────────────────────────────────────────────

    /** Whoever must decide a claim gets "Waiting on you"; this is for the person who submitted it. */
    protected function claimUpdated(Claim $claim): void
    {
        if ($claim->wasChanged('status') && in_array($claim->status, ['determined', 'settled', 'rejected', 'withdrawn'], true)) {
            $this->notifications->notifyAbout($claim, "claim-{$claim->status}", [$claim->submitted_by], [
                'reference' => $claim->claim_number ?? '',
                'title_text' => $claim->title ?? '',
            ] + $this->about($claim));
        }
    }

    protected function expenseCreated(Expense $expense): void
    {
        if ($expense->status !== 'pending') {
            return;
        }
        $people = $this->notifications->projectTeam($expense->cde_project_id ? (int) $expense->cde_project_id : null, 'approve_commercial')
            ->where('id', '!=', auth()->id());
        $this->notifications->notify('expense-submitted', $people->isEmpty() ? $this->notifications->companyAdmins($expense->company_id) : $people,
            $this->expenseVars($expense), RecordUrl::for($expense), $expense->company_id);
    }

    protected function expenseUpdated(Expense $expense): void
    {
        if ($expense->wasChanged('status') && in_array($expense->status, ['approved', 'paid', 'rejected'], true)) {
            $this->notifications->notifyAbout($expense, "expense-{$expense->status}", [$expense->recorded_by], $this->expenseVars($expense));
        }
    }

    protected function expenseVars(Expense $expense): array
    {
        return ['title_text' => $expense->title ?? '', 'amount' => $this->money($expense->amount, $expense->cdeProject)] + $this->about($expense);
    }

    protected function quotationUpdated(Quotation $quotation): void
    {
        if ($quotation->wasChanged('status') && in_array($quotation->status, ['accepted', 'rejected', 'expired'], true)) {
            $this->notifications->notifyAbout($quotation, "quotation-{$quotation->status}", $this->withAdmins($quotation->company_id, $quotation->created_by), [
                'reference' => $quotation->quotation_number ?? '',
                'title_text' => $quotation->title ?? '',
                'client_name' => $quotation->client?->name ?? '',
                'amount' => $this->money($quotation->total_amount, $quotation->project),
            ] + $this->about($quotation));
        }
    }

    protected function invoicePaymentCreated(InvoicePayment $payment): void
    {
        $invoice = Invoice::withoutGlobalScopes()->find($payment->invoice_id);
        if ($invoice) {
            $this->notifications->notifyAbout($invoice, 'invoice-payment', $this->withAdmins($invoice->company_id, $invoice->created_by), [
                'invoice_number' => $invoice->invoice_number ?? '',
                'client_name' => $invoice->client?->name ?? '',
                'amount' => $this->money($payment->amount, $invoice->cdeProject),
            ]);
        }
    }

    protected function contractPaymentCreated(ContractPayment $payment): void
    {
        $contract = Contract::withoutGlobalScopes()->find($payment->contract_id);
        if ($contract) {
            $this->notifications->notifyAbout($contract, 'contract-payment', $this->withAdmins($contract->company_id, $contract->created_by), [
                'contract_number' => $contract->contract_number ?? '',
                'contract_title' => $contract->title ?? '',
                'amount' => $this->money($payment->amount, $contract->primaryProject()),
                'actioned_by' => $this->actor(),
            ]);
        }
    }

    protected function subcontractorPackageUpdated(SubcontractorPackage $package): void
    {
        if ($package->wasChanged('status')) {
            $this->notifications->notifyAbout($package, "package-{$package->status}", [$package->created_by, $package->project?->manager_id], [
                'title_text' => $package->title ?? '',
                'company' => $package->subcontractor?->name ?? '',
            ] + $this->about($package));
        }
    }

    protected function tenderBidCreated(TenderBid $bid): void
    {
        $tender = $bid->tender;
        if ($tender) {
            $this->notifications->notifyAbout($tender, 'tender-bid-received', [$tender->assigned_to, $tender->created_by], [
                'tender_reference' => $tender->reference ?? '',
                'tender_title' => $tender->title ?? '',
                'bidder' => $bid->bidder_name ?? '',
            ]);
        }
    }

    protected function boqVarianceAlertCreated(BoqVarianceAlert $alert): void
    {
        $this->overrun($alert);
    }

    protected function boqVarianceAlertUpdated(BoqVarianceAlert $alert): void
    {
        if ($alert->wasChanged('severity')) {
            $this->overrun($alert);
        }
    }

    /** Serious overruns only: small ones are on the BOQ page. */
    protected function overrun(BoqVarianceAlert $alert): void
    {
        if (! $alert->is_acknowledged && in_array($alert->severity, ['high', 'critical'], true) && $alert->alert_type !== 'underrun') {
            $this->notifications->notifyAbout($alert, 'boq-overrun', $this->withAdmins($alert->company_id, $alert->project?->manager_id), [
                'title_text' => $alert->title ?? '',
                'message' => $alert->message ?? '',
            ] + $this->about($alert), $alert->boq);
        }
    }

    // ─── Safety, schedule, project ──────────────────────────────────

    protected function sheqRiskAssessmentCreated(SheqRiskAssessment $risk): void
    {
        $vars = $this->riskVars($risk);
        $this->notifications->notifyAbout($risk, 'risk-assigned', [$risk->owner_id], $vars);

        if (in_array($risk->risk_level, ['extreme', 'critical'], true)) {
            $this->notifications->notifyAbout($risk, 'risk-extreme', array_diff($this->withAdmins($risk->company_id, $risk->project?->manager_id), [$risk->owner_id]), $vars);
        }
    }

    protected function sheqRiskAssessmentUpdated(SheqRiskAssessment $risk): void
    {
        if ($risk->wasChanged('owner_id')) {
            $this->notifications->notifyAbout($risk, 'risk-assigned', [$risk->owner_id], $this->riskVars($risk));
        }
    }

    protected function riskVars(SheqRiskAssessment $risk): array
    {
        return [
            'title_text' => trim("{$risk->risk_number} {$risk->title}"),
            'level' => ucfirst((string) $risk->risk_level),
            'hazard' => $this->excerpt($risk->hazard),
            'due_date' => $risk->review_date?->format('M d, Y') ?? '',
        ] + $this->about($risk);
    }

    protected function milestoneUpdated(Milestone $milestone): void
    {
        if ($milestone->wasChanged('status') && in_array($milestone->status, ['completed', 'delayed'], true)) {
            $this->notifications->notifyAbout($milestone, "milestone-{$milestone->status}", [$milestone->project?->manager_id], [
                'title_text' => $milestone->name ?? '',
                'due_date' => $milestone->target_date?->format('M d, Y') ?? '',
            ] + $this->about($milestone));
        }
    }

    protected function cdeProjectCreated(CdeProject $project): void
    {
        $this->managerAssigned($project);
    }

    protected function cdeProjectUpdated(CdeProject $project): void
    {
        if ($project->wasChanged('manager_id')) {
            $this->managerAssigned($project);
        }

        if ($project->wasChanged('status')) {
            $this->notifications->notify('project-status', $this->notifications->projectTeam($project), [
                'project_name' => $project->name,
                'status' => strtolower(CdeProject::$statuses[$project->status] ?? str_replace('_', ' ', $project->status)),
                'actioned_by' => $this->actor(),
            ], RecordUrl::for($project), $project->company_id);
        }
    }

    protected function managerAssigned(CdeProject $project): void
    {
        $manager = $project->manager_id ? User::withoutGlobalScopes()->find($project->manager_id) : null;
        $this->notifications->notify('project-manager-assigned', [$manager], [
            'project_name' => $project->name, 'actioned_by' => $this->actor(),
        ], RecordUrl::for($project), $project->company_id);
    }

    /** A call request from the website: the platform's own administrators (they already get the email). */
    protected function appointmentCreated(Appointment $appointment): void
    {
        $this->notifications->notify('demo-request', User::withoutGlobalScopes()->where('user_type', 'super_admin')->where('is_active', true)->get(), [
            'person' => $appointment->name,
            'company' => $appointment->company ?? '',
            'due_date' => trim("{$appointment->preferred_date} {$appointment->preferred_time}"),
        ], url('/admin'));
    }

    // ─── Shared ─────────────────────────────────────────────────────

    /** @return array{project_name: string, status: string, actioned_by: string} */
    protected function about(Model $record): array
    {
        $project = $record->getAttribute('cde_project_id') ? CdeProject::withoutGlobalScopes()->find($record->cde_project_id) : null;
        $statuses = property_exists($record, 'statuses') ? $record::$statuses : [];
        $status = (string) $record->getAttribute('status');

        return [
            'project_name' => $project?->name ?? '',
            'status' => strtolower((string) ($statuses[$status] ?? str_replace('_', ' ', $status))),
            'actioned_by' => $this->actor(),
        ];
    }

    /** @return list<int|null> */
    protected function withAdmins(?int $companyId, ?int ...$people): array
    {
        return [...$people, ...$this->notifications->companyAdmins($companyId)->pluck('id')->all()];
    }

    protected function actor(): string
    {
        return auth()->user()?->name ?? 'System';
    }

    protected function money(mixed $amount, ?CdeProject $project): string
    {
        return $project ? $project->formatCurrency((float) $amount) : number_format((float) $amount, 2);
    }

    protected function excerpt(?string $text): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $text))), 160);
    }
}
