<?php

namespace App\Filament\App\Support;

use App\Filament\App\Resources\CdeProjectResource;
use App\Models\CdeProject;
use App\Support\RecordUrl;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\Collection;

/**
 * Ctrl+K / ⌘K "jump to": the top search finds
 *  1. places — every project module and every tab inside it ("GRN",
 *     "purchase orders", "NCR"), plus company pages (Setup, Admin…);
 *  2. records by reference number or title (RFI-012, PO-3, DWG-101…),
 *     only in projects the user can open;
 *  3. then the usual Filament resource results.
 */
class JumpToSearchProvider implements GlobalSearchProvider
{
    /** Searchable records: model => [reference column, title column, label]. */
    public const RECORDS = [
        \App\Models\Rfi::class => ['rfi_number', 'subject', 'RFI'],
        \App\Models\Submittal::class => ['submittal_number', 'title', 'Submittal'],
        \App\Models\Ncr::class => ['ncr_number', 'title', 'NCR'],
        \App\Models\CdeDocument::class => ['document_number', 'title', 'Document'],
        \App\Models\Transmittal::class => ['transmittal_number', 'subject', 'Transmittal'],
        \App\Models\ChangeOrder::class => ['co_number', 'title', 'Variation'],
        \App\Models\Claim::class => ['claim_number', 'title', 'Claim'],
        \App\Models\PurchaseOrder::class => ['po_number', null, 'Purchase order'],
        \App\Models\GoodsReceivedNote::class => ['grn_number', null, 'GRN'],
        \App\Models\MaterialRequisition::class => ['requisition_number', null, 'Requisition'],
    ];

    /** Tabs that list each record type, so a record link opens the right tab. */
    protected const RECORD_TABS = [
        \App\Models\Rfi::class => 'rfis', \App\Models\Submittal::class => 'submittals', \App\Models\Ncr::class => 'ncrs',
        \App\Models\Transmittal::class => 'distribution', \App\Models\PurchaseOrder::class => 'purchase_orders',
        \App\Models\GoodsReceivedNote::class => 'grn', \App\Models\MaterialRequisition::class => 'requisitions',
    ];

    /** The menu item each record type is listed under (who may open it decides who can find it). */
    protected const RECORD_PAGES = [
        \App\Models\Rfi::class => 'rfi', \App\Models\Submittal::class => 'rfi', \App\Models\Ncr::class => 'sheq',
        \App\Models\ChangeOrder::class => 'contracts', \App\Models\Claim::class => 'contracts',
        \App\Models\PurchaseOrder::class => 'inventory', \App\Models\GoodsReceivedNote::class => 'inventory', \App\Models\MaterialRequisition::class => 'inventory',
    ];

    protected bool $projectResolved = false;

    protected ?CdeProject $project = null;

    public function getResults(string $query): ?GlobalSearchResults
    {
        $query = trim($query);
        // Company records (clients, assets, users…) are not for external people.
        $builder = (auth()->user()?->isExternal() ? null : (new DefaultGlobalSearchProvider)->getResults($query)) ?? GlobalSearchResults::make();

        if (mb_strlen($query) < 2) {
            return $builder;
        }

        $categories = $builder->getCategories()->all();
        $extra = [];

        try {
            if (($places = $this->places($query))->isNotEmpty()) {
                $extra['Go to'] = $places;
            }
            if (($records = $this->records($query))->isNotEmpty()) {
                $extra['Records'] = $records;
            }
        } catch (\Throwable $e) {
            report($e); // search must never error out
        }

        // Places and records first, then the usual resource results.
        $merged = GlobalSearchResults::make();
        foreach ($extra + $categories as $name => $results) {
            $merged->category($name, $results);
        }

        return $merged;
    }

    /** Modules, tabs and company pages whose name or keywords match. */
    public function places(string $query): Collection
    {
        $terms = preg_split('/\s+/', mb_strtolower($query));
        $found = collect();

        $projects = $this->currentProject() ? collect([$this->currentProject()]) : $this->recentProjects();
        foreach ($projects as $project) {
            foreach (ProjectNavigation::destinations($project, auth()->user()) as $d) {
                $score = $this->score($terms, $d['label'], $d['words'].' '.$d['where']);
                if ($score) {
                    $where = $d['where'].($projects->count() > 1 || ! $this->currentProject() ? ' · '.$project->name : '');
                    $found->push([$score, new GlobalSearchResult($d['label'], $d['url'], ['In' => $where])]);
                }
            }
        }

        foreach ($this->companyPages() as [$label, $group, $url]) {
            if ($score = $this->score($terms, $label, $group)) {
                $found->push([$score - 1, new GlobalSearchResult($label, $url, ['In' => $group ?: 'Company'])]);
            }
        }

        return $found->sortByDesc(fn ($f) => $f[0])->take(8)->map(fn ($f) => $f[1])->values();
    }

    /** Records by reference number or title, only in projects the user can open. */
    public function records(string $query): Collection
    {
        $current = $this->currentProject();
        $projects = $current ? new \Illuminate\Database\Eloquent\Collection([$current]) : CdeProjectResource::getEloquentQuery()->get();
        if ($projects->isEmpty()) {
            return collect();
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query).'%';
        $out = collect();

        foreach (self::RECORDS as $model => [$ref, $title, $label]) {
            // Only on projects where they may open the page that lists this kind of record.
            $openIds = $projects->filter(fn (CdeProject $p) => ProjectNavigation::canOpen($p, auth()->user(), self::RECORD_PAGES[$model] ?? null))->modelKeys();
            if ($openIds === []) {
                continue;
            }

            $rows = $model::query()
                ->whereIn('cde_project_id', $openIds)
                ->where(fn ($q) => $q->where($ref, 'like', $like)->when($title, fn ($q) => $q->orWhere($title, 'like', $like)))
                ->latest('id')->limit(4)->get();

            foreach ($rows as $row) {
                $name = trim(($row->{$ref} ?: '#'.$row->getKey()).($title && $row->{$title} ? ' — '.$row->{$title} : ''));
                $out->push(new GlobalSearchResult(\Illuminate\Support\Str::limit($name, 80), RecordUrl::for($row, self::RECORD_TABS[$model] ?? null), ['Type' => $label]));
            }
        }

        return $out->take(10)->values();
    }

    /** 3 = name starts with the query, 2 = name contains it, 1 = keywords match; 0 = no match. */
    protected function score(array $terms, string $label, string $words): int
    {
        $label = mb_strtolower($label);
        $haystack = $label.' '.mb_strtolower($words);

        foreach ($terms as $term) {
            if (! str_contains($haystack, $term)) {
                return 0;
            }
        }

        $phrase = implode(' ', $terms);

        return str_starts_with($label, $phrase) ? 3 : (str_contains($label, $phrase) ? 2 : 1);
    }

    /** The project being viewed (search runs in a Livewire request, so read the page URL). */
    protected function currentProject(): ?CdeProject
    {
        if ($this->projectResolved) {
            return $this->project;
        }
        $this->projectResolved = true;
        $project = null;

        $path = parse_url((string) request()->header('Referer'), PHP_URL_PATH) ?: request()->path();
        if (preg_match('#/cde-projects/([^/?]+)#', $path, $m) && $m[1] !== 'create') {
            $id = ctype_digit($m[1]) ? (int) $m[1] : CdeProject::decodeHashId($m[1]);
            $project = $id ? CdeProjectResource::getEloquentQuery()->whereKey($id)->first() : null;
        }

        return $this->project = $project;
    }

    protected function recentProjects(): Collection
    {
        return CdeProjectResource::getEloquentQuery()->latest('cde_projects.updated_at')->limit(3)->get();
    }

    /** Company-level menu entries: [label, group, url]. */
    protected function companyPages(): array
    {
        if (auth()->user()?->isExternal()) {
            return [];
        }

        $pages = [];
        foreach (Filament::getNavigation() as $group) {
            $items = $group instanceof NavigationGroup ? $group->getItems() : [$group];
            foreach ($items as $item) {
                if ($item instanceof NavigationItem && $item->isVisible() && $item->getUrl()) {
                    $pages[] = [(string) $item->getLabel(), $group instanceof NavigationGroup ? (string) $group->getLabel() : '', $item->getUrl()];
                }
            }
        }

        return $pages;
    }
}
