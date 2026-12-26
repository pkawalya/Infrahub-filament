<?php

namespace App\Filament\App\Support;

use App\Filament\App\Resources\CdeProjectResource;
use App\Models\CdeProject;
use App\Models\ProjectObligationItem;
use App\Models\Rfi;
use App\Models\Submittal;
use App\Models\User;
use App\Services\HandOff\HandOffTracker;

/**
 * The project menu, in one place: the sidebar (CdeProjectResource) and the
 * Ctrl+K "jump to" search both read it, so every module and every tab inside
 * a module can be found by name — including the words people actually type
 * ("GRN", "PO", "NCR", "drawings").
 *
 * Grouped around daily work: what's waiting on me, collaboration (documents,
 * RFIs), planning & site, resources, money, then project control.
 */
class ProjectNavigation
{
    /**
     * group => [key => item]. An item shows when any of its 'modules' is
     * enabled on the project (empty = always). 'tabs' are tab key => label
     * (?tab=key), with optional extra search words after a '|'.
     */
    public const GROUPS = [
        '' => [
            'overview' => ['label' => 'Overview', 'icon' => 'heroicon-o-home', 'route' => 'view', 'words' => 'home dashboard summary'],
            'my-actions' => ['label' => 'My actions', 'icon' => 'heroicon-o-inbox-arrow-down', 'route' => 'my-actions', 'words' => 'inbox waiting my turn ball in court to do'],
        ],
        'Collaborate' => [
            'cde' => ['label' => 'Documents', 'icon' => 'heroicon-o-folder-open', 'route' => 'module-cde', 'modules' => ['cde'], 'words' => 'cde drawings files iso 19650',
                'tabs' => ['files' => 'Document files|drawings upload', 'distribution' => 'Distribution & transmittals|transmittal send', 'comments' => 'Document comments', 'pipeline' => 'Review pipeline|approval workflow']],
            'rfi' => ['label' => 'RFIs & Submittals', 'icon' => 'heroicon-o-chat-bubble-left-right', 'route' => 'module-rfi-submittals', 'modules' => ['cde'], 'words' => 'request for information query',
                'tabs' => ['rfis' => 'RFIs|request for information query', 'submittals' => 'Submittals|shop drawings samples approval']],
            'suggestions' => ['label' => 'Suggestions', 'icon' => 'heroicon-o-light-bulb', 'route' => 'module-suggestion-box', 'modules' => ['suggestion_box'], 'words' => 'feedback ideas'],
        ],
        'Plan & build' => [
            'schedule' => ['label' => 'Schedule', 'icon' => 'heroicon-o-calendar-days', 'route' => 'module-task-workflow', 'modules' => ['task_workflow', 'core', 'planning_progress'], 'words' => 'tasks gantt programme ms project',
                'tabs' => ['schedule' => 'Gantt schedule|tasks programme', 'milestones' => 'Milestones', 'work_orders' => 'Work orders|fsm checklist']],
            'field' => ['label' => 'Field logs', 'icon' => 'heroicon-o-map-pin', 'route' => 'module-field-management', 'modules' => ['field_management'], 'words' => 'daily diary site log attendance weather'],
            'sheq' => ['label' => 'SHEQ', 'icon' => 'heroicon-o-shield-check', 'route' => 'module-sheq', 'modules' => ['sheq'], 'words' => 'safety health environment quality',
                'tabs' => ['incidents' => 'Safety incidents|accident near miss', 'inspections' => 'Safety inspections|checklist', 'snags' => 'Snags|defects punch list', 'social' => 'Social & community|grievance complaints', 'ncrs' => 'NCRs|non-conformance quality']],
        ],
        'Resources' => [
            'inventory' => ['label' => 'Inventory', 'icon' => 'heroicon-o-cube', 'route' => 'module-inventory', 'modules' => ['inventory'], 'words' => 'stock store materials',
                'tabs' => [
                    'products' => 'Products|items catalogue sku', 'assets' => 'Assets|tools register', 'stores' => 'Stores|warehouse yard',
                    'requisitions' => 'Material requisitions|request mr', 'purchase_orders' => 'Purchase orders|po buy procurement',
                    'grn' => 'Goods received notes (GRN)|grn receive delivery', 'issuances' => 'Material issuances|issue', 'delivery_notes' => 'Delivery notes|dn',
                    'transfers' => 'Stock transfers|move', 'adjustments' => 'Stock adjustments|count correction', 'stock_monitor' => 'Stock monitor|reorder low stock',
                    'tracking' => 'Material tracking', 'inv_reports' => 'Inventory reports|valuation', 'audit_trail' => 'Inventory audit trail',
                ]],
            'equipment' => ['label' => 'Equipment', 'icon' => 'heroicon-o-truck', 'route' => 'module-equipment', 'modules' => ['equipment'], 'words' => 'plant machinery fuel'],
            'subcontractors' => ['label' => 'Subcontractors', 'icon' => 'heroicon-o-user-group', 'route' => 'module-subcontractors', 'modules' => ['subcontractors'], 'words' => 'subcontract vendors'],
        ],
        'Money' => [
            'contracts' => ['label' => 'Contracts', 'icon' => 'heroicon-o-document-check', 'route' => 'module-cost-contracts', 'modules' => ['cost_contracts'], 'words' => 'cost variations claims payment certificates'],
            'boq' => ['label' => 'BOQ', 'icon' => 'heroicon-o-calculator', 'route' => 'module-boq-management', 'modules' => ['boq_management'], 'words' => 'bill of quantities rates'],
            'financials' => ['label' => 'Financials', 'icon' => 'heroicon-o-banknotes', 'route' => 'module-financials', 'modules' => ['financials'], 'words' => 'finance money',
                'tabs' => ['invoices' => 'Invoices|billing', 'expenses' => 'Expenses|costs spend', 'quotations' => 'Quotations|quotes', 'receipts' => 'Receipts|payments received']],
            'bidding' => ['label' => 'Tenders & Bids', 'icon' => 'heroicon-o-trophy', 'route' => 'module-bidding', 'modules' => ['bidding'], 'words' => 'tender bid estimate'],
        ],
        'Project control' => [
            'data-health' => ['label' => 'Data health', 'icon' => 'heroicon-o-clipboard-document-check', 'route' => 'data-health', 'words' => 'parties required records missing responsibility matrix hand-offs'],
            'reports' => ['label' => 'Reports', 'icon' => 'heroicon-o-chart-bar', 'route' => 'module-reporting', 'modules' => ['reporting'], 'words' => 'analytics exports ai pulse'],
            'settings' => ['label' => 'Settings', 'icon' => 'heroicon-o-cog-6-tooth', 'route' => 'edit', 'words' => 'edit project standards modules routing contract'],
        ],
    ];

    /**
     * Each group's colour: its sidebar label, the active item and the main
     * stat card on its pages share it, so you can tell where you are at a glance.
     * group => [css slug, from, to]
     */
    public const ACCENTS = [
        '' => ['home', '#0f766e', '#14b8a6'],
        'Your work' => ['work', '#6d28d9', '#a78bfa'],
        'Collaborate' => ['collaborate', '#3730a3', '#6366f1'],
        'Plan & build' => ['build', '#0369a1', '#0ea5e9'],
        'Resources' => ['resources', '#b45309', '#f59e0b'],
        'Money' => ['money', '#047857', '#10b981'],
        'Project control' => ['control', '#334155', '#64748b'],
    ];

    /** The menu group a page belongs to ('' = top items), or null for non-project pages. */
    public static function groupOf(?object $page): ?string
    {
        if (! $page) {
            return null;
        }

        foreach (self::GROUPS as $group => $items) {
            foreach (array_keys($items) as $key) {
                foreach (self::PAGES[$key] ?? [] as $class) {
                    if ($page instanceof $class) {
                        return $group;
                    }
                }
            }
        }

        return null;
    }

    /** The menu's name for a page, or null when the page has no menu item. */
    public static function labelOf(object $page): ?string
    {
        foreach (self::GROUPS as $items) {
            foreach ($items as $key => $item) {
                foreach (self::PAGES[$key] ?? [] as $class) {
                    if ($page instanceof $class) {
                        return $item['label'];
                    }
                }
            }
        }

        return null;
    }

    /** Pages that belong to each item (for highlighting the active one). */
    public const PAGES = [
        'overview' => [\App\Filament\App\Resources\CdeProjectResource\Pages\ViewCdeProject::class],
        'my-actions' => [\App\Filament\App\Resources\CdeProjectResource\Pages\MyActionsPage::class],
        'cde' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\CdePage::class],
        'rfi' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\RfiSubmittalPage::class, \App\Filament\App\Resources\CdeProjectResource\Pages\Modules\RfiSubmittalRecordPage::class],
        'suggestions' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\SuggestionBoxPage::class],
        'schedule' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\TaskWorkflowPage::class],
        'field' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\FieldManagementPage::class],
        'sheq' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\SheqPage::class],
        'inventory' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\InventoryPage::class],
        'equipment' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\EquipmentPage::class],
        'subcontractors' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\SubcontractorPage::class],
        'contracts' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\CostContractsPage::class],
        'boq' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\BoqPage::class],
        'financials' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\FinancialsPage::class],
        'bidding' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\BiddingPage::class],
        'data-health' => [\App\Filament\App\Resources\CdeProjectResource\Pages\DataHealthPage::class],
        'reports' => [\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\ReportingPage::class],
        'settings' => [\App\Filament\App\Resources\CdeProjectResource\Pages\EditCdeProject::class],
    ];

    /**
     * Who can open what: item key => permissions, any one of which is enough.
     * Items not listed are open to everyone on the project. Pages list only the
     * records the person may see, so someone who can add a record gets the page.
     */
    public const NEEDS = [
        'rfi' => ['see_rfis', 'raise_rfi', 'answer_rfi', 'submit_submittal', 'review_submittal'],
        'schedule' => ['see_schedule', 'create_record'],
        'field' => ['see_site', 'create_record'],
        'sheq' => ['see_site', 'create_record', 'report_ncr', 'action_ncr', 'verify_ncr'],
        'inventory' => ['see_stock'],
        'equipment' => ['see_site'],
        'subcontractors' => ['see_packages'],
        'contracts' => ['see_contracts'],
        'boq' => ['see_boq'],
        'financials' => ['see_contracts', 'see_costs'],
        'bidding' => ['see_boq'],
        'reports' => ['see_reports'],
        'data-health' => ['see_reports'],
    ];

    /** What the project-wide pages (reports, data health) add up, so what you must see to open them. */
    public const REPORTS_NEED = ['see_schedule', 'see_site', 'see_rfis', 'see_documents'];

    /** Older pages that belong to a menu item but are not in the menu. */
    public const EXTRA_PAGES = [
        \App\Filament\App\Resources\CdeProjectResource\Pages\Modules\CoreFsmPage::class => 'schedule',
        \App\Filament\App\Resources\CdeProjectResource\Pages\Modules\PlanningProgressPage::class => 'schedule',
    ];

    /** The menu item a page class belongs to. */
    public static function keyOf(string $page): ?string
    {
        foreach (self::PAGES as $key => $classes) {
            foreach ($classes as $class) {
                if (is_a($page, $class, true)) {
                    return $key;
                }
            }
        }

        return self::EXTRA_PAGES[$page] ?? null;
    }

    /** May this person open this part of the project? */
    public static function canOpen(CdeProject $project, ?User $user, ?string $key): bool
    {
        if (! $user) {
            return false;
        }
        if ($key === null || ! isset(self::NEEDS[$key])) {
            return true;
        }

        $matrix = app(\App\Services\ProjectResponsibilityMatrix::class);

        // Tenders are the company's own, not the project's.
        if ($key === 'bidding' && $matrix->isExternal($user, $project)) {
            return false;
        }
        // Subcontractors open the page for their own packages.
        if ($key === 'subcontractors' && $matrix->userPartyRole($user, $project) === 'subcontractor') {
            return true;
        }

        foreach (self::NEEDS[$key] as $permission) {
            if ($permission === 'see_reports'
                ? collect(self::REPORTS_NEED)->every(fn ($p) => $matrix->allows($user, $project, $p))
                : $matrix->allows($user, $project, $permission)) {
                return true;
            }
        }

        // Someone a sign-off step names has to be able to open it.
        return $key === 'sheq' && app(\App\Services\Sheq\SheqSignOff::class)->asks($user, $project);
    }

    /**
     * Role-based shortcuts ("Your work"): label, capability (responsibility
     * matrix), target item key, tab, and the hand-off types it counts.
     */
    public const SHORTCUTS = [
        'answer_rfi' => ['RFIs to answer', 'answer_rfi', 'rfi', 'rfis', ['rfi']],
        'review_submittal' => ['Submittals to review', 'review_submittal', 'rfi', 'submittals', ['submittal', 'submittal_review']],
        'approve_variation' => ['Variations to decide', 'approve_variation', 'contracts', null, ['change_order']],
        'determine_claim' => ['Claims to determine', 'determine_claim', 'contracts', null, ['claim']],
        'raise_rfi' => ['My RFIs', 'raise_rfi', 'rfi', 'rfis', ['rfi']],
        'submit_submittal' => ['My submittals', 'submit_submittal', 'rfi', 'submittals', ['submittal']],
        'action_ncr' => ['NCRs to close out', 'action_ncr', 'sheq', 'ncrs', ['ncr']],
        'verify_ncr' => ['NCRs to verify', 'verify_ncr', 'sheq', 'ncrs', ['ncr']],
        'report_ncr' => ['Report an NCR', 'report_ncr', 'sheq', 'ncrs', []],
        'create_record' => ['Daily site diary', 'create_record', 'field', null, []],
        'upload_document' => ['Upload documents', 'upload_document', 'cde', 'files', []],
        'request_variation' => ['Variations & claims', 'request_variation', 'contracts', null, ['change_order', 'claim']],
        'audit_documents' => ['Documents (read-only)', 'view', 'cde', null, []],
        'audit_records' => ['Records & gaps', 'view', 'data-health', null, []],
        'audit_reports' => ['Reports & exports', 'view', 'reports', null, []],
    ];

    /** Per party role: shortcuts in priority order, then the order of the menu groups. */
    public const ROLE_VIEWS = [
        'client' => [['approve_variation', 'determine_claim', 'review_submittal', 'raise_rfi'], ['Collaborate', 'Money', 'Plan & build', 'Resources', 'Project control']],
        'consultant' => [['answer_rfi', 'review_submittal', 'approve_variation', 'determine_claim'], ['Collaborate', 'Plan & build', 'Money', 'Resources', 'Project control']],
        'supervisor' => [['verify_ncr', 'report_ncr', 'create_record', 'answer_rfi'], ['Plan & build', 'Collaborate', 'Resources', 'Money', 'Project control']],
        'main_contractor' => [['submit_submittal', 'raise_rfi', 'action_ncr', 'create_record'], ['Plan & build', 'Resources', 'Collaborate', 'Money', 'Project control']],
        'subcontractor' => [['create_record', 'action_ncr', 'submit_submittal', 'raise_rfi'], ['Plan & build', 'Resources', 'Collaborate', 'Money', 'Project control']],
        'auditor' => [['audit_documents', 'audit_records', 'audit_reports'], ['Project control', 'Collaborate', 'Money', 'Plan & build', 'Resources']],
        'other' => [['upload_document', 'raise_rfi'], ['Collaborate', 'Plan & build', 'Resources', 'Money', 'Project control']],
    ];

    /**
     * The menu as this person should see it: their party's shortcuts first
     * ("Your work", with counts of what waits on them), then the groups in the
     * order that suits their role. People without a party (company admins,
     * project managers) get the standard menu.
     *
     * @return array{role: ?string, work: list<array{label: string, url: string, count: int, key: string}>, groups: array}
     */
    public static function menu(CdeProject $project, ?User $user): array
    {
        $groups = self::groups($project, $user);
        $role = $user ? self::partyRole($project, $user) : null;

        if (! $role || ! isset(self::ROLE_VIEWS[$role])) {
            return ['role' => $role, 'work' => [], 'groups' => $groups];
        }

        [$shortcuts, $order] = self::ROLE_VIEWS[$role];
        $matrix = app(\App\Services\ProjectResponsibilityMatrix::class);
        $items = collect($groups)->flatMap(fn ($g) => $g)->all();
        $mine = app(HandOffTracker::class)->mine($project, $user)->countBy('type');

        $work = [];
        foreach ($shortcuts as $key) {
            [$label, $capability, $target, $tab, $types] = self::SHORTCUTS[$key];
            if (! isset($items[$target]) || ! $matrix->allows($user, $project, $capability)) {
                continue; // module off, or this party may not do it
            }
            $work[] = ['key' => $key, 'label' => $label, 'url' => self::url($project, $items[$target], $tab),
                'count' => (int) collect($types)->sum(fn ($t) => $mine[$t] ?? 0)];
        }

        $ordered = array_intersect_key($groups, ['' => true]);
        foreach ($order as $group) {
            if (isset($groups[$group])) {
                $ordered[$group] = $groups[$group];
            }
        }

        return ['role' => $role, 'work' => $work, 'groups' => $ordered + $groups];
    }

    /** The person's party role on the project, only when they are linked to a party. */
    public static function partyRole(CdeProject $project, User $user): ?string
    {
        $partyIds = app(HandOffTracker::class)->partyIdsFor($project, $user);

        return $partyIds
            ? \App\Models\ProjectParty::withoutGlobalScopes()->whereKey($partyIds[0])->value('role')
            : null;
    }

    /** Items available on this project: group => [key => item]. */
    public static function groups(CdeProject $project, ?User $user = null): array
    {
        $enabled = $project->getEnabledModules();

        return collect(self::GROUPS)
            ->map(fn ($items) => array_filter($items, fn ($item, $key) => (empty($item['modules']) || array_intersect($item['modules'], $enabled))
                && (! $user || self::canOpen($project, $user, $key)), ARRAY_FILTER_USE_BOTH))
            ->filter()
            ->all();
    }

    public static function url(CdeProject $project, array $item, ?string $tab = null): string
    {
        $url = CdeProjectResource::getUrl($item['route'], ['record' => $project]);

        return $tab ? $url.'?'.http_build_query(['tab' => $tab]) : $url;
    }

    /** Tabs with their own permission, on pages that also have open tabs. */
    public const TAB_NEEDS = ['invoices' => 'see_contracts', 'receipts' => 'see_contracts', 'expenses' => 'see_costs', 'quotations' => 'see_costs'];

    public static function canOpenTab(CdeProject $project, User $user, string $tab): bool
    {
        return ! isset(self::TAB_NEEDS[$tab])
            || app(\App\Services\ProjectResponsibilityMatrix::class)->allows($user, $project, self::TAB_NEEDS[$tab]);
    }

    /**
     * Every place on the project that can be jumped to: modules and their
     * tabs, each with the words it can be found by.
     *
     * @return list<array{label: string, where: string, url: string, words: string}>
     */
    public static function destinations(CdeProject $project, ?User $user = null): array
    {
        $out = [];

        foreach (self::groups($project, $user) as $group => $items) {
            foreach ($items as $item) {
                $out[] = ['label' => $item['label'], 'where' => $group ?: 'Project', 'url' => self::url($project, $item), 'words' => $item['words'] ?? ''];

                foreach ($item['tabs'] ?? [] as $tab => $label) {
                    if ($user && ! self::canOpenTab($project, $user, $tab)) {
                        continue;
                    }
                    [$label, $words] = array_pad(explode('|', $label, 2), 2, '');
                    $out[] = ['label' => $label, 'where' => $item['label'], 'url' => self::url($project, $item, $tab), 'words' => $words];
                }
            }
        }

        return $out;
    }

    /**
     * Sidebar badges, computed once per request: what's waiting on me, overdue
     * RFIs/submittals and missed required records.
     *
     * @return array<string, array{0: int, 1: string, 2: string}> key => [count, color, tooltip]
     */
    public static function badges(CdeProject $project, ?User $user): array
    {
        // Once per request (the sidebar asks for each item).
        $key = 'project-nav-badges:'.$project->id.':'.($user?->id ?? 0);
        if (request()->attributes->has($key)) {
            return request()->attributes->get($key);
        }

        $badges = [];

        try {
            if ($user) {
                $mine = app(HandOffTracker::class)->countsForUser($project, $user);
                if ($mine['total']) {
                    $badges['my-actions'] = [$mine['total'], $mine['overdue'] ? 'danger' : 'primary',
                        $mine['overdue'] ? "{$mine['overdue']} overdue" : 'Waiting on you'];
                }
            }

            $today = now()->toDateString();
            $overdue = Rfi::query()->where('cde_project_id', $project->id)
                ->whereIn('status', ['open', 'under_review'])->whereDate('due_date', '<', $today)->count()
                + Submittal::query()->where('cde_project_id', $project->id)
                    ->whereIn('status', ['pending', 'under_review'])->whereDate('due_date', '<', $today)->count();
            if ($overdue) {
                $badges['rfi'] = [$overdue, 'danger', 'Overdue'];
            }

            $missed = ProjectObligationItem::withoutGlobalScopes()->where('cde_project_id', $project->id)->where('status', 'missed')->count();
            if ($missed) {
                $badges['data-health'] = [$missed, 'warning', 'Required records missing'];
            }
        } catch (\Throwable $e) {
            report($e); // a badge must never break the page
        }

        request()->attributes->set($key, $badges);

        return $badges;
    }
}
