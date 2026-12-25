<?php

namespace App\Support;

use App\Filament\App\Resources\CdeProjectResource;
use App\Models\CdeProject;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * The one place that knows where a record lives in the App panel, so
 * notifications, emails and cross-links between modules always open the
 * right page.
 *
 * Before this, links were hand-built as "/app/{name}/{id}": raw ids break
 * for models with hashed route keys, and many records (RFIs, NCRs,
 * contracts, requisitions…) have no standalone page at all — they live
 * inside a project's module. Every such link led to an error page.
 *
 * Order: the record's own Filament page → its project's module page → the
 * project → the dashboard.
 */
class RecordUrl
{
    /** Records without their own page, by the project module that shows them. */
    protected const MODULE_PAGES = [
        \App\Models\Rfi::class => 'module-rfi-submittals',
        \App\Models\Submittal::class => 'module-rfi-submittals',
        \App\Models\CdeDocument::class => 'module-cde',
        \App\Models\DocumentSubmission::class => 'module-cde',
        \App\Models\Transmittal::class => 'module-cde',
        \App\Models\Ncr::class => 'module-sheq',
        \App\Models\SafetyInspection::class => 'module-sheq',
        \App\Models\SocialRecord::class => 'module-sheq',
        \App\Models\SnagItem::class => 'module-sheq',
        \App\Models\Contract::class => 'module-cost-contracts',
        \App\Models\MaterialRequisition::class => 'module-inventory',
        \App\Models\PurchaseOrder::class => 'module-inventory',
        \App\Models\GoodsReceivedNote::class => 'module-inventory',
        \App\Models\DeliveryNote::class => 'module-inventory',
        \App\Models\Boq::class => 'module-boq-management',
        \App\Models\Expense::class => 'module-financials',
    ];

    /** Records whose own page is a company page: external people get the project page instead. */
    protected const PROJECT_PAGES = [
        \App\Models\Invoice::class => 'module-financials',
        \App\Models\Quotation::class => 'module-financials',
        \App\Models\ChangeOrder::class => 'module-cost-contracts',
        \App\Models\Claim::class => 'module-cost-contracts',
        \App\Models\Task::class => 'module-task-workflow',
        \App\Models\WorkOrder::class => 'module-task-workflow',
        \App\Models\SafetyIncident::class => 'module-sheq',
        \App\Models\DailySiteDiary::class => 'module-field-management',
    ];

    public static function for(?Model $record, ?string $tab = null): string
    {
        if (! $record) {
            return static::dashboard();
        }

        try {
            // RFIs and submittals have their own record page inside the project.
            if ($record instanceof \App\Models\SubmittalReview) {
                $record = $record->submittal;
            }
            if (($record instanceof \App\Models\Rfi || $record instanceof \App\Models\Submittal) && $record->cde_project_id) {
                return static::rfiSubmittal($record);
            }

            if (! Tenancy::currentUser()?->isExternal() && $url = static::resourceUrl($record)) {
                return $url;
            }

            if ($project = static::projectOf($record)) {
                $page = static::MODULE_PAGES[$record::class] ?? static::PROJECT_PAGES[$record::class] ?? null;

                return static::module($project, $page, $tab);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return static::dashboard();
    }

    /** A project's module page (or the project itself when no module is given). */
    public static function module(CdeProject|int $project, ?string $page, ?string $tab = null): string
    {
        $project = $project instanceof CdeProject ? $project : CdeProject::withoutGlobalScopes()->find($project);

        if (! $project) {
            return static::dashboard();
        }

        $pages = CdeProjectResource::getPages();
        $name = ($page && isset($pages[$page])) ? $page : 'view';
        $url = CdeProjectResource::getUrl($name, ['record' => $project], panel: 'app');

        return $tab ? $url.'?'.http_build_query(['tab' => $tab]) : $url;
    }

    /** The record page of an RFI or submittal. */
    public static function rfiSubmittal(\App\Models\Rfi|\App\Models\Submittal $record): string
    {
        return CdeProjectResource::getUrl('rfi-submittal-record', [
            'record' => CdeProject::withoutGlobalScopes()->find($record->cde_project_id),
            'type' => $record instanceof \App\Models\Rfi ? 'rfi' : 'submittal',
            'item' => $record->getKey(),
        ], panel: 'app');
    }

    public static function dashboard(): string
    {
        return url('/app');
    }

    protected static function resourceUrl(Model $record): ?string
    {
        $resource = Filament::getPanel('app')->getModelResource($record);

        if (! $resource) {
            return null;
        }

        $pages = $resource::getPages();
        foreach (['view', 'edit'] as $page) {
            if (isset($pages[$page])) {
                return $resource::getUrl($page, ['record' => $record], panel: 'app');
            }
        }

        return null;
    }

    protected static function projectOf(Model $record): ?CdeProject
    {
        if ($record instanceof CdeProject) {
            return $record;
        }

        $projectId = $record->getAttribute('cde_project_id');

        return $projectId ? CdeProject::withoutGlobalScopes()->find($projectId) : null;
    }
}
