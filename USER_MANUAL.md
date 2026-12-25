# InfraHub Modular Project Management System
## End-User & Site Operations Manual

Welcome to the **InfraHub Modular Project Management System User Manual**. This document is a comprehensive, functional guide for Project Managers, Site Engineers, Commercial Officers, Document Controllers, and Company Administrators operating within the InfraHub platform. 

The InfraHub application panel (`/app`) is your central workspace for managing construction and infrastructure projects. To keep your information safe and secure, the system organizes data and modules around your specific company and selected project, ensuring you only view information relevant to your active workspace.

---

## Table of Contents
1. [System Navigation & Layout](#1-system-navigation--layout)
2. [Operations Management](#2-operations-management)
   - [Project Schedule & Tasks](#project-schedule--tasks)
   - [Work Order Management (Core FSM)](#work-order-management-core-fsm)
   - [Planning & Progress (Milestones)](#planning--progress-milestones)
3. [Site & Resource Management](#3-site--resource-management)
   - [Inventory & Store Management](#inventory--store-management)
   - [SHEQ (Safety, Health, Environment, Quality & Social)](#sheq-safety-health-environment-quality--social)
   - [Plant & Equipment Management](#plant--equipment-management)
   - [Field Operations (Daily Site Logs)](#field-operations-daily-site-logs)
4. [Commercial & Cost Management](#4-commercial--cost-management)
   - [Bill of Quantities (BOQ)](#bill-of-quantities-boq)
   - [Financial Tracking (Invoicing & Expenses)](#financial-tracking-invoicing--expenses)
   - [Cost & Contract Management](#cost--contract-management)
   - [Subcontractor Management](#subcontractor-management)
   - [Tenders & Bids](#tenders--bids)
5. [Information & Collaboration](#5-information--collaboration)
   - [CDE (Common Data Environment) Document Management](#cde-common-data-environment-document-management)
   - [RFIs, Submittals & Hand-offs](#rfis-submittals--hand-offs)
   - [Reporting, AI Analytics & Exports](#reporting-ai-analytics--exports)
   - [Suggestion Box](#suggestion-box)
6. [Company Administration](#6-company-administration)
   - [Companies, Users & Invitations](#companies-users--invitations)
   - [Project Parties & Data Health](#project-parties--data-health)
   - [Project Standards](#project-standards)
   - [Workflows & Responsibilities](#workflows--responsibilities)
   - [Backup & Restore](#backup--restore)

---

## 1. System Navigation & Layout

When logging into the `/app` panel, the interface opens directly to your selected **Project Workspace**. This secure structure guarantees that your project data is protected and visible only to authorized team members.

![Project Dashboard Landing Page](/images/image-1a.png)
*Figure 1: Project Workspace Landing Dashboard featuring real-time key metrics and active module navigation.*

### Layout & Navigation Tools
- **Project Selector**: Switch between different projects instantly using the selector in the sidebar or top header. Changing the project updates all metrics and views to reflect your selected project.
- **Jump To (Ctrl K / ⌘K)**: Press Ctrl K anywhere, or click the search box, and type what you want: a module ("Inventory"), a tab inside one ("GRN", "purchase orders", "NCR", "transmittals"), a setup page ("workflows", "backup") or a reference number ("RFI-012", "PO-3"). Pick a result to go straight there.
- **Project Menu**: Inside a project the left menu is grouped around daily work: **My actions** (everything waiting on you or your party, with a count), **Collaborate** (Documents, RFIs & Submittals), **Plan & build**, **Resources**, **Money** and **Project control** (Data health, Reports, Settings). Red counts mean something is overdue; amber on Data health means required records are missing.
- **Your Work**: If you are linked to a party on the project, a **Your work** group appears under My actions with shortcuts for your role — e.g. a consultant sees *RFIs to answer* and *Submittals to review*, a contractor sees *My submittals*, *My RFIs* and *NCRs to close out*, a supervisor sees *NCRs to verify*, and an auditor sees read-only *Documents* and *Records & gaps*. The rest of the menu is ordered to suit your role. What each party may do is set in **Setup → Workflows & responsibilities**.
- **Project Card**: At the top of the project menu a card shows the project code, its status, the project name, **your role on it** (your party, project manager or company admin; auditors see *read-only*) and how many items are **waiting on you**. Click that line to open My actions — it turns red when something is overdue.
- **Menu Colours**: Each menu group has its own colour — Collaborate indigo, Plan & build blue, Resources amber, Money green, Project control slate, Your work violet. The page you are on and its main summary card use the same colour, so you can tell at a glance where you are.
- **My Actions**: Lists every RFI, submittal, NCR, variation and claim where it is your turn — assigned to you, or your party's or group's turn — plus submittal reviews your party must give and transmittals it must acknowledge, most urgent first, with due dates. Click an item to open it.
- **Notifications**: Under your **profile** (top-right menu) choose whether to get an email when something needs your action, and whether to get a **daily** or **weekly** summary of everything waiting on you.
- **Project Overview**: The **Needs attention** card shows what waits today — items waiting on you, overdue RFIs & submittals, and required records that are missing — each linking to where you deal with it.
- **Page Layout**: Every project page has the same name as its menu item and the same order: summary cards, alerts, tabs, then the working list. Charts and analysis are below the list. The blue button at the top right is the page's main action; less common actions are under **More**. On pages with tabs, the main action follows the tab you are on.
- **Key Metrics Summary Cards**: Located at the top of most pages, these cards summarize totals, active items, urgent alerts, and costs for quick review.
- **Sub-navigation Tabs**: Several complex dashboards use tabs (e.g., Inventory, Safety Board, Schedule) to help you switch between different views and sub-sections quickly. Inventory's tabs are grouped into Stock, Buying, Moving and Control. Links and Jump To open the right tab directly.

---

## 2. Operations Management

Operations Management aggregates scheduling, task execution, site works, and milestone delivery.

### Project Schedule & Tasks
The Schedule dashboard is a unified center merging tasks, schedule visualizers, and project milestones.

![Project Schedule & Tasks view](/images/image-2.png)
*Figure 2: Project Schedule management with WBS structure, Gantt visualizer, and task lists.*

#### Key Workflows & Features
1. **WBS Code Hierarchy**: Tasks are organized into Work Breakdown Structure (WBS) levels (e.g., 1.0, 1.1, 1.1.1). Parent tasks (Summary Tasks) act as containers.
2. **WBS Code Regeneration**: If tasks are reordered or updated, click the **Regenerate WBS Codes** utility to recursively recalculate all hierarchy numbers.
3. **MS Project XML Import/Export**:
   - **Import**: Click the "Import MS Project XML" action, upload your XML, choose whether to clear existing tasks, and import. This parses tasks, durations, dates, milestones, and predecessor links. WBS levels are rebuilt automatically.
   - **Export**: Streams out a native XML format matching Microsoft Project schemas.
4. **Excel Schedule Import**: Import spreadsheets directly. The system maps `Title`, `Duration`, `Predecessors`, and `Start Date` columns.
5. **Interactive Gantt Chart**: The GANTT visualizer displays durations, progress bars, and relationships (Finish-to-Start, Start-to-Start, etc.).
6. **Task Attributes**:
   - *Constraint Types*: ASAP (As Soon As Possible), ALAP, MSO (Must Start On), MFO (Must Finish On), SNET, SNLT, FNET, FNLT.
   - *Predecessors*: Repeater allows defining dependent tasks with lag or lead days (negative lag).
   - *Commissioning Phase*: Tag tasks with OHL or Energy construction stages for specialized tracking.

---

### Work Order Management (Core FSM)
Field Service Management (FSM) is integrated into task scheduling. Work Orders represent distinct operations requiring labor, material, or checklists.

#### Key Workflows & Features
1. **Work Order Checklist**: Create operational checklists (to-do check-items) that field operators tick off on-site.
2. **Cost Estimation**: Track both estimated and actual costs for Parts (materials) and Services (subcontractors/labor).
3. **Progress Sync**: When a work order's checklists are fully ticked, its progress updates the corresponding project task.

---

### Planning & Progress (Milestones)
Milestones represent key deadlines and target handovers (e.g., "Foundations Complete", "Grid Connection").

![Milestone Planning & Progress](/images/image-3.png)
*Figure 3: Milestone tracker highlighting target dates, actual completions, and variance alerts.*

#### Key Workflows & Features
1. **Stats Cards**:
   - **Total Milestones** vs. **Completed** (%)
   - **Delayed Milestones** (Target Date in the past without completion)
   - **Upcoming Milestones** (Next 30 days)
2. **Completion Action**: Click **Complete** on any pending milestone, enter the `Actual Date`, and the system locks it as completed.
3. **Reschedule Action**:
   - When rescheduling, select a new target date and specify a mandatory **Reason for Reschedule**.
   - The system automatically logs the date change and reason directly into the description field history: `[Rescheduled Month Day: Old Date → New Date] Reason`.
4. **Variance Calculations**:
   - *For Completed Milestones*: Variance calculates early or late delivery (e.g., `3d early` or `5d late`).
   - *For Pending Milestones*: Calculates days remaining or days overdue.

---

## 3. Site & Resource Management

Resource management controls materials, safety compliance, fleet utilization, and daily diaries.

### Inventory & Store Management
This module tracks physical stock from procurement request through to material usage on site.

![Inventory & Store Management Overview](/images/image-4.png)
*Figure 4: Inventory tracking page showing active product records, store locations, and pending POs.*

#### Sub-Context Tabs

Tabs are grouped into four sections — **Stock** (Products, Stores, Stock monitor, Assets), **Buying** (Requisitions, Purchase orders, Goods received), **Moving** (Issuances, Delivery notes, Transfers, Tracking) and **Control** (Adjustments, Reports, Audit trail). Pick a section, then a tab.
- **Products**: Item catalog showing SKUs, Brands, unit of measure, unit cost/selling prices, reorder levels, and total stock.
- **Stores**: Configured warehouse locations, yards, or containers scoping stock level tracking.
- **Material Requisitions**: Field requests for stock. A new request shows *Waiting for approval*. The approver clicks **Approve**, or **Reject** with a reason that the requester can see. Once approved, the store clicks **Issue**.
- **Purchase Orders (POs)**:
  - High-fidelity invoice-style builder.
  - Choose a supplier, define shipping cost, tax rate, and order items.
  - Every new order is a draft. Submit it for approval; once approved, mark it as ordered. It becomes partly or fully received as goods arrive. An approved order can no longer be edited.
- **Goods Received Notes (GRNs)**:
  - Link to POs. Check off actual quantities received against ordered quantities to add the goods to the store's stock. Rejected quantities are not added. Goods can only be received against an approved order.
- **Material Issuances**:
  - Log physical material usage. Link to site workers or subcontractors, tracking quantities and returnable status. Issued goods leave the store's stock straight away. If the store does not hold enough, nothing is issued.
- **Stock Transfers**: Sending a transfer takes the goods out of the first store and creates a delivery note. They are added to the second store when the delivery note is marked as delivered.
- **Adjustments**: Correct the stock after a physical count, damage or loss.
- **Assets Registry**: Fixed assets tracker. Track asset assignments, check-out dates, expected returns, and log maintenance events (e.g., inspections, breakdowns, maintenance costs).

#### Who Can Do What
- **See stock**: the main contractor's people in your company and your own staff who are not linked to a party. External people never see it.
- **Request materials**: anyone who may create records on the project and can open Inventory.
- **Manage stock, purchasing and assets**: company admins, the project manager, the main contractor's people and company staff who are not linked to a party on the project.
- **Approve requisitions and purchase orders**: company admins and the project manager. To let others approve, tick **Approve requisitions & purchase orders** for their party (see [Workflows & Responsibilities](#workflows--responsibilities)). Nobody else may approve a request they made, or an order they created, edited or submitted; only a company admin can.

---

### SHEQ (Safety, Health, Environment, Quality & Social)
Ensures site compliance, tracks occurrences, and measures community relationship parameters.

![SHEQ Incident & Inspections Panel](/images/image-5.png)
*Figure 5: SHEQ board showing incident levels, active inspections, and snag resolutions.*

#### Operational Pillars
1. **Safety Incidents**:
   - Record incident type (injury, near miss, property damage, chemical spill, etc.) and severity (minor, moderate, major, critical, fatal).
   - **AI-Assisted Incident Analysis**: Sends incident data to the integrated AI model to recommend preventative measures and evaluate root causes.
   - Calculates **Days Since Last Incident** to show real-time safety stats.
2. **Safety Inspections**:
   - Build checklists using custom templates. Field safety officers conduct inspections and record PASS/FAIL results per item.
3. **Snag Tracking (Defects & Quality Issues)**:
   - Identify issues, assign to team members, set deadlines, and track resolution statuses.
4. **Social & Community Records**:
   - Record complaints or local grievances. Monitor local hiring targets and community project allocations.

---

### Plant & Equipment Management
Controls company-owned fleet, machinery, and rented equipment.

![Plant & Equipment Management Dashboard](/images/image-6.png)
*Figure 6: Equipment fleet dashboard detailing active machinery allocations and fuel consumption.*

#### Key Workflows & Features
1. **Active Equipment Allocations**: Assign a machine (excavator, crane, truck) to the project, logging a daily rate.
2. **Fuel Logs Register**:
   - Log fuel date, liters filled, cost per liter, pump receipt images, and odometer/hour readings.
   - The dashboard aggregates **Month-To-Date (MTD) Fuel Costs** and total liters consumed.
3. **Preventative Maintenance Logs**: Log scheduled servicing or odometer triggers.

---

### Field Operations (Daily Site Logs)
The Daily Log is the primary mechanism for recording progress, site conditions, and manpower on a day-to-day basis.

![Daily Site Log Editor](/images/image-7.png)
*Figure 7: Daily site log form showing weather conditions, subcontractor counts, and scheduled task progress updates.*

#### Key Workflows & Features
1. **Diary Fields**: Weather (rain hours, temperature), work stoppages, labor force on-site, subcontractor counts, visitors, and general notes.
2. **Task Progress Updates**:
   - Within each daily log, list which schedule tasks were worked on.
   - Enter hours worked, status update (in progress, completed, blocked), and cumulative progress percentage.
3. **Progress Synchronization (`syncTaskProgress`)**:
   - When a daily log is approved, the system updates the main Project Schedule.
   - If progress increases, it logs the `actual_start` automatically.
   - If a task hits 100% or is marked completed in the log, its status changes to `done`, and the system logs the completion date (`actual_finish`).
   - actual hours are added to the task's historical records.
   - Summary parent tasks automatically run child rollups (`rollUpFromChildren`) to update parent phase percentages.

---

## 4. Commercial & Cost Management

This category handles commercial contracts, variations, financial health, and subcontractor progress.

### Bill of Quantities (BOQ)
The BOQ stores the project's pricing breakdown by sections (Preliminaries, Substructure, finishes, etc.).

![BOQ Sections and Items View](/images/image-8.png)
*Figure 8: BOQ detail showing item categories, variation items, and variance alerts.*

#### Key Workflows & Features
1. **Excel Paste-to-Import**:
   - Click **Excel Paste Import**, copy columns straight from Excel (Code, Description, Unit, Quantity, Rate, Category), paste into the raw text area, and click submit. The system parses and populates the items.
2. **Bulk CSV Upload**:
   - Upload a CSV file matching standard templates (`Code, Description, Unit, Qty, Rate`). The system skips headers and imports the lines.
3. **Variations**: Toggle the `is_variation` option on any import to record items as contract variations.
4. **Variance Alerts**: Automatically monitors quantity discrepancies (e.g. actual quantities completed on site exceeding the original BOQ limit) and raises flags.

---

### Financial Tracking (Invoicing & Expenses)
Monitors cash flow, incoming payments, and outgoing operational expenses.

#### Key Workflows & Features
1. **Client Invoicing**: Draft invoices, add invoice line items, calculate taxes, track due dates, and monitor collection rate percentage.
2. **Invoice Payments**: Record payment amount, receipt dates, reference numbers (cheques/electronic transfers), and payment methods.
3. **Expenses Tracking**: Categorize expenses (material, labor, permit, equipment, overhead). Routes requests through an approval workflow (Draft → Submitted → Approved/Rejected).
4. **Financial Health Stats**: Aggregates Outstanding receivables, Collection rate, and Cash balances.
5. **Who Sees What**: Invoices are shown to parties that may see *Contract sums, variations, claims & invoices*. Draft invoices, variations and claims stay hidden from other parties until they are sent. Expenses, budgets, quotations and the net balance are shown only to parties that may see *Costs*. By default a client sees invoices but no costs.

---

### Cost & Contract Management
Handles formal contracts with subcontractors, suppliers, or the client.

![Contracts and Certified Payments panel](/images/image-9.png)
*Figure 9: Contracts manager displaying original values, revised contract sums, variation logs, and retainage.*

#### Key Workflows & Features
1. **Stats Cards**:
   - **Original Sum** vs. **Revised Contract Sum**.
   - **Total Payments** certified.
   - **Retainage Held** (amount withheld for safety/defect liabilities).
2. **Record Payment Certificate**:
   - Log a certified payment with details (Certificate #, date, reference).
   - If `retainage_percent` is configured (e.g., 10%), the system automatically calculates the retainage amount from the payment, updating the `retainage_held` aggregate.
   - **Retainage Release**: Record a release payment to subtract from `retainage_held` and add to `retainage_released`.
3. **Variation Action**:
   - Add an addition or deduction to the contract, with the reason.
   - If you may approve variations, the contract sum changes straight away. If not, a variation request is sent for approval and the contract sum stays the same.
   - Requests appear under **Variations waiting for a decision**. An approver clicks **Decide** and approves or rejects (a rejection needs a reason). Nobody can decide on their own request.
   - Approval recalculates the `revised_value` and appends a structured log entry to the contract description: `[Variation Date — +Amount] Reason`.

---

### Subcontractor Management
Dedicated section for managing subcontractor work packages.

#### Key Workflows & Features
1. **Subcontractor Registry**: Store subcontractor contacts, emails, and active statuses.
2. **Work Packages**: Allocate specific BOQ items to a subcontractor, track progress, contract value, and paid-to-date figures.

---

### Tenders & Bids
Establishes and tracks the company's business pipeline, estimating workflow, and competitive bids.

#### Key Workflows & Features
1. **Tender Pipeline & Status Tracking**:
   - Track bid progression through formal stages: `Identified` (identifying a new RFP/RFQ opportunity), `Preparing` (compiling estimate rates), `Submitted` (formal bid submitted), `Shortlisted`, `Awarded` (won!), `Lost`, or `Withdrawn`.
2. **Lead Estimator Assignment**:
   - Assign tenders to a Lead Estimator to coordinate rate compilation and review due dates.
3. **Financial Estimation**:
   - Log `Estimated Value` (expected contract size) vs. `Our Bid Amount` (actual price submitted to client) alongside `Win Probability (%)` to feed pipeline forecasts.
4. **AI-Powered Tender Analysis**:
   - Click the **AI** sparkles button on a tender card to automatically trigger the `AiAssistantService`. The assistant parses descriptions to extract key technical requirements, highlights bid risks, and produces a structured "Bid/No-Bid" recommendation.
5. **Bid Strategy & Lessons Learned**:
   - Record competitors, strategy notes, and document the specific `Loss Reason` if the tender is lost, supporting historical analysis for future bids.
6. **Company-wide Stages Customization**:
   - Set up custom estimation gates (e.g. pre-qualification, site visits, management sign-off) under **Settings -> Tender Stages** or **Settings -> Bid Stages**.

---

## 5. Information & Collaboration

Documents, communications, and reporting tools.

### CDE (Common Data Environment) Document Management
ISO 19650 compliant document manager for blueprint revisions, manuals, and correspondence.

#### Key Workflows & Features
1. **Document Status**:
   - Every document carries one status: **Work in Progress**, **Draft**, **Under Review**, **Approved**, **Needs Revision**, **Published** or **Archived**.
   - Older documents tagged with ISO 19650 codes (S0–S7) are shown with the matching status automatically.
2. **Discipline Tags**: Tag documents by field (Architecture, Structural, Mechanical, Electrical, Civil, etc.).
3. **Revision Management**: System supports major/minor revision tracking (`P01`, `P02`, `Rev A`, `Rev B`).
4. **Document Sharing Links**: Generate external download links with configured expiration dates.
5. **Transmittals**: Compile multiple documents, select recipients, write package details, and send formal transmittal packages.
   - **Distribute**: choose the documents and *why* you are issuing them (For review, For approval, For information, For construction). The project's distribution rules pick the receiving parties (you can untick or add parties). One transmittal per party is sent and emailed with a one-click **Acknowledge** link; for review and approval a reply date is set.
   - The **Distribution** tab shows each transmittal's status, who acknowledged it and the reply date (red when late). People in the receiving party can click **Acknowledge** there too.
   - Documents can also go out automatically when they reach a status (e.g. *Published* → *For construction*), if your admin switches that on.
6. **Approved Documents Are Locked**:
   - When a document is **Approved** or **Published** it is locked so the approved version cannot be changed by accident.
   - An approved document can still move forward to **Published** or **Archived**.
   - To change it, add a **new revision** and describe what changed — the reason is required. The approved version is kept as a snapshot and the document goes back for review (**Needs Revision**).
   - Only parties allowed to *revise locked records* (see **Setup → Workflows & responsibilities**, or the project's responsibility matrix on Data health) can publish, archive or revise approved documents.
7. **Reviewers Approve**:
   - Only parties allowed to *approve documents* can set a document to Approved, Needs Revision, Published or Archived. By default these are the client, the consultant and the supervisor, plus company admins and the project manager.
   - Everyone else who may add documents can move them between Work in Progress, Draft and Under Review.
8. **Documents You Can See**: A party that may see *All documents* sees everything, drafts included. The client sees approved and published documents. Subcontractors see the documents they uploaded and those shared with them or sent to them by transmittal.

---

### RFIs, Submittals & Hand-offs
Technical query and material approval pipelines.

#### Key Workflows & Features
1. **RFIs (Requests for Information)**:
   - Create technical questions, assign to engineering teams, set due dates, and track answer turnarounds.
   - Metrics automatically track **Average RFI Response Time** in days.
2. **Submittals**:
   - Workflow for shop drawings, material samples, and specifications.
   - Review cycles: `Pending` → `Under Review` → `Approved / Approved as Noted / Revise & Resubmit / Rejected`.
3. **Ball in Court (Whose Turn)**:
   - Every open RFI, submittal, NCR, variation and claim shows which party and person must act next, and since when.
   - Who acts at each stage is set by your company admin under **Setup → Workflows & responsibilities**, and can be changed per project. A person assigned on the record always acts first.
   - Due dates come from the contract time limits in **Project standards** (e.g. FIDIC, NEC4). Overdue items are escalated automatically and each party receives a weekly summary.
4. **Locked Records & Revisions**:
   - Approved records are locked. To change one, create a formal revision with a reason; the previous version is kept as a snapshot.
5. **Record Page**:
   - Click an RFI or submittal number (or **Open**) to see everything on one page: the question or submission, the answer or formal response, the reviews by party, a **discussion thread** with file attachments, the **hand-off history** (each party, how long they held it, and whether they were late), formal revisions and activity.
   - Actions on the page: **Answer**, **Close RFI**, **Not answered — reopen** (the person who raised it), **Send for review**, **Give your review**, **Issue response now** and **Resubmit (new revision)**.
6. **Parallel Submittal Review**:
   - **Send for review** asks several parties at once (e.g. Consultant and Client) and sets the date reviews are due. Each party gets an email.
   - Each party gives a code: **A — Approved**, **B — Approved as noted**, **C — Revise & resubmit**, **D — Rejected**, with comments and marked-up files.
   - When the last party responds, the codes combine into the **formal response** — the most severe code wins — and the submittal moves on (back to the contractor for C or D).
   - The project manager can **Issue response now** if a party has not replied; remaining reviews are cancelled.
7. **Emails You Can Act On**:
   - When something becomes your turn — an RFI to answer, a review to give, a transmittal to acknowledge — you get an email with a one-click button. It opens a simple page to respond **without signing in**.
   - The link works only for you, for 14 days, and only while the item is still waiting on you. Do not forward these emails.
   - Choose a **daily or weekly summary** of everything waiting on you, or turn the emails off, under your **profile → Notifications**.
8. **Turnaround Register**:
   - The **Turnaround register** tab shows, for each party, what they hold now, how many are overdue, how many they have passed on, the **average days** they take, the share done **on time** and the oldest open item.
   - **Ageing** groups open items by how long they have waited (0–7, 8–14, 15–28, over 28 days). Click a party to list what it is holding. Filter by RFIs or submittals and by period, and export to CSV.
   - History is recorded from the day this feature was switched on; items open at that time start from their current turn.

---

### Reporting, AI Analytics & Exports
Provides operational analytics and compliance records.

#### Key Workflows & Features
1. **AI Project Pulse**:
   - Employs an LLM service (`AiAssistantService`) to scan all project data (tasks, milestones, safety incidents, contract cost variance, expenses, and document suitabilities).
   - Generates a concise text-based analysis of project health and highlights critical issues.
2. **Ask AI Assistant**:
   - Chat box inside the reporting module that answers queries using the current project snapshot context.
3. **Filament CSV Exports**:
   - Instantly export CSV sheets formatted for local compliance audits (including URA tax audits) for:
     - Financials
     - Tasks
     - CDE Documents
     - Safety/SHEQ logs
     - Cost Contracts
     - Inventory Audit / Stock valuation
     - Slow moving stock & material expirations

---

### Suggestion Box
An anonymous channel for workers and field crews to submit feedback. Open it from the small amber light-bulb button in the **bottom-right corner** of every page, or from **Suggestions** in the project menu.

#### Key Workflows & Features
1. **Submissions**: Click **Submit Suggestion**, select a category (Safety, process, equipment, communication, work_conditions, general), choose priority, and type feedback. Submissions are anonymous.
2. **Voting**: Team members can upvote suggestions.
3. **Admin Actions**: Project managers can view suggestions, post official responses, and update feedback statuses (`Reviewed`, `In Progress`, `Implemented`, `Dismissed`).

---

## 6. Company Administration

Settings and tools for company administrators.

### Companies, Users & Invitations
One login can belong to several companies, with a different access level in each.

#### Key Workflows & Features
1. **Invite People**: Under **Admin → Users**, or from a project's team, click **Invite people**. Enter one or more email addresses, then choose the access level and the projects. The person receives an email and joins once they accept.
   - **External** is for clients, consultants, subcontractors, authorities and anyone else outside your company. They open only the projects they are invited to: no company dashboard, lists, users or settings, and no mobile app data.
   - **Organisation**: when you invite someone to a project, choose the organisation they represent, or add a new one with its role (client, consultant, supervisor, main contractor, subcontractor, auditor, other). It decides what they can see and do.
   - An external person without an organisation has no access to the project until one is set on the project's **Data health** page.
2. **Existing Accounts**: If the email already has an InfraHub account (for example with another company), the invitation is added to that account — no second login is needed.
3. **Switching Company**: Users who belong to more than one company switch between them from the company menu in the top bar. Each company's data stays completely separate.
4. **Re-sending**: Inviting someone who has not yet activated their account sends the onboarding email again.
5. **Changing Someone to External**: People from outside who were invited earlier as *Member* keep that level. Edit them under **Admin → Users**, set the level to **External** and link them to their organisation on each project.
6. **Removing Access**: Removing a user from a company only removes access to that company; their access to other companies is untouched.

---

### Project Parties & Data Health
Tracks every organisation on a project (client, consultant, supervisor, contractors, auditors) and the records each must supply, so nothing goes missing.

#### Key Workflows & Features
1. **Parties**: On a project's **Data health** page, add each party, its role, lead person and contact email. Link team members to their party. For a subcontractor, also choose its **subcontractor record**, so its people see their own packages.
2. **Required Records**: Choose which records each party must submit and how often (e.g. daily site diary, weekly progress report, monthly safety report). **Standard setup** adds the company template in one click.
3. **Tracking**: The page shows what is received, due and missing for every period. Daily records are only expected on working days; public holidays are excused automatically. Items can be waived with a reason.
4. **Missed-Record Alerts**: The responsible party (and optionally the project manager) is notified when a record is missing.
5. **Open Hand-offs**: Lists everything waiting on each party (ball in court), with the oldest and overdue items first.
6. **Responsibility Matrix**: Adjust what each party can see and do on this project. It starts from the company default. To let a funder or authority see the finances of one project, tick *Contract sums, variations, claims & invoices* and *Costs* for auditors here.
7. **Groups**: Teams inside the project that cut across parties — e.g. a *Design review panel* with the consultant's engineer and the client's representative, or a *QA team*. Click **Add group**, name it, pick members (people can be in several groups) and an optional lead, and tick any **extra permissions** the members should have on top of their party's (auditors always stay read-only). Groups can then be chosen as *who acts next* in **Settings → Standards → Review routing** (the lead acts and every member sees the item in My actions), and named in approval chains.

---

### Project Standards
Company admins set the rules every project follows under **Setup → Project standards**.

#### Settings
1. **Contract & Time Limits**: Choose the usual contract form (FIDIC Red/Yellow 2017, NEC4 ECC or custom). Typical time limits fill in automatically — RFI response, submittal review, NCR close-out, claim notice and determination — and set the default due dates on new records. Check them against each contract's Particular Conditions or Contract Data.
2. **Working Calendar**: Working days and public holidays.
3. **Required Records Template**: What **Standard setup** adds to a project, how often, and how many days are allowed after each period.
4. **Names & Notifications**: Plain party role names (Client, Consultant…) or ISO 19650 names (Appointing party, Lead appointed party…), and missed-record notifications.

#### Project Overrides
On a project, open **Settings → Standards**. Each section follows the company standard until **Set for this project only** is switched on; it is then pre-filled with the company values for you to adjust. Site non-working days can always be added for a single project.

---

### Workflows & Responsibilities
Company admins decide who acts next and what each party can see and do, under **Setup → Workflows & responsibilities**.

#### Settings
1. **Who Acts Next**: For each stage of RFIs, submittals, NCRs, variations and claims, choose the responsible party — e.g. submittals in review go to the Consultant, or to the Client. **Originator's own party** sends the record back to whoever raised it. This drives ball in court, reminders and escalations.
2. **Responsibility Matrix**: For each party role, tick what it **can see** and what it **can do** — raise or answer RFIs, submit or review submittals, report, action or verify NCRs, request or approve variations, manage stock, approve requisitions and purchase orders, manage BOQ, contracts, tenders and finances, approve BOQs and expenses, approve daily site logs, submit or determine claims, revise locked records, manage standards. Company admins and the project manager can always do everything; auditors are always read-only.
   - **Prices and money**: by default the main contractor and the consultant manage BOQs, contracts, tenders and finances. Subcontractors, supervisors and others record site work and progress only.
   - **Approving BOQs and expenses**: only company admins and the project manager, unless you tick it for a party. After approval, only an approver can edit or delete the record.
   - **Approving daily site logs**: the supervisor and the consultant, plus company admins and the project manager. An approved log can only be changed by an approver.
   - Buttons a person may not use are hidden.
   - **Approving documents**: the client, the consultant and the supervisor, plus company admins and the project manager.
   - The mobile app follows the same rules as the web pages.
   - **What each party can see**: tick the kinds of records each party sees in full. For the rest, they see only what is theirs: raised by them, assigned to them or sent to them. Pages with nothing for them are left out of the menu.

     | Party | Default |
     |---|---|
     | Client | Schedule, approved and published documents, contract sums, variations, claims and invoices, plus RFIs, submittals and other records that are theirs. No costs, BOQ rates, stock or subcontractor packages. |
     | Consultant | Everything on the project except costs and stock. |
     | Supervisor | Schedule, site records, documents, RFIs and submittals. No money or stock. |
     | Main contractor | Everything. External people need *Costs, also for external people* switched on and never see your stock. |
     | Subcontractor | Its own tasks, packages, site records, RFIs and documents. |
     | Auditor | Read-only. No financial records, unless the project switches them on. |
     | Other | Only documents and items sent to them. |

   - Your own staff who are not linked to a party see the whole project.
3. **Approval Chains**: Multi-step sign-off sequences are set up under **Workflow templates** (linked from the page).
4. **Document Distribution**: For each purpose (For review, For approval, For information, For construction), tick the party roles that receive the documents and the days allowed to reply (empty = the contract's review period for review and approval). Optionally send documents out automatically when they become *Under review*, *Approved* or *Published*.
5. **Restore Defaults**: Puts routing, the matrix and distribution rules back to the built-in defaults.
6. **Groups in Approval Chains**: In **Workflow templates**, a step can name a project group (e.g. *QA team*). On each project, the members of the group with that name approve the step — so one company template works on every project with that project's own people.

#### Project Overrides
- Routing: **Settings → Standards → Review routing → Set for this project only**.
- Distribution: **Settings → Standards → Document distribution → Set for this project only**.
- Matrix: the project's **Data health** page → **Responsibility matrix**.

---

### Backup & Restore
Each company can back up and restore its own data and files, without affecting any other company.

#### Key Workflows & Features
1. **Back Up Now**: Under **Admin → Backup & Restore**, click **Back up now**. The backup includes your company's records and uploaded files and is prepared in the background (a few minutes for large companies). It then appears in the list with its record count, file count and size.
2. **Download**: Download any backup to keep your own copy.
3. **Upload a Backup**: Upload a previously downloaded copy; it is verified before it is added to the list. Only backups of your own company are accepted.
4. **Restore**: Click **Restore**, type your company name and your password to confirm. While a restore runs, the company is temporarily paused for its users.
5. **Retention**: Only the most recent backups are kept on the server; older ones are removed automatically, so download any copy you need to keep.
