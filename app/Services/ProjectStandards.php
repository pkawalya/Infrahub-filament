<?php

namespace App\Services;

use App\Models\CdeProject;
use App\Models\Company;
use App\Services\Obligations\RecordTypes;
use Carbon\CarbonInterface;

/**
 * Company-wide project standards (Setup → Project standards), with
 * per-project overrides for projects under a different contract:
 *
 *  - contract form + time limits (days) → default due dates for RFIs,
 *    submittals and NCRs; claim/determination limits for hand-off tracking
 *  - working days + public holidays → required daily records skip them
 *  - required-records template → what "Standard setup" adds
 *  - party role naming → plain or ISO 19650 terms
 *  - missed-record notifications
 *
 * Contract presets are TYPICAL values for each form; every project should
 * check them against its Particular Conditions / Contract Data.
 */
class ProjectStandards
{
    public const TIME_LIMITS = [
        'rfi_response' => ['label' => 'RFI response', 'hint' => 'Days to answer a request for information'],
        'submittal_review' => ['label' => 'Submittal / document review', 'hint' => 'FIDIC "Review Period"; NEC "period for reply"'],
        'ncr_closeout' => ['label' => 'NCR close-out', 'hint' => 'Days to close a non-conformance (corrective action)'],
        'claim_notice' => ['label' => 'Claim / compensation event notice', 'hint' => 'FIDIC 2017 Sub-Clause 20.2.1; NEC4 clause 61.3 (8 weeks)'],
        'determination' => ['label' => 'Engineer determination / PM reply', 'hint' => 'FIDIC 2017 Sub-Clause 3.7.3; NEC period for reply'],
        'payment_certification' => ['label' => 'Payment certification', 'hint' => 'FIDIC 2017 Sub-Clause 14.6.1; NEC4 clause 51.1'],
    ];

    public const CONTRACT_FORMS = [
        'custom' => ['label' => 'Own conditions / not set', 'limits' => ['rfi_response' => 7, 'submittal_review' => 14, 'ncr_closeout' => 14, 'claim_notice' => 28, 'determination' => 28, 'payment_certification' => 28]],
        'fidic_red_2017' => ['label' => 'FIDIC Red Book 2017 (Construction)', 'limits' => ['rfi_response' => 7, 'submittal_review' => 21, 'ncr_closeout' => 14, 'claim_notice' => 28, 'determination' => 42, 'payment_certification' => 28]],
        'fidic_yellow_2017' => ['label' => 'FIDIC Yellow Book 2017 (Plant & Design-Build)', 'limits' => ['rfi_response' => 7, 'submittal_review' => 21, 'ncr_closeout' => 14, 'claim_notice' => 28, 'determination' => 42, 'payment_certification' => 28]],
        'nec4_ecc' => ['label' => 'NEC4 Engineering & Construction Contract', 'limits' => ['rfi_response' => 14, 'submittal_review' => 14, 'ncr_closeout' => 14, 'claim_notice' => 56, 'determination' => 14, 'payment_certification' => 7]],
    ];

    public const ROLE_LABELS = [
        'plain' => [
            'client' => 'Client', 'consultant' => 'Consultant / Engineer', 'supervisor' => 'Supervisor',
            'main_contractor' => 'Main contractor', 'subcontractor' => 'Subcontractor', 'auditor' => 'Auditor', 'other' => 'Other',
        ],
        'iso19650' => [
            'client' => 'Appointing party (client)', 'consultant' => 'Lead appointed party (consultant)', 'supervisor' => 'Appointed party (supervision)',
            'main_contractor' => 'Lead appointed party (contractor)', 'subcontractor' => 'Appointed party', 'auditor' => 'Auditor (read-only)', 'other' => 'Other',
        ],
    ];

    /**
     * Who acts next on each kind of record, by stage. 'person' = the field
     * holding an explicitly assigned person (they take precedence);
     * 'originator' (as a role) = whoever raised the record. Defaults match
     * the original fixed rules, so nothing changes until an admin does.
     */
    public const ROUTES = [
        'rfi' => ['label' => 'RFIs', 'originator' => 'raised_by', 'stages' => [
            'respond' => ['label' => 'Awaiting a response', 'statuses' => ['open', 'under_review'], 'person' => 'assigned_to', 'default' => 'consultant'],
            'originator' => ['label' => 'Draft, or answered and awaiting close-out', 'statuses' => ['draft', 'answered'], 'person' => null, 'default' => 'originator'],
        ]],
        'submittal' => ['label' => 'Submittals', 'originator' => 'submitted_by', 'stages' => [
            'review' => ['label' => 'In review', 'statuses' => ['pending', 'under_review'], 'person' => 'reviewer_id', 'default' => 'consultant'],
            'returned' => ['label' => 'Returned (revise & resubmit / rejected)', 'statuses' => ['revise_resubmit', 'rejected'], 'person' => null, 'default' => 'originator'],
        ]],
        'ncr' => ['label' => 'Non-conformance reports (NCRs)', 'originator' => 'reported_by', 'stages' => [
            'corrective_action' => ['label' => 'Corrective action', 'statuses' => ['open', 'investigating', 'corrective_action'], 'person' => 'assigned_to', 'default' => 'main_contractor'],
            'verification' => ['label' => 'Verification & close-out', 'statuses' => ['verified'], 'person' => 'verified_by', 'default' => 'supervisor'],
        ]],
        'change_order' => ['label' => 'Variations / change orders', 'originator' => 'requested_by', 'stages' => [
            'preparation' => ['label' => 'Being prepared', 'statuses' => ['draft'], 'person' => null, 'default' => 'originator'],
            'evaluation' => ['label' => 'Evaluation & approval', 'statuses' => ['submitted', 'under_review'], 'person' => null, 'default' => 'consultant'],
        ]],
        'claim' => ['label' => 'Claims / compensation events', 'originator' => 'submitted_by', 'stages' => [
            'preparation' => ['label' => 'Notice being prepared', 'statuses' => ['draft'], 'person' => null, 'default' => 'originator'],
            'determination' => ['label' => 'Determination', 'statuses' => ['submitted', 'under_review'], 'person' => null, 'default' => 'consultant'],
        ]],
    ];

    /**
     * Who receives documents issued for each purpose (party roles), and the
     * days allowed to reply (null = the contract's review period, where a
     * reply is expected).
     */
    public const DISTRIBUTION_DEFAULTS = [
        'for_review' => ['roles' => ['consultant', 'client'], 'days' => null],
        'for_approval' => ['roles' => ['client', 'consultant'], 'days' => null],
        'for_information' => ['roles' => ['client', 'consultant', 'supervisor'], 'days' => null],
        'for_construction' => ['roles' => ['main_contractor', 'subcontractor', 'supervisor'], 'days' => null],
        'as_requested' => ['roles' => [], 'days' => null],
    ];

    /** Document statuses that can send documents out automatically. */
    public const DISTRIBUTION_TRIGGER_STATUSES = ['under_review' => 'Under review', 'approved' => 'Approved', 'published' => 'Published'];

    /** Choices for "who acts next": a party role, or the originator's own party. */
    public static function routeChoices(Company|CdeProject|null $scope = null): array
    {
        $roles = $scope ? app(self::class)->roleOptions($scope) : self::ROLE_LABELS['plain'];
        unset($roles['auditor'], $roles['other']); // auditors are read-only; "other" is not a reviewer

        return ['originator' => "Originator's own party"] + $roles;
    }

    /** Route choices on a project: party roles, the originator, and the project's groups ('group:{id}'). */
    public static function projectRouteChoices(CdeProject $project): array
    {
        $groups = \App\Models\ProjectGroup::withoutGlobalScopes()->where('cde_project_id', $project->id)->orderBy('name')
            ->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => ["group:{$id}" => "Group: {$name}"])->all();

        return self::routeChoices($project) + $groups;
    }

    /** Party role (or 'originator') responsible for a record type in a given status; null = nobody's turn. */
    public function routeRole(?CdeProject $project, string $type, string $status): ?string
    {
        $routes = $project ? $this->forProject($project)['routes'] : self::defaults()['routes'];

        foreach (self::ROUTES[$type]['stages'] ?? [] as $key => $stage) {
            if (in_array($status, $stage['statuses'], true)) {
                return $routes[$type][$key] ?? $stage['default'];
            }
        }

        return null;
    }

    public static function defaults(): array
    {
        return [
            'contract_form' => 'custom',
            'time_limits' => self::CONTRACT_FORMS['custom']['limits'],
            'working_days' => [1, 2, 3, 4, 5, 6],
            'holidays' => [],
            'role_labels' => 'plain',
            'notify_missed' => true,
            'notify_project_manager' => true,
            'records_template' => collect(RecordTypes::TYPES)->map(fn ($t) => [
                'enabled' => true, 'frequency' => $t['frequency'], 'grace_days' => $t['frequency'] === 'daily' ? 1 : 3,
            ])->all(),
            'routes' => collect(self::ROUTES)->map(fn ($r) => collect($r['stages'])->map(fn ($st) => $st['default'])->all())->all(),
            'matrix' => [], // company defaults for the responsibility matrix (empty = built-in defaults)
            'distribution' => self::DISTRIBUTION_DEFAULTS,
            'distribution_triggers' => [], // e.g. ['published' => 'for_construction'] — off until an admin sets one
        ];
    }

    /** The company's standards (defaults filled in). */
    public function company(?Company $company): array
    {
        $saved = $company?->settings['standards'] ?? [];
        $merged = array_replace(self::defaults(), $saved);
        $merged['time_limits'] = array_replace(self::defaults()['time_limits'], $saved['time_limits'] ?? []);
        $merged['records_template'] = array_replace(self::defaults()['records_template'], $saved['records_template'] ?? []);
        $merged['routes'] = array_replace_recursive(self::defaults()['routes'], $saved['routes'] ?? []);
        $merged['distribution'] = self::distributionRules($saved['distribution'] ?? []);
        $merged['distribution_triggers'] = self::distributionTriggers($saved['distribution_triggers'] ?? []);

        return $merged;
    }

    public function saveCompany(Company $company, array $standards): void
    {
        $settings = $company->settings ?? [];
        // Merge so pages that edit only some keys (standards vs. workflows) don't wipe the others.
        $settings['standards'] = array_intersect_key(array_replace($settings['standards'] ?? [], $standards), self::defaults());
        $company->update(['settings' => $settings]);
    }

    /** Sections a project can set for itself ("Set for this project only"). */
    public const PROJECT_SECTIONS = ['contract', 'calendar', 'records', 'routes', 'notifications', 'distribution'];

    /**
     * Company standards with this project's own settings applied, section by
     * section. Site-specific non-working days are always ADDED to the
     * company's public holidays.
     */
    public function forProject(CdeProject $project): array
    {
        $standards = $this->company(Company::find($project->company_id));
        $own = $project->standards ?? [];
        // "Set for this project only" (own_*); follow_* = false is the older spelling.
        $overrides = fn (string $section) => ! empty($own["own_{$section}"]) || ($own["follow_{$section}"] ?? true) === false;

        if ($overrides('contract')) {
            $form = $own['contract_form'] ?? $standards['contract_form'];
            $standards['contract_form'] = $form;
            $standards['time_limits'] = array_replace(
                self::CONTRACT_FORMS[$form]['limits'] ?? $standards['time_limits'],
                array_map('intval', array_filter($own['time_limits'] ?? [], fn ($v) => $v !== null && $v !== ''))
            );
        }

        if ($overrides('calendar') && ! empty($own['working_days'])) {
            $standards['working_days'] = array_map('intval', $own['working_days']);
        }
        $standards['holidays'] = [...$standards['holidays'], ...array_values($own['extra_holidays'] ?? [])];

        if ($overrides('records') && ! empty($own['records_template'])) {
            $standards['records_template'] = array_replace($standards['records_template'], self::templateMap($own['records_template']));
        }

        if ($overrides('routes') && ! empty($own['routes'])) {
            $standards['routes'] = array_replace_recursive($standards['routes'], $own['routes']);
        }

        if ($overrides('distribution')) {
            if (! empty($own['distribution'])) {
                $standards['distribution'] = self::distributionRules($own['distribution'], $standards['distribution']);
            }
            if (array_key_exists('distribution_triggers', $own)) {
                $standards['distribution_triggers'] = self::distributionTriggers($own['distribution_triggers'] ?? []);
            }
        }

        if ($overrides('notifications')) {
            foreach (['role_labels', 'notify_missed', 'notify_project_manager'] as $key) {
                if (array_key_exists($key, $own)) {
                    $standards[$key] = $own[$key];
                }
            }
        }

        return $standards;
    }

    /** Distribution rules, cleaned: known purposes, known roles (never auditors), whole days. */
    public static function distributionRules(array $rules, ?array $base = null): array
    {
        $base ??= self::DISTRIBUTION_DEFAULTS;
        $roles = array_diff(array_keys(self::ROLE_LABELS['plain']), ['auditor']);

        return collect($base)->map(function ($rule, $purpose) use ($rules, $roles) {
            $own = $rules[$purpose] ?? null;
            if (! is_array($own)) {
                return $rule;
            }

            return [
                'roles' => array_key_exists('roles', $own) ? array_values(array_intersect((array) $own['roles'], $roles)) : $rule['roles'],
                'days' => array_key_exists('days', $own) ? (($own['days'] === null || $own['days'] === '') ? null : max(0, (int) $own['days'])) : $rule['days'],
            ];
        })->all();
    }

    /** status => purpose, only known statuses and purposes. */
    public static function distributionTriggers(array $triggers): array
    {
        return collect($triggers)
            ->filter(fn ($purpose, $status) => isset(self::DISTRIBUTION_TRIGGER_STATUSES[$status]) && isset(self::DISTRIBUTION_DEFAULTS[$purpose]))
            ->all();
    }

    /** Records template as {type: rule}, from either that shape or a form list of rows. */
    public static function templateMap(array $template): array
    {
        // Form rows (repeaters key them by random ids) carry a 'type'; the stored map doesn't.
        $first = reset($template);
        if (! is_array($first) || ! array_key_exists('type', $first)) {
            return $template;
        }

        return collect($template)->filter(fn ($row) => ! empty($row['type']))
            ->mapWithKeys(fn ($row) => [$row['type'] => [
                'enabled' => (bool) ($row['enabled'] ?? false),
                'frequency' => $row['frequency'] ?? 'daily',
                'grace_days' => (int) ($row['grace_days'] ?? 1),
            ]])->all();
    }

    /** Tidy a project's standards from the form before saving. */
    public static function normalizeProject(?array $own): ?array
    {
        if (! $own) {
            return $own;
        }
        if (isset($own['records_template'])) {
            $own['records_template'] = self::templateMap($own['records_template']);
        }
        if (isset($own['extra_holidays'])) {
            $own['extra_holidays'] = array_values(array_filter($own['extra_holidays'], fn ($h) => ! empty($h['date'])));
        }
        if (isset($own['working_days'])) {
            $own['working_days'] = array_values(array_map('intval', $own['working_days']));
        }
        if (isset($own['time_limits'])) {
            $own['time_limits'] = array_map(fn ($v) => ($v === null || $v === '') ? null : (int) $v, $own['time_limits']);
        }
        if (isset($own['distribution']) && is_array($own['distribution'])) {
            $own['distribution'] = self::distributionRules($own['distribution']);
        }
        if (isset($own['distribution_triggers']) && is_array($own['distribution_triggers'])) {
            $own['distribution_triggers'] = self::distributionTriggers(array_filter($own['distribution_triggers']));
        }
        if (isset($own['routes'])) {
            $valid = array_keys(self::routeChoices());
            $own['routes'] = collect(self::ROUTES)->map(fn ($r, $type) => collect($r['stages'])
                ->map(fn ($st, $key) => $own['routes'][$type][$key] ?? null)
                ->filter(fn ($v) => in_array($v, $valid, true) || preg_match('/^group:\d+$/', (string) $v))->all())->filter()->all();
        }

        return $own;
    }

    /** Records template as form rows (for repeaters). */
    public static function templateRows(array $template): array
    {
        return collect(self::templateMap($template))
            ->only(array_keys(RecordTypes::options()))
            ->map(fn ($rule, $key) => ['type' => $key] + $rule)->values()->all();
    }

    public function timeLimit(CdeProject $project, string $key): int
    {
        return (int) ($this->forProject($project)['time_limits'][$key] ?? self::CONTRACT_FORMS['custom']['limits'][$key] ?? 7);
    }

    /** Public holiday name for a date, or null. */
    public function holidayName(array $standards, CarbonInterface $date): ?string
    {
        foreach ($standards['holidays'] ?? [] as $holiday) {
            if (($holiday['date'] ?? null) === $date->toDateString()) {
                return $holiday['name'] ?: 'Public holiday';
            }
        }

        return null;
    }

    /** Role label using the company's naming, or a project's own (pass the project). */
    public function roleLabel(string $role, Company|CdeProject|null $scope): string
    {
        return $this->roleOptions($scope)[$role] ?? self::ROLE_LABELS['plain'][$role] ?? $role;
    }

    public function roleOptions(Company|CdeProject|null $scope): array
    {
        $style = $scope instanceof CdeProject
            ? ($this->forProject($scope)['role_labels'] ?? 'plain')
            : ($this->company($scope)['role_labels'] ?? 'plain');

        return self::ROLE_LABELS[$style] ?? self::ROLE_LABELS['plain'];
    }
}
