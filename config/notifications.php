<?php

/*
|--------------------------------------------------------------------------
| Notification catalogue
|--------------------------------------------------------------------------
| What each notification says, and whether it is also emailed. Patterns (*)
| cover events named after a status; the first match wins. An email template
| with the same slug (Setup → Email templates) replaces the title and email;
| switching that template off switches the email off.
|
|   kind   action = this person has to do something, update = for information.
|          People choose separately, in their profile, to get each by email.
|   email  also send an email when there is no template for it.
*/

$action = fn (string $title, string $body, bool $email = true): array => compact('title', 'body', 'email') + ['kind' => 'action'];
$update = fn (string $title, string $body, bool $email = false): array => compact('title', 'body', 'email') + ['kind' => 'update'];

return [
    'events' => [
        // ── Tasks & work orders ──
        'task-assigned' => $action('Task assigned to you: {{task_title}}', '{{project_name}} · {{task_priority}} priority · due {{task_due_date}} · from {{assigned_by}}'),
        'tasks-assigned' => $action('Tasks assigned to you', ''),
        'task-completed' => $update('Task done: {{task_title}}', '{{project_name}} · completed by {{completed_by}}'),
        'task-review' => $action('Task ready for your review: {{task_title}}', '{{project_name}} · {{actioned_by}} asks you to check it'),
        'task-blocked' => $action('Task blocked: {{task_title}}', '{{project_name}} · {{actioned_by}} cannot go on with this task'),
        'work-order-assigned' => $action('Work order assigned to you: {{wo_number}}', '{{wo_title}} · {{project_name}} · {{priority}} priority · due {{due_date}}'),
        'work-order-*' => $update('Work order {{wo_number}}: {{status}}', '{{wo_title}} · {{project_name}} · by {{actioned_by}}'),

        // ── RFIs & submittals ──
        'rfi-created' => $action('RFI for you to answer: {{rfi_number}}', '{{rfi_subject}} · {{project_name}} · due {{due_date}}'),
        'rfi-*' => $update('RFI {{rfi_number}}: {{status}}', '{{rfi_subject}} · {{project_name}} · by {{actioned_by}}'),
        'submittal-submitted' => $action('Submittal for you to review: {{submittal_number}}', '{{submittal_title}} · {{project_name}} · from {{submitted_by}}'),
        'submittal-*' => $update('Submittal {{submittal_number}}: {{status}}', '{{submittal_title}} · {{project_name}} · {{review_comments}}'),
        'record-message' => $update('{{author}} wrote on {{reference}}', '{{message}}', true),

        // ── Quality & safety ──
        'ncr-created' => $action('NCR assigned to you: {{ncr_number}}', '{{ncr_title}} · {{project_name}} · {{severity}} · due {{due_date}}'),
        'ncr-created-reporter' => $update('NCR recorded in your name: {{ncr_number}}', '{{ncr_title}} · {{project_name}}'),
        'ncr-assigned' => $action('NCR assigned to you: {{ncr_number}}', '{{ncr_title}} · {{project_name}} · by {{actioned_by}}'),
        'ncr-deleted' => $update('NCR deleted: {{ncr_number}}', '{{ncr_title}} · {{project_name}}'),
        'ncr-*' => $update('NCR {{ncr_number}}: {{status}}', '{{ncr_title}} · {{project_name}} · by {{actioned_by}}'),
        'snag-created' => $action('Snag assigned to you: {{snag_number}}', '{{snag_title}} · {{location}} · {{project_name}} · due {{due_date}}'),
        'snag-reopened' => $action('Snag reopened: {{snag_number}}', '{{snag_title}} · {{project_name}} · by {{actioned_by}}'),
        'snag-*' => $update('Snag {{snag_number}}: {{status}}', '{{snag_title}} · {{project_name}} · by {{actioned_by}}'),
        'safety-incident-critical' => $action('{{severity}} safety incident: {{incident_title}}', '{{project_name}} · {{location}} · {{incident_date}} · reported by {{reported_by}}'),
        'safety-incident-reported' => $update('Safety incident: {{incident_title}}', '{{project_name}} · {{severity}} · {{location}} · reported by {{reported_by}}', true),
        'safety-incident-status' => $update('Safety incident {{incident_number}}: {{status}}', '{{incident_title}} · {{project_name}} · by {{actioned_by}}'),
        'inspection-scheduled' => $action('Inspection for you: {{inspection_title}}', '{{project_name}} · {{location}} · {{scheduled_date}}'),
        'inspection-deleted' => $update('Inspection cancelled: {{inspection_title}}', '{{project_name}}', true),
        'inspection-*' => $update('Inspection {{inspection_number}}: {{status}}', '{{inspection_title}} · {{project_name}} · score {{score}}'),
        'risk-assigned' => $action('You own a risk: {{title_text}}', '{{project_name}} · {{level}} risk · review by {{due_date}}'),
        'risk-extreme' => $action('{{level}} risk recorded: {{title_text}}', '{{project_name}} · {{hazard}}'),
        'social-record-created' => $action('Social record assigned to you: {{record_number}}', '{{title_text}} · {{project_name}} · {{priority}} priority'),
        'social-record-assigned' => $action('Social record assigned to you: {{record_number}}', '{{title_text}} · {{project_name}} · by {{actioned_by}}'),
        'social-record-deleted' => $update('Social record deleted: {{record_number}}', '{{title_text}} · {{project_name}}'),
        'social-record-*' => $update('Social record {{record_number}}: {{status}}', '{{title_text}} · {{project_name}} · by {{actioned_by}}'),

        // ── Documents & drawings ──
        'document-created' => $update('New document: {{document_number}}', '{{document_title}} · {{project_name}} · from {{uploaded_by}}'),
        'document-deleted' => $update('Document deleted: {{document_number}}', '{{document_title}} · {{project_name}}'),
        'document-shared' => $update('{{actioned_by}} shared a document with you', '{{document_number}} {{document_title}} · {{project_name}}', true),
        'document-comment' => $update('{{author}} commented on {{reference}}', '{{message}}', true),
        'document-submission-created' => $action('Document to submit: {{submission_title}}', '{{project_name}} · {{discipline}} · {{stage}} · due {{due_date}}'),
        'document-submission-deleted' => $update('Document submission removed: {{submission_title}}', '{{project_name}}'),
        'document-submission-rejected' => $action('Document submission rejected: {{submission_title}}', '{{project_name}} · by {{actioned_by}}'),
        'document-submission-*' => $update('Document submission {{status}}: {{submission_title}}', '{{project_name}} · by {{actioned_by}}'),
        // Workflow steps bring their own wording (Services\Workflows\StepApproval).
        'document-review-approved' => $update('{{title}}', '{{body}}', true),
        'document-review-*' => $action('{{title}}', '{{body}}'),
        'sheq-sign-off-approved' => $update('{{title}}', '{{body}}', true),
        'sheq-sign-off-*' => $action('{{title}}', '{{body}}'),
        'document-*' => $update('{{document_number}}: {{to_status}}', '{{document_title}} · {{project_name}} · by {{actioned_by}}'),
        'drawing-submitted-review' => $update('Drawing for review: {{drawing_number}}', '{{drawing_title}} · rev {{revision}} · {{project_name}}'),
        'drawing-issued-construction' => $update('Issued for construction: {{drawing_number}}', '{{drawing_title}} · rev {{revision}} · {{project_name}}', true),
        'drawing-pin' => $update('{{actioned_by}} marked {{drawing_number}}', '{{message}} · {{project_name}}'),
        'drawing-*' => $update('Drawing {{drawing_number}}: approved', '{{drawing_title}} · rev {{revision}} · {{project_name}} · by {{actioned_by}}'),
        'transmittal-acknowledged' => $update('{{reference}} acknowledged', '{{message}} · {{project_name}}'),

        // ── Site ──
        'site-diary-submitted' => $action('Site record to approve: {{diary_date}}', '{{project_name}} · from {{submitted_by}}'),
        'site-diary-rejected' => $action('Site record sent back: {{diary_date}}', '{{project_name}} · by {{actioned_by}}'),
        'site-diary-approved' => $update('Site record approved: {{diary_date}}', '{{project_name}} · by {{approved_by}}'),
        'equipment-assigned' => $action('Equipment assigned to you: {{asset_name}}', '{{project_name}} · {{start_date}} to {{end_date}}'),
        'equipment-returned' => $update('Equipment returned: {{asset_name}}', '{{project_name}} · by {{returned_by}}'),

        // ── Purchasing ──
        'po-submitted' => $action('Purchase order to approve: {{po_number}}', '{{supplier}} · {{total_amount}} · {{project_name}} · from {{actioned_by}}'),
        'po-rejected' => $action('Purchase order rejected: {{po_number}}', '{{rejection_reason}} · {{project_name}} · by {{actioned_by}}'),
        'po-*' => $update('Purchase order {{po_number}}: {{status}}', '{{supplier}} · {{total_amount}} · {{project_name}}'),
        'requisition-submitted' => $action('Requisition to approve: {{requisition_number}}', '{{purpose}} · {{project_name}} · needed {{required_date}}'),
        'requisition-*' => $update('Requisition {{requisition_number}}: {{status}}', '{{purpose}} · {{project_name}} · by {{actioned_by}}'),

        // ── Commercial ──
        'change-order-*' => $update('Variation {{co_reference}}: {{status}}', '{{co_title}} · {{amount}} · {{project_name}}', true),
        'claim-*' => $update('Claim {{reference}}: {{status}}', '{{title_text}} · {{project_name}} · by {{actioned_by}}', true),
        'contract-created' => $update('Contract created: {{contract_number}}', '{{contract_title}} · {{original_value}}'),
        'contract-deleted' => $update('Contract deleted: {{contract_number}}', '{{contract_title}}', true),
        'contract-payment' => $update('Payment recorded on {{contract_number}}', '{{amount}} · {{contract_title}} · by {{actioned_by}}'),
        'contract-*' => $update('Contract {{contract_number}}: {{status}}', '{{contract_title}} · by {{actioned_by}}', true),
        'package-*' => $update('Subcontract package {{status}}: {{title_text}}', '{{company}} · {{project_name}} · by {{actioned_by}}'),
        'payment-cert-submitted' => $action('Payment certificate to certify: {{cert_number}}', '{{total_payable}} · {{project_name}} · {{period}}'),
        'payment-cert-rejected' => $action('Payment certificate rejected: {{cert_number}}', '{{rejection_reason}} · {{project_name}}'),
        'payment-cert-*' => $update('Payment certificate {{cert_number}}: {{status}}', '{{total_payable}} · {{project_name}} · {{period}}', true),
        'invoice-overdue-alert' => $action('Invoice overdue: {{invoice_number}}', '{{client_name}} · {{total_amount}} · was due {{due_date}}'),
        'invoice-payment' => $update('Payment received on {{invoice_number}}', '{{amount}} · {{client_name}}', true),
        'invoice-*' => $update('Invoice {{invoice_number}}: {{status}}', '{{client_name}} · {{total_amount}} · {{project_name}}'),
        'quotation-*' => $update('Quotation {{reference}}: {{status}}', '{{title_text}} · {{client_name}} · {{amount}}', true),
        'expense-submitted' => $action('Expense to approve: {{title_text}}', '{{amount}} · {{project_name}} · from {{actioned_by}}'),
        'expense-*' => $update('Expense {{status}}: {{title_text}}', '{{amount}} · {{project_name}} · by {{actioned_by}}'),
        'boq-overrun' => $action('BOQ overrun: {{title_text}}', '{{message}} · {{project_name}}'),

        // ── Tenders ──
        'tender-created' => $action('Tender assigned to you: {{tender_reference}}', '{{tender_title}} · {{client_name}} · deadline {{submission_deadline}}'),
        'tender-assigned' => $action('Tender assigned to you: {{tender_reference}}', '{{tender_title}} · {{client_name}} · by {{actioned_by}}'),
        'tender-bid-received' => $update('New bid on {{tender_reference}}', '{{bidder}} · {{tender_title}}'),
        'tender-deleted' => $update('Tender deleted: {{tender_reference}}', '{{tender_title}}'),
        'tender-*' => $update('Tender {{tender_reference}}: {{status}}', '{{tender_title}} · {{client_name}} · by {{actioned_by}}', true),

        // ── Projects, people & account ──
        'project-manager-assigned' => $action('You now manage {{project_name}}', 'Assigned by {{actioned_by}}'),
        'project-status' => $update('{{project_name}} is now {{status}}', 'Changed by {{actioned_by}}'),
        'milestone-*' => $update('Milestone {{status}}: {{title_text}}', '{{project_name}} · target {{due_date}}'),
        'project-suggestion-created' => $update('New suggestion: {{category}}', '{{project_name}} · from {{author}}'),
        'project-suggestion-responded' => $update('Your suggestion got an answer', '{{admin_response}} · {{project_name}}'),
        'project-suggestion-*' => $update('Your suggestion is now {{new_status}}', '{{project_name}}'),
        'invitation-accepted' => $update('{{person}} joined {{company}}', 'They accepted your invitation'),
        'subscription-limit-warning' => $action('Your plan needs attention: {{company}}', '{{body}}'),
        'webhook-failing' => $action('Webhook stopped working: {{webhook}}', '{{message}}'),
        'demo-request' => $action('Call requested by {{person}}', '{{company}} · {{due_date}}', false),

        // ── Scheduled summaries: one message per person, however many items ──
        'due-soon' => $action('{{title}}', '{{body}}'),
        'overdue-mine' => $action('{{title}}', '{{body}}'),
        'overdue-project' => $action('{{title}}', '{{body}}'),
        'expiring-soon' => $action('{{title}}', '{{body}}'),
        'ai-weekly-brief' => $update('{{title}}', '{{body}}'),
    ],
];
