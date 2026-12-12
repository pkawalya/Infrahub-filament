<?php

namespace App\Support;

use App\Models\Setting;

class UserManualHelper
{
    public static function getDefaultSections(): array
    {
        return [
            [
                'group' => 'Introduction',
                'title' => '1. System Navigation & Layout',
                'icon' => '🧭',
                'image_path' => 'images/image-1a.png',
                'content' => "When logging into the `/app` panel, the interface opens directly to your selected **Project Workspace**. This secure structure guarantees that your project data is protected and visible only to authorized team members.\n\n### Layout & Navigation Tools\n- **Project Selector**: Switch between different projects instantly using the selector in the sidebar or top header. Changing the project updates all metrics and views to reflect your selected project.\n- **Jump To (Ctrl K / ⌘K)**: Press Ctrl K anywhere, or click the search box, and type what you want: a module (\"Inventory\"), a tab inside one (\"GRN\", \"purchase orders\", \"NCR\", \"transmittals\"), a setup page (\"workflows\", \"backup\") or a reference number (\"RFI-012\", \"PO-3\"). Pick a result to go straight there.\n- **Project Menu**: Inside a project the left menu is grouped around daily work: **My actions** (everything waiting on you or your party, with a count), **Collaborate** (Documents, RFIs & Submittals), **Plan & build**, **Resources**, **Money** and **Project control** (Data health, Reports, Settings). Red counts mean something is overdue; amber on Data health means required records are missing.\n- **Your Work**: If you are linked to a party on the project, a **Your work** group appears under My actions with shortcuts for your role — e.g. a consultant sees *RFIs to answer* and *Submittals to review*, a contractor sees *My submittals*, *My RFIs* and *NCRs to close out*, a supervisor sees *NCRs to verify*, and an auditor sees read-only *Documents* and *Records & gaps*. The rest of the menu is ordered to suit your role. What each party may do is set in **Setup → Workflows & responsibilities**.\n- **Project Card**: At the top of the project menu a card shows the project code, its status, the project name, **your role on it** (your party, project manager or company admin; auditors see *read-only*) and how many items are **waiting on you**. Click that line to open My actions — it turns red when something is overdue.\n- **Menu Colours**: Each menu group has its own colour — Collaborate indigo, Plan & build blue, Resources amber, Money green, Project control slate, Your work violet. The page you are on and its main summary card use the same colour, so you can tell at a glance where you are.\n- **My Actions**: Lists every RFI, submittal, NCR, variation and claim where it is your turn — assigned to you, or your party's or group's turn — plus submittal reviews your party must give and transmittals it must acknowledge, most urgent first, with due dates. Click an item to open it.\n- **Notifications**: Under your **profile** (top-right menu) choose whether to get an email when something needs your action, and whether to get a **daily** or **weekly** summary of everything waiting on you.\n- **Project Overview**: The **Needs attention** card shows what waits today — items waiting on you, overdue RFIs & submittals, and required records that are missing — each linking to where you deal with it.\n- **Key Metrics Summary Cards**: Located at the top of most pages, these cards summarize totals, active items, urgent alerts, and costs for quick review.\n- **Sub-navigation Tabs**: Several complex dashboards use tabs (e.g., Inventory, Safety Board, Schedule) to help you switch between different views and sub-sections quickly. Inventory's tabs are grouped into Stock, Buying, Moving and Control. Links and Jump To open the right tab directly.",
            ],
            [
                'group' => 'Operations',
                'title' => 'Project Schedule & Tasks',
                'icon' => '📅',
                'image_path' => 'images/image-2.jpeg',
                'content' => "The Schedule dashboard is a unified center merging tasks, schedule visualizers, and project milestones.\n\n#### Key Workflows & Features\n1. **WBS Code Hierarchy**: Tasks are organized into Work Breakdown Structure (WBS) levels (e.g., 1.0, 1.1, 1.1.1). Parent tasks (Summary Tasks) act as containers.\n2. **WBS Code Regeneration**: If tasks are reordered or updated, click the **Regenerate WBS Codes** utility to recursively recalculate all hierarchy numbers.\n3. **MS Project XML Import/Export**:\n   - **Import**: Click the \"Import MS Project XML\" action, upload your XML, choose whether to clear existing tasks, and import. This parses tasks, durations, dates, milestones, and predecessor links. WBS levels are rebuilt automatically.\n   - **Export**: Streams out a native XML format matching Microsoft Project schemas.\n4. **Excel Schedule Import**: Import spreadsheets directly. The system maps `Title`, `Duration`, `Predecessors`, and `Start Date` columns.\n5. **Interactive Gantt Chart**: The GANTT visualizer displays durations, progress bars, and relationships (Finish-to-Start, Start-to-Start, etc.).\n6. **Task Attributes**:\n   - *Constraint Types*: ASAP (As Soon As Possible), ALAP, MSO (Must Start On), MFO (Must Finish On), SNET, SNLT, FNET, FNLT.\n   - *Predecessors*: Repeater allows defining dependent tasks with lag or lead days (negative lag).\n   - *Commissioning Phase*: Tag tasks with OHL or Energy construction stages for specialized tracking.",
            ],
            [
                'group' => 'Operations',
                'title' => 'Work Order Management (Core FSM)',
                'icon' => '🔧',
                'image_path' => null,
                'content' => "Field Service Management (FSM) is integrated into task scheduling. Work Orders represent distinct operations requiring labor, material, or checklists.\n\n#### Key Workflows & Features\n1. **Work Order Checklist**: Create operational checklists (to-do check-items) that field operators tick off on-site.\n2. **Cost Estimation**: Track both estimated and actual costs for Parts (materials) and Services (subcontractors/labor).\n3. **Progress Sync**: When a work order's checklists are fully ticked, its progress updates the corresponding project task.",
            ],
            [
                'group' => 'Operations',
                'title' => 'Planning & Progress (Milestones)',
                'icon' => '🚩',
                'image_path' => 'images/image-3.jpeg',
                'content' => "Milestones represent key deadlines and target handovers (e.g., \"Foundations Complete\", \"Grid Connection\").\n\n#### Key Workflows & Features\n1. **Stats Cards**:\n   - **Total Milestones** vs. **Completed** (%)\n   - **Delayed Milestones** (Target Date in the past without completion)\n   - **Upcoming Milestones** (Next 30 days)\n2. **Completion Action**: Click **Complete** on any pending milestone, enter the `Actual Date`, and the system locks it as completed.\n3. **Reschedule Action**:\n   - When rescheduling, select a new target date and specify a mandatory **Reason for Reschedule**.\n   - The system automatically logs the date change and reason directly into the description field history: `[Rescheduled Month Day: Old Date → New Date] Reason`.\n4. **Variance Calculations**:\n   - *For Completed Milestones*: Variance calculates early or late delivery (e.g., `3d early` or `5d late`).\n   - *For Pending Milestones*: Calculates days remaining or days overdue.",
            ],
            [
                'group' => 'Site & Resources',
                'title' => 'Inventory & Store Management',
                'icon' => '📦',
                'image_path' => 'images/image-4.jpeg',
                'content' => "This module tracks physical stock from procurement request through to material usage on site.\n\n#### Sub-Context Tabs\n\nTabs are grouped into four sections — **Stock** (Products, Stores, Stock monitor, Assets), **Buying** (Requisitions, Purchase orders, GRN), **Moving** (Issuances, Delivery notes, Transfers, Tracking) and **Control** (Adjustments, Reports, Audit trail). Pick a section, then a tab.\n- **Products**: Item catalog showing SKUs, Brands, unit of measure, unit cost/selling prices, reorder levels, and total stock.\n- **Stores**: Configured warehouse locations, yards, or containers scoping stock level tracking.\n- **Material Requisitions**: Field requests for stock. Track status (Pending, Approved, Issued).\n- **Purchase Orders (POs)**:\n  - High-fidelity invoice-style builder.\n  - Choose a supplier, define shipping cost, tax rate, and order items.\n  - Status updates: `Draft` → `Ordered` → `Closed`.\n- **Goods Received Notes (GRNs)**:\n  - Link to POs. Check off actual quantities received against ordered quantities to record initial warehouse stock.\n- **Material Issuances**:\n  - Log physical material usage. Link to site workers or subcontractors, tracking quantities and returnable status.\n- **Stock Transfers & Adjustments**: Log internal stock movements between store yards or correct inventory count discrepancies.\n- **Assets Registry**: Fixed assets tracker. Track asset assignments, check-out dates, expected returns, and log maintenance events (e.g., inspections, breakdowns, maintenance costs).",
            ],
            [
                'group' => 'Site & Resources',
                'title' => 'SHEQ (Safety, Health, Environment, Quality & Social)',
                'icon' => '⚠️',
                'image_path' => 'images/image-5.jpeg',
                'content' => "Ensures site compliance, tracks occurrences, and measures community relationship parameters.\n\n#### Operational Pillars\n1. **Safety Incidents**:\n   - Record incident type (injury, near miss, property damage, chemical spill, etc.) and severity (minor, moderate, major, critical, fatal).\n   - **AI-Assisted Incident Analysis**: Sends incident data to the integrated AI model to recommend preventative measures and evaluate root causes.\n   - Calculates **Days Since Last Incident** to show real-time safety stats.\n2. **Safety Inspections**:\n   - Build checklists using custom templates. Field safety officers conduct inspections and record PASS/FAIL results per item.\n3. **Snag Tracking (Defects & Quality Issues)**:\n   - Identify issues, assign to team members, set deadlines, and track resolution statuses.\n   - **Snags Registry**: Central snags list to log construction snags.\n4. **Social & Community Records**:\n   - Record complaints or local grievances. Monitor local hiring targets and community project allocations.",
            ],
            [
                'group' => 'Site & Resources',
                'title' => 'Plant & Equipment Management',
                'icon' => '🚜',
                'image_path' => 'images/image-6.jpeg',
                'content' => "Controls company-owned fleet, machinery, and rented equipment.\n\n#### Key Workflows & Features\n1. **Active Equipment Allocations**: Assign a machine (excavator, crane, truck) to the project, logging a daily rate.\n2. **Fuel Logs Register**:\n   - Log fuel date, liters filled, cost per liter, pump receipt images, and odometer/hour readings.\n   - The dashboard aggregates **Month-To-Date (MTD) Fuel Costs** and total liters consumed.\n3. **Preventative Maintenance Logs**: Log scheduled servicing or odometer triggers.",
            ],
            [
                'group' => 'Site & Resources',
                'title' => 'Field Operations (Daily Site Logs)',
                'icon' => '👷',
                'image_path' => 'images/image-7.jpeg',
                'content' => "The Daily Log is the primary mechanism for recording progress, site conditions, and manpower on a day-to-day basis.\n\n#### Key Workflows & Features\n1. **Diary Fields**: Weather (rain hours, temperature), work stoppages, labor force on-site, subcontractor counts, visitors, and general notes.\n2. **Task Progress Updates**:\n   - Within each daily log, list which schedule tasks were worked on.\n   - Enter hours worked, status update (in progress, completed, blocked), and cumulative progress percentage.\n3. **Progress Synchronization (`syncTaskProgress`)**:\n   - When a daily log is approved, the system updates the main Project Schedule.\n   - If progress increases, it logs the `actual_start` automatically.\n   - If a task hits 100% or is marked completed in the log, its status changes to `done`, and the system logs the completion date (`actual_finish`).\n   - actual hours are added to the task's historical records.\n   - Summary parent tasks automatically run child rollups (`rollUpFromChildren`) to update parent phase percentages.",
            ],
            [
                'group' => 'Commercial & Cost',
                'title' => 'Bill of Quantities (BOQ)',
                'icon' => '📊',
                'image_path' => 'images/image-8.jpeg',
                'content' => "The BOQ stores the project's pricing breakdown by sections (Preliminaries, Substructure, finishes, etc.).\n\n#### Key Workflows & Features\n1. **Excel Paste-to-Import**:\n   - Click **Excel Paste Import**, copy columns straight from Excel (Code, Description, Unit, Quantity, Rate, Category), paste into the raw text area, and click submit. The system parses and populates the items.\n2. **Bulk CSV Upload**:\n   - Upload a CSV file matching standard templates (`Code, Description, Unit, Qty, Rate`). The system skips headers and imports the lines.\n3. **Variations**: Toggle the `is_variation` option on any import to record items as contract variations.\n4. **Variance Alerts**: Automatically monitors quantity discrepancies (e.g. actual quantities completed on site exceeding the original BOQ limit) and raises flags.",
            ],
            [
                'group' => 'Commercial & Cost',
                'title' => 'Financial Tracking (Invoicing & Expenses)',
                'icon' => '💳',
                'image_path' => null,
                'content' => "Monitors cash flow, incoming payments, and outgoing operational expenses.\n\n#### Key Workflows & Features\n1. **Client Invoicing**: Draft invoices, add invoice line items, calculate taxes, track due dates, and monitor collection rate percentage.\n2. **Invoice Payments**: Record payment amount, receipt dates, reference numbers (cheques/electronic transfers), and payment methods.\n3. **Expenses Tracking**: Categorize expenses (material, labor, permit, equipment, overhead). Routes requests through an approval workflow (Draft → Submitted → Approved/Rejected).\n4. **Financial Health Stats**: Aggregates Outstanding receivables, Collection rate, and Cash balances.",
            ],
            [
                'group' => 'Commercial & Cost',
                'title' => 'Cost & Contract Management',
                'icon' => '📝',
                'image_path' => 'images/image-9.jpeg',
                'content' => "Handles formal contracts with subcontractors, suppliers, or the client.\n\n#### Key Workflows & Features\n1. **Stats Cards**:\n   - **Original Sum** vs. **Revised Contract Sum**.\n   - **Total Payments** certified.\n   - **Retainage Held** (amount withheld for safety/defect liabilities).\n2. **Record Payment Certificate**:\n   - Log a certified payment with details (Certificate #, date, reference).\n   - If `retainage_percent` is configured (e.g., 10%), the system automatically calculates the retainage amount from the payment, updating the `retainage_held` aggregate.\n   - **Retainage Release**: Record a release payment to subtract from `retainage_held` and add to `retainage_released`.\n3. **Variation Action**:\n   - Apply additions or deductions to the contract.\n   - Automatically recalculates the `revised_value` and appends a structured log entry to the contract description: `[Variation Date — +Amount] Reason`.",
            ],
            [
                'group' => 'Commercial & Cost',
                'title' => 'Subcontractor Management',
                'icon' => '🤝',
                'image_path' => null,
                'content' => "Dedicated section for managing subcontractor work packages.\n\n#### Key Workflows & Features\n1. **Subcontractor Registry**: Store subcontractor contacts, emails, and active statuses.\n2. **Work Packages**: Allocate specific BOQ items to a subcontractor, track progress, contract value, and paid-to-date figures.",
            ],
            [
                'group' => 'Commercial & Cost',
                'title' => 'Tenders & Bids',
                'icon' => '💸',
                'image_path' => null,
                'content' => "Establishes and tracks the company's business pipeline, estimating workflow, and competitive bids.\n\n#### Key Workflows & Features\n1. **Tender Pipeline & Status Tracking**:\n   - Track bid progression through formal stages: `Identified` (identifying a new RFP/RFQ opportunity), `Preparing` (compiling estimate rates), `Submitted` (formal bid submitted), `Shortlisted`, `Awarded` (won!), `Lost`, or `Withdrawn`.\n2. **Lead Estimator Assignment**: \n   - Assign tenders to a Lead Estimator to coordinate rate compilation and review due dates.\n3. **Financial Estimation**:\n   - Log `Estimated Value` (expected contract size) vs. `Our Bid Amount` (actual price submitted to client) alongside `Win Probability (%)` to feed pipeline forecasts.\n4. **AI-Powered Tender Analysis**:\n   - Click the **AI** sparkles button on a tender card to automatically trigger the `AiAssistantService`. The assistant parses descriptions to extract key technical requirements, highlights bid risks, and produces a structured \"Bid/No-Bid\" recommendation.\n5. **Bid Strategy & Lessons Learned**:\n   - Record competitors, strategy notes, and document the specific `Loss Reason` if the tender is lost, supporting historical analysis for future bids.\n6. **Company-wide Stages Customization**:\n   - Set up custom estimation gates (e.g. pre-qualification, site visits, management sign-off) under **Settings -> Tender Stages** or **Settings -> Bid Stages**.",
            ],
            [
                'group' => 'Collaboration',
                'title' => 'CDE (Common Data Environment) Document Management',
                'icon' => '📁',
                'image_path' => null,
                'content' => "ISO 19650 compliant document manager for blueprint revisions, manuals, and correspondence.\n\n#### Key Workflows & Features\n1. **Document Status**:\n   - Every document carries one status: **Work in Progress**, **Draft**, **Under Review**, **Approved**, **Needs Revision**, **Published** or **Archived**.\n   - Older documents tagged with ISO 19650 codes (S0–S7) are shown with the matching status automatically.\n2. **Discipline Tags**: Tag documents by field (Architecture, Structural, Mechanical, Electrical, Civil, etc.).\n3. **Revision Management**: System supports major/minor revision tracking (`P01`, `P02`, `Rev A`, `Rev B`).\n4. **Document Sharing Links**: Generate external download links with configured expiration dates.\n5. **Transmittals**: Compile multiple documents, select recipients, write package details, and send formal transmittal packages.\n   - **Distribute**: choose the documents and *why* you are issuing them (For review, For approval, For information, For construction). The project's distribution rules pick the receiving parties (you can untick or add parties). One transmittal per party is sent and emailed with a one-click **Acknowledge** link; for review and approval a reply date is set.\n   - The **Distribution** tab shows each transmittal's status, who acknowledged it and the reply date (red when late). People in the receiving party can click **Acknowledge** there too.\n   - Documents can also go out automatically when they reach a status (e.g. *Published* → *For construction*), if your admin switches that on.\n6. **Approved Documents Are Locked**:\n   - When a document is **Approved** or **Published** it is locked so the approved version cannot be changed by accident.\n   - An approved document can still move forward to **Published** or **Archived**.\n   - To change it, add a **new revision** and describe what changed — the reason is required. The approved version is kept as a snapshot and the document goes back for review (**Needs Revision**).\n   - Only parties allowed to *revise locked records* (see **Setup → Workflows & responsibilities**, or the project's responsibility matrix on Data health) can publish, archive or revise approved documents.",
            ],
            [
                'group' => 'Collaboration',
                'title' => 'RFIs, Submittals & Hand-offs',
                'icon' => '❓',
                'image_path' => null,
                'content' => "Technical query and material approval pipelines.\n\n#### Key Workflows & Features\n1. **RFIs (Requests for Information)**:\n   - Create technical questions, assign to engineering teams, set due dates, and track answer turnarounds.\n   - Metrics automatically track **Average RFI Response Time** in days.\n2. **Submittals**:\n   - Workflow for shop drawings, material samples, and specifications.\n   - Review cycles: `Pending` → `Under Review` → `Approved / Approved as Noted / Revise & Resubmit / Rejected`.\n3. **Ball in Court (Whose Turn)**:\n   - Every open RFI, submittal, NCR, variation and claim shows which party and person must act next, and since when.\n   - Who acts at each stage is set by your company admin under **Setup → Workflows & responsibilities**, and can be changed per project. A person assigned on the record always acts first.\n   - Due dates come from the contract time limits in **Project standards** (e.g. FIDIC, NEC4). Overdue items are escalated automatically and each party receives a weekly summary.\n4. **Locked Records & Revisions**:\n   - Approved records are locked. To change one, create a formal revision with a reason; the previous version is kept as a snapshot.\n5. **Record Page**:\n   - Click an RFI or submittal number (or **Open**) to see everything on one page: the question or submission, the answer or formal response, the reviews by party, a **discussion thread** with file attachments, the **hand-off history** (each party, how long they held it, and whether they were late), formal revisions and activity.\n   - Actions on the page: **Answer**, **Close RFI**, **Not answered — reopen** (the person who raised it), **Send for review**, **Give your review**, **Issue response now** and **Resubmit (new revision)**.\n6. **Parallel Submittal Review**:\n   - **Send for review** asks several parties at once (e.g. Consultant and Client) and sets the date reviews are due. Each party gets an email.\n   - Each party gives a code: **A — Approved**, **B — Approved as noted**, **C — Revise & resubmit**, **D — Rejected**, with comments and marked-up files.\n   - When the last party responds, the codes combine into the **formal response** — the most severe code wins — and the submittal moves on (back to the contractor for C or D).\n   - The project manager can **Issue response now** if a party has not replied; remaining reviews are cancelled.\n7. **Emails You Can Act On**:\n   - When something becomes your turn — an RFI to answer, a review to give, a transmittal to acknowledge — you get an email with a one-click button. It opens a simple page to respond **without signing in**.\n   - The link works only for you, for 14 days, and only while the item is still waiting on you. Do not forward these emails.\n   - Choose a **daily or weekly summary** of everything waiting on you, or turn the emails off, under your **profile → Notifications**.\n8. **Turnaround Register**:\n   - The **Turnaround register** tab shows, for each party, what they hold now, how many are overdue, how many they have passed on, the **average days** they take, the share done **on time** and the oldest open item.\n   - **Ageing** groups open items by how long they have waited (0–7, 8–14, 15–28, over 28 days). Click a party to list what it is holding. Filter by RFIs or submittals and by period, and export to CSV.\n   - History is recorded from the day this feature was switched on; items open at that time start from their current turn.",
            ],
            [
                'group' => 'Collaboration',
                'title' => 'Reporting, AI Analytics & Exports',
                'icon' => '📈',
                'image_path' => null,
                'content' => "Provides operational analytics and compliance records.\n\n#### Key Workflows & Features\n1. **AI Project Pulse**:\n   - Employs an LLM service (`AiAssistantService`) to scan all project data (tasks, milestones, safety incidents, contract cost variance, expenses, and document suitabilities).\n   - Generates a concise text-based analysis of project health and highlights critical issues.\n2. **Ask AI Assistant**:\n   - Chat box inside the reporting module that answers queries using the current project snapshot context.\n3. **Filament CSV Exports**:\n   - Instantly export CSV sheets formatted for local compliance audits (including URA tax audits) for:\n     - Financials\n     - Tasks\n     - CDE Documents\n     - Safety/SHEQ logs\n     - Cost Contracts\n     - Inventory Audit / Stock valuation\n     - Slow moving stock & material expirations",
            ],
            [
                'group' => 'Collaboration',
                'title' => 'Suggestion Box',
                'icon' => '📥',
                'image_path' => null,
                'content' => "An anonymous channel for workers and field crews to submit feedback. Open it from the small amber light-bulb button in the **bottom-right corner** of every page, or from **Suggestions** in the project menu.\n\n#### Key Workflows & Features\n1. **Submissions**: Click **Submit Suggestion**, select a category (Safety, process, equipment, communication, work_conditions, general), choose priority, and type feedback. Submissions are anonymous.\n2. **Voting**: Team members can upvote suggestions.\n3. **Admin Actions**: Project managers can view suggestions, post official responses, and update feedback statuses (`Reviewed`, `In Progress`, `Implemented`, `Dismissed`).",
            ],
            [
                'group' => 'Administration',
                'title' => 'Companies, Users & Invitations',
                'icon' => '👥',
                'image_path' => null,
                'content' => "One login can belong to several companies, with a different access level in each.\n\n#### Key Workflows & Features\n1. **Invite People**: Under **Admin → Users**, or from a project's team, click **Invite people**. Enter one or more email addresses, choose the access level in the company and, optionally, the projects and project role. The person receives an email and joins once they accept.\n2. **Existing Accounts**: If the email already has an InfraHub account (for example with another company), the invitation is added to that account — no second login is needed.\n3. **Switching Company**: Users who belong to more than one company switch between them from the company menu in the top bar. Each company's data stays completely separate.\n4. **Re-sending**: Inviting someone who has not yet activated their account sends the onboarding email again.\n5. **Removing Access**: Removing a user from a company only removes access to that company; their access to other companies is untouched.",
            ],
            [
                'group' => 'Administration',
                'title' => 'Project Parties & Data Health',
                'icon' => '🩺',
                'image_path' => null,
                'content' => "Tracks every organisation on a project (client, consultant, supervisor, contractors, auditors) and the records each must supply, so nothing goes missing.\n\n#### Key Workflows & Features\n1. **Parties**: On a project's **Data health** page, add each party, its role, lead person and contact email. Link team members to their party.\n2. **Required Records**: Choose which records each party must submit and how often (e.g. daily site diary, weekly progress report, monthly safety report). **Standard setup** adds the company template in one click.\n3. **Tracking**: The page shows what is received, due and missing for every period. Daily records are only expected on working days; public holidays are excused automatically. Items can be waived with a reason.\n4. **Missed-Record Alerts**: The responsible party (and optionally the project manager) is notified when a record is missing.\n5. **Open Hand-offs**: Lists everything waiting on each party (ball in court), with the oldest and overdue items first.\n6. **Responsibility Matrix**: Adjust what each party may do on this project. It starts from the company default.\n7. **Groups**: Teams inside the project that cut across parties — e.g. a *Design review panel* with the consultant's engineer and the client's representative, or a *QA team*. Click **Add group**, name it, pick members (people can be in several groups) and an optional lead, and tick any **extra permissions** the members should have on top of their party's (auditors always stay read-only). Groups can then be chosen as *who acts next* in **Settings → Standards → Review routing** (the lead acts and every member sees the item in My actions), and named in approval chains.",
            ],
            [
                'group' => 'Administration',
                'title' => 'Project Standards',
                'icon' => '⚖️',
                'image_path' => null,
                'content' => "Company admins set the rules every project follows under **Setup → Project standards**.\n\n#### Settings\n1. **Contract & Time Limits**: Choose the usual contract form (FIDIC Red/Yellow 2017, NEC4 ECC or custom). Typical time limits fill in automatically — RFI response, submittal review, NCR close-out, claim notice and determination — and set the default due dates on new records. Check them against each contract's Particular Conditions or Contract Data.\n2. **Working Calendar**: Working days and public holidays.\n3. **Required Records Template**: What **Standard setup** adds to a project, how often, and how many days are allowed after each period.\n4. **Names & Notifications**: Plain party role names (Client, Consultant…) or ISO 19650 names (Appointing party, Lead appointed party…), and missed-record notifications.\n\n#### Project Overrides\nOn a project, open **Settings → Standards**. Each section follows the company standard until **Set for this project only** is switched on; it is then pre-filled with the company values for you to adjust. Site non-working days can always be added for a single project.",
            ],
            [
                'group' => 'Administration',
                'title' => 'Workflows & Responsibilities',
                'icon' => '🔀',
                'image_path' => null,
                'content' => "Company admins decide who acts next and what each party may do, under **Setup → Workflows & responsibilities**.\n\n#### Settings\n1. **Who Acts Next**: For each stage of RFIs, submittals, NCRs, variations and claims, choose the responsible party — e.g. submittals in review go to the Consultant, or to the Client. **Originator's own party** sends the record back to whoever raised it. This drives ball in court, reminders and escalations.\n2. **Responsibility Matrix**: Tick what each party role may do — raise or answer RFIs, submit or review submittals, report, action or verify NCRs, request or approve variations, submit or determine claims, revise locked records, manage standards. Company admins and the project manager can always do everything; auditors are always read-only.\n3. **Approval Chains**: Multi-step sign-off sequences are set up under **Workflow templates** (linked from the page).\n4. **Document Distribution**: For each purpose (For review, For approval, For information, For construction), tick the party roles that receive the documents and the days allowed to reply (empty = the contract's review period for review and approval). Optionally send documents out automatically when they become *Under review*, *Approved* or *Published*.\n5. **Restore Defaults**: Puts routing, the matrix and distribution rules back to the built-in defaults.\n6. **Groups in Approval Chains**: In **Workflow templates**, a step can name a project group (e.g. *QA team*). On each project, the members of the group with that name approve the step — so one company template works on every project with that project's own people.\n\n#### Project Overrides\n- Routing: **Settings → Standards → Review routing → Set for this project only**.\n- Distribution: **Settings → Standards → Document distribution → Set for this project only**.\n- Matrix: the project's **Data health** page → **Responsibility matrix**.",
            ],
            [
                'group' => 'Administration',
                'title' => 'Backup & Restore',
                'icon' => '💾',
                'image_path' => null,
                'content' => "Each company can back up and restore its own data and files, without affecting any other company.\n\n#### Key Workflows & Features\n1. **Back Up Now**: Under **Admin → Backup & Restore**, click **Back up now**. The backup includes your company's records and uploaded files and is prepared in the background (a few minutes for large companies). It then appears in the list with its record count, file count and size.\n2. **Download**: Download any backup to keep your own copy.\n3. **Upload a Backup**: Upload a previously downloaded copy; it is verified before it is added to the list. Only backups of your own company are accepted.\n4. **Restore**: Click **Restore**, type your company name and your password to confirm. While a restore runs, the company is temporarily paused for its users.\n5. **Retention**: Only the most recent backups are kept on the server; older ones are removed automatically, so download any copy you need to keep.",
            ],
        ];
    }

    public static function getSections(): array
    {
        $sections = Setting::getValue('user_manual_sections');
        if (empty($sections)) {
            return self::getDefaultSections();
        }

        $decoded = is_string($sections) ? json_decode($sections, true) : $sections;

        return is_array($decoded) ? $decoded : self::getDefaultSections();
    }

    public static function getGroupedSections(): array
    {
        $sections = self::getSections();
        $grouped = [];

        foreach ($sections as $section) {
            $group = $section['group'] ?? 'General';
            $section['slug'] = self::slugify($section['title']);
            $grouped[$group][] = $section;
        }

        return $grouped;
    }

    public static function slugify(string $text): string
    {
        $text = strtolower($text);
        $text = str_replace('&', '', $text);
        $text = preg_replace('/[^\w\s-]/', '', $text);
        $text = trim($text);
        $text = preg_replace('/\s/', '-', $text);

        return $text;
    }

    public static function getImageUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'images/')) {
            return asset($path);
        }

        return asset('storage/'.$path);
    }
}
