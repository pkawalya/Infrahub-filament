<?php

namespace App\Services;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectParty;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Project-level Responsibility Matrix.
 *
 * Maps each project party role (Client, Consultant, Supervisor, Main Contractor,
 * Subcontractor, Auditor, Other) to concrete project capabilities.
 * Auditors are strictly read-only everywhere on the project.
 *
 * CAPABILITIES is what a party may DO; SEES is which records it may open. A
 * party without a SEES permission still sees its own records of that kind (see
 * App\Services\ProjectVisibility).
 */
class ProjectResponsibilityMatrix
{
    public const CAPABILITIES = [
        'view' => 'View project & records',
        'create_record' => 'Create field & schedule records',
        'upload_document' => 'Upload CDE documents',
        'raise_rfi' => 'Raise RFIs',
        'answer_rfi' => 'Answer / close RFIs',
        'submit_submittal' => 'Submit submittals',
        'review_submittal' => 'Review / approve submittals',
        'approve_document' => 'Approve & publish documents',
        'report_ncr' => 'Report NCRs',
        'action_ncr' => 'Action / resolve NCRs',
        'verify_ncr' => 'Verify & close NCRs',
        'request_variation' => 'Request variations',
        'approve_variation' => 'Approve variations',
        'submit_claim' => 'Submit claim notices',
        'determine_claim' => 'Determine claims',
        'manage_stock' => 'Manage stock, purchasing & assets',
        'approve_procurement' => 'Approve requisitions & purchase orders',
        'manage_commercial' => 'Manage BOQ, contracts, tenders & finances',
        'approve_commercial' => 'Approve BOQs & expenses',
        'approve_site_logs' => 'Approve daily site logs',
        'revise_locked' => 'Create formal revisions (with reason)',
        'manage_standards' => 'Manage standards & responsibility matrix',
    ];

    /** Who can see what. */
    public const SEES = [
        'see_schedule' => 'Full schedule & milestones',
        'see_site' => 'All site, safety & quality records',
        'see_rfis' => 'All RFIs & submittals',
        'see_issued_documents' => 'Approved & published documents',
        'see_documents' => 'All documents, drafts included',
        'see_packages' => 'All subcontract packages',
        'see_contracts' => 'Contract sums, variations, claims & invoices',
        'see_boq' => 'BOQ & rates',
        'see_costs' => 'Costs: budget, expenses & quotations',
        'external_costs' => 'Costs, also for external people',
        'see_stock' => 'Stock & purchasing (your own staff only)',
    ];

    public const ALL = self::CAPABILITIES + self::SEES;

    /** What an auditor (governing body, funder) may be given on a project; everything else about them is fixed. */
    public const AUDITOR_SEES = ['see_schedule', 'see_site', 'see_rfis', 'see_issued_documents', 'see_documents', 'see_packages', 'see_contracts', 'see_boq', 'see_costs'];

    public const SEE_DEFAULTS = [
        'client' => ['see_schedule', 'see_issued_documents', 'see_contracts'],
        'consultant' => ['see_schedule', 'see_site', 'see_rfis', 'see_issued_documents', 'see_documents', 'see_packages', 'see_contracts', 'see_boq'],
        'supervisor' => ['see_schedule', 'see_site', 'see_rfis', 'see_issued_documents', 'see_documents'],
        'main_contractor' => ['see_schedule', 'see_site', 'see_rfis', 'see_issued_documents', 'see_documents', 'see_packages', 'see_contracts', 'see_boq', 'see_costs', 'see_stock'],
        'subcontractor' => [],
        'auditor' => ['see_schedule', 'see_site', 'see_rfis', 'see_issued_documents', 'see_documents'],
        'other' => [],
    ];

    public const DEFAULTS = [
        'client' => [
            'view' => true, 'create_record' => false, 'upload_document' => false,
            'raise_rfi' => true, 'answer_rfi' => false,
            'submit_submittal' => false, 'review_submittal' => true, 'approve_document' => true,
            'report_ncr' => false, 'action_ncr' => false, 'verify_ncr' => false,
            'request_variation' => false, 'approve_variation' => true,
            'submit_claim' => false, 'determine_claim' => true,
            'manage_stock' => false, 'approve_procurement' => false,
            'manage_commercial' => false, 'approve_commercial' => false, 'approve_site_logs' => false,
            'revise_locked' => true, 'manage_standards' => true,
        ],
        'consultant' => [
            'view' => true, 'create_record' => true, 'upload_document' => true,
            'raise_rfi' => true, 'answer_rfi' => true,
            'submit_submittal' => false, 'review_submittal' => true, 'approve_document' => true,
            'report_ncr' => true, 'action_ncr' => false, 'verify_ncr' => true,
            'request_variation' => true, 'approve_variation' => true,
            'submit_claim' => false, 'determine_claim' => true,
            'manage_stock' => false, 'approve_procurement' => false,
            'manage_commercial' => true, 'approve_commercial' => false, 'approve_site_logs' => true,
            'revise_locked' => true, 'manage_standards' => true,
        ],
        'supervisor' => [
            'view' => true, 'create_record' => true, 'upload_document' => true,
            'raise_rfi' => true, 'answer_rfi' => false,
            'submit_submittal' => false, 'review_submittal' => true, 'approve_document' => true,
            'report_ncr' => true, 'action_ncr' => false, 'verify_ncr' => true,
            'request_variation' => false, 'approve_variation' => false,
            'submit_claim' => false, 'determine_claim' => false,
            'manage_stock' => false, 'approve_procurement' => false,
            'manage_commercial' => false, 'approve_commercial' => false, 'approve_site_logs' => true,
            'revise_locked' => false, 'manage_standards' => false,
        ],
        'main_contractor' => [
            'view' => true, 'create_record' => true, 'upload_document' => true,
            'raise_rfi' => true, 'answer_rfi' => false,
            'submit_submittal' => true, 'review_submittal' => false, 'approve_document' => false,
            'report_ncr' => true, 'action_ncr' => true, 'verify_ncr' => false,
            'request_variation' => true, 'approve_variation' => false,
            'submit_claim' => true, 'determine_claim' => false,
            'manage_stock' => true, 'approve_procurement' => false,
            'manage_commercial' => true, 'approve_commercial' => false, 'approve_site_logs' => false,
            'revise_locked' => true, 'manage_standards' => false,
        ],
        'subcontractor' => [
            'view' => true, 'create_record' => true, 'upload_document' => true,
            'raise_rfi' => true, 'answer_rfi' => false,
            'submit_submittal' => true, 'review_submittal' => false, 'approve_document' => false,
            'report_ncr' => false, 'action_ncr' => true, 'verify_ncr' => false,
            'request_variation' => false, 'approve_variation' => false,
            'submit_claim' => false, 'determine_claim' => false,
            'manage_stock' => false, 'approve_procurement' => false,
            'manage_commercial' => false, 'approve_commercial' => false, 'approve_site_logs' => false,
            'revise_locked' => false, 'manage_standards' => false,
        ],
        'auditor' => [
            'view' => true, 'create_record' => false, 'upload_document' => false,
            'raise_rfi' => false, 'answer_rfi' => false,
            'submit_submittal' => false, 'review_submittal' => false, 'approve_document' => false,
            'report_ncr' => false, 'action_ncr' => false, 'verify_ncr' => false,
            'request_variation' => false, 'approve_variation' => false,
            'submit_claim' => false, 'determine_claim' => false,
            'manage_stock' => false, 'approve_procurement' => false,
            'manage_commercial' => false, 'approve_commercial' => false, 'approve_site_logs' => false,
            'revise_locked' => false, 'manage_standards' => false,
        ],
        'other' => [
            'view' => true, 'create_record' => false, 'upload_document' => false,
            'raise_rfi' => false, 'answer_rfi' => false,
            'submit_submittal' => false, 'review_submittal' => false, 'approve_document' => false,
            'report_ncr' => false, 'action_ncr' => false, 'verify_ncr' => false,
            'request_variation' => false, 'approve_variation' => false,
            'submit_claim' => false, 'determine_claim' => false,
            'manage_stock' => false, 'approve_procurement' => false,
            'manage_commercial' => false, 'approve_commercial' => false, 'approve_site_logs' => false,
            'revise_locked' => false, 'manage_standards' => false,
        ],
    ];

    /** Built-in answers for one party role. */
    public static function defaultsFor(string $role): array
    {
        $role = isset(self::DEFAULTS[$role]) ? $role : 'other';

        return self::DEFAULTS[$role] + array_map(fn ($cap) => in_array($cap, self::SEE_DEFAULTS[$role], true), array_combine(array_keys(self::SEES), array_keys(self::SEES)));
    }

    public function matrixForProject(CdeProject $project): array
    {
        // Built-in defaults ← company defaults (Setup → Workflows & responsibilities) ← this project.
        $company = $this->companyMatrix($project->company_id ? Company::withoutGlobalScopes()->find($project->company_id) : null);
        $custom = $project->standards['matrix'] ?? [];
        $matrix = [];

        foreach (array_keys(ProjectParty::ROLES) as $role) {
            if ($role === 'auditor') {
                // Strictly read-only regardless of overrides; a project may only
                // change what they see (a funder's right to the finances, say).
                $matrix['auditor'] = array_merge(
                    self::defaultsFor('auditor'),
                    array_map('boolval', array_intersect_key(is_array($custom['auditor'] ?? null) ? $custom['auditor'] : [], array_flip(self::AUDITOR_SEES)))
                );

                continue;
            }
            $matrix[$role] = array_merge(
                $company[$role],
                is_array($custom[$role] ?? null) ? $custom[$role] : []
            );
        }

        return $matrix;
    }

    /** The company's default matrix: built-in defaults with the admin's changes applied. */
    public function companyMatrix(?Company $company): array
    {
        $custom = $company?->settings['standards']['matrix'] ?? [];
        $matrix = [];

        foreach (array_keys(ProjectParty::ROLES) as $role) {
            $base = self::defaultsFor($role);
            $matrix[$role] = $role === 'auditor'
                ? $base
                : array_merge($base, array_map('boolval', is_array($custom[$role] ?? null) ? array_intersect_key($custom[$role], self::ALL) : []));
        }

        return $matrix;
    }

    public function userPartyRole(User $user, CdeProject $project): ?string
    {
        // One query: the membership row plus its party's role.
        $member = DB::table('cde_project_members as m')
            ->leftJoin('project_parties as p', 'p.id', '=', 'm.project_party_id')
            ->where('m.cde_project_id', $project->id)
            ->where('m.user_id', $user->id)
            ->first(['m.role', 'p.role as party_role']);

        if (! $member) {
            return null;
        }

        if ($member->party_role) {
            return $member->party_role;
        }

        // Nobody from outside has rights before their organisation is set.
        if ($member->role === ProjectVisibility::PENDING || $this->isExternal($user, $project)) {
            return null;
        }

        // A client-portal login is the client's, whatever role it was added with.
        if ($user->user_type === 'client') {
            return 'client';
        }

        return match ($member->role) {
            'viewer' => 'auditor',
            'client' => 'client',
            'engineer' => 'consultant',
            'supervisor' => 'supervisor',
            default => 'main_contractor',
        };
    }

    /** The person's access level in the project's company is "External". */
    public function isExternal(User $user, CdeProject $project): bool
    {
        if ((int) $user->company_id === (int) $project->company_id) {
            return $user->isExternal();
        }

        return DB::table('company_user')->where('company_id', $project->company_id)->where('user_id', $user->id)->value('user_type') === 'external';
    }

    /** Admin of the project's company; being one in another company counts for nothing here. */
    private function managesCompany(User $user, CdeProject $project): bool
    {
        if ((int) $user->company_id === (int) $project->company_id) {
            return $user->canManageCompany();
        }

        return DB::table('company_user')->where('company_id', $project->company_id)->where('user_id', $user->id)
            ->where('is_active', true)->value('user_type') === 'company_admin';
    }

    /** One of our own people who represents no organisation on the project. */
    private function isUnlinkedStaff(User $user, CdeProject $project): bool
    {
        return $user->user_type !== 'client' && ! $this->isExternal($user, $project) && ! DB::table('cde_project_members as m')
            ->join('project_parties as p', 'p.id', '=', 'm.project_party_id')
            ->where('m.cde_project_id', $project->id)->where('m.user_id', $user->id)->exists();
    }

    public function isAuditor(User $user, CdeProject $project): bool
    {
        return $this->userPartyRole($user, $project) === 'auditor';
    }

    /** @var \WeakMap<CdeProject, array<string, mixed>>|null */
    private static ?\WeakMap $memo = null;

    /**
     * can(), remembered for as long as this project object lives: one page request
     * in the UI, where the same check runs for every row and menu item. Use can()
     * where the answer must reflect changes made earlier in the same request.
     */
    public function allows(User $user, CdeProject $project, string $capability): bool
    {
        return $this->remember($project, 'can:'.$user->id.':'.$capability, fn () => $this->decide(
            $user, $project, $capability,
            fn () => $this->remember($project, 'role:'.$user->id, fn () => $this->userPartyRole($user, $project)),
            fn () => $this->remember($project, 'matrix', fn () => $this->matrixForProject($project)),
            fn () => $this->remember($project, 'groups:'.$user->id, fn () => $this->groupCapabilities($user, $project)),
        ));
    }

    private function remember(CdeProject $project, string $key, callable $fn): mixed
    {
        self::$memo ??= new \WeakMap;
        $seen = self::$memo[$project] ?? [];
        if (! array_key_exists($key, $seen)) {
            $seen[$key] = $fn();
            self::$memo[$project] = $seen;
        }

        return $seen[$key];
    }

    /** Forget remembered answers, after someone's party or the matrix changed. */
    public static function forget(): void
    {
        self::$memo = null;
        ProjectVisibility::forget();
    }

    public function can(User $user, CdeProject $project, string $capability): bool
    {
        return $this->decide($user, $project, $capability,
            fn () => $this->userPartyRole($user, $project),
            fn () => $this->matrixForProject($project),
            fn () => $this->groupCapabilities($user, $project));
    }

    /** The rule itself; role and matrix come in as callables so allows() can serve them from memory. */
    private function decide(User $user, CdeProject $project, string $capability, callable $role, callable $matrix, callable $groupCaps): bool
    {
        $partyRole = $role();
        $external = $this->isExternal($user, $project);
        $runsProject = $user->isSuperAdmin() || $this->managesCompany($user, $project)
            || (! $external && (int) $project->manager_id === (int) $user->id);

        // Even an admin explicitly assigned as an Auditor on a project is read-only there.
        if ($partyRole === 'auditor') {
            return $capability === 'view'
                || (isset(self::SEES[$capability]) && ($runsProject || ($matrix()['auditor'][$capability] ?? false)));
        }

        if ($runsProject) {
            return true;
        }

        if ($partyRole === null) {
            return false; // not on the project: nothing, groups included
        }

        if ($external) {
            // Stock is company-wide; the company's costs need their own switch.
            if ($capability === 'see_stock' || $capability === 'manage_stock') {
                return false;
            }
            if ($capability === 'see_costs' && ! ($matrix()[$partyRole]['external_costs'] ?? false)) {
                return false;
            }
        } elseif (isset(self::SEES[$capability]) && $partyRole !== 'client' && $this->isUnlinkedStaff($user, $project)) {
            return true; // our own staff see the whole project until they are placed in a party
        }

        if ($matrix()[$partyRole][$capability] ?? false) {
            return true;
        }

        // Project groups add permissions on top of the party's (never for auditors, above).
        return in_array($capability, $groupCaps(), true);
    }

    /** Does any project group the user belongs to grant this capability? */
    public function groupsGrant(User $user, CdeProject $project, string $capability): bool
    {
        return in_array($capability, $this->groupCapabilities($user, $project), true);
    }

    /** Every capability the user's project groups add (empty when they are not on the project). */
    public function groupCapabilities(User $user, CdeProject $project): array
    {
        $ids = \App\Models\ProjectGroup::idsFor($project->id, $user->id);

        return $ids ? \App\Models\ProjectGroup::withoutGlobalScopes()->whereIn('id', $ids)->pluck('capabilities')
            ->flatMap(fn ($caps) => is_array($caps) ? $caps : (json_decode((string) $caps, true) ?: []))
            ->unique()->values()->all() : [];
    }
}
