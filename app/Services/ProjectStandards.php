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
        ];
    }

    /** The company's standards (defaults filled in). */
    public function company(?Company $company): array
    {
        $saved = $company?->settings['standards'] ?? [];
        $merged = array_replace(self::defaults(), $saved);
        $merged['time_limits'] = array_replace(self::defaults()['time_limits'], $saved['time_limits'] ?? []);
        $merged['records_template'] = array_replace(self::defaults()['records_template'], $saved['records_template'] ?? []);

        return $merged;
    }

    public function saveCompany(Company $company, array $standards): void
    {
        $settings = $company->settings ?? [];
        $settings['standards'] = array_intersect_key($standards, self::defaults());
        $company->update(['settings' => $settings]);
    }

    /** Sections a project can set for itself ("Set for this project only"). */
    public const PROJECT_SECTIONS = ['contract', 'calendar', 'records', 'notifications'];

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

        if ($overrides('notifications')) {
            foreach (['role_labels', 'notify_missed', 'notify_project_manager'] as $key) {
                if (array_key_exists($key, $own)) {
                    $standards[$key] = $own[$key];
                }
            }
        }

        return $standards;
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
