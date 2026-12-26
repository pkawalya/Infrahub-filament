<?php

namespace App\Services\Ai;

use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Support\ProjectNavigation;
use App\Models\Boq;
use App\Models\BoqItem;
use App\Models\CdeDocument;
use App\Models\CdeDocumentPage;
use App\Models\CdeProject;
use App\Models\Contract;
use App\Models\DailySiteDiary;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Milestone;
use App\Models\Ncr;
use App\Models\Rfi;
use App\Models\SafetyIncident;
use App\Models\SafetyInspection;
use App\Models\SnagItem;
use App\Models\Submittal;
use App\Models\Task;
use App\Models\Tender;
use App\Models\User;
use App\Services\Documents\DocumentSearch;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Support\Collection;

/**
 * What the assistant can look up for the signed-in person: read only, and never more than
 * they could open themselves (their projects, and on each the pages their role shows).
 */
class AssistantTools
{
    private const ROWS = 40;

    private const READ_CHARS = 24000;

    /** kind => [model, project page, columns, date column, statuses that count as finished] */
    private const RECORDS = [
        'task' => [Task::class, 'schedule', ['title', 'status', 'priority', 'start_date', 'due_date', 'progress_percent', 'is_milestone'], 'due_date', ['done', 'cancelled']],
        'milestone' => [Milestone::class, 'schedule', ['name', 'status', 'target_date', 'actual_date'], 'target_date', ['completed', 'cancelled']],
        'rfi' => [Rfi::class, 'rfi', ['rfi_number', 'subject', 'question', 'answer', 'status', 'priority', 'due_date', 'cost_impact', 'schedule_impact'], 'due_date', ['answered', 'closed', 'void']],
        'submittal' => [Submittal::class, 'rfi', ['submittal_number', 'title', 'type', 'status', 'due_date', 'review_code', 'review_comments'], 'due_date', ['approved', 'approved_as_noted', 'rejected', 'closed']],
        'ncr' => [Ncr::class, 'sheq', ['ncr_number', 'title', 'severity', 'status', 'due_date', 'root_cause', 'corrective_action'], 'due_date', ['closed', 'verified']],
        'incident' => [SafetyIncident::class, 'sheq', ['incident_number', 'title', 'type', 'severity', 'status', 'incident_date', 'location', 'corrective_action'], null, ['closed', 'resolved']],
        'inspection' => [SafetyInspection::class, 'sheq', ['inspection_number', 'title', 'type', 'status', 'scheduled_date', 'score', 'findings'], 'scheduled_date', ['completed', 'closed', 'cancelled']],
        'snag' => [SnagItem::class, 'sheq', ['snag_number', 'title', 'severity', 'status', 'location', 'due_date'], 'due_date', ['resolved', 'closed', 'verified']],
        'site_diary' => [DailySiteDiary::class, 'field', ['diary_date', 'weather', 'workers_on_site', 'work_performed', 'delays', 'safety_observations'], null, []],
    ];

    private Collection $projects;

    public function __construct(private User $user)
    {
        $this->projects = CdeProjectResource::getEloquentQuery()->orderBy('name')->get()->keyBy('id');
    }

    public function mayReadDocuments(): bool
    {
        return (bool) $this->user->company?->ai_reads_documents;
    }

    /** @return list<array> function declarations */
    public function declarations(): array
    {
        $project = ['project_id' => ['type' => 'integer', 'description' => 'Project id from list_projects. Leave out for all projects.']];
        $tool = fn (string $name, string $description, array $properties, array $required = []) => ['name' => $name, 'description' => $description,
            'parameters' => ['type' => 'object', 'properties' => $properties ?: (object) []] + ($required ? ['required' => $required] : [])];

        return array_values(array_filter([
            $tool('list_projects', 'All projects the person can open, with ids, status, dates and budget where they may see it.', []),
            $tool('project_overview', 'Counts for one project: tasks, milestones, documents, RFIs, submittals, NCRs, incidents, snags, and money where allowed.', $project, ['project_id']),
            $tool('list_records', 'List records, soonest or newest first, with the total number that match.', [
                'kind' => ['type' => 'string', 'enum' => array_keys(self::RECORDS)],
                'open_only' => ['type' => 'boolean', 'description' => 'Leave out finished ones'],
                'overdue_only' => ['type' => 'boolean', 'description' => 'Only unfinished ones past their date'],
                'assigned_to_me' => ['type' => 'boolean', 'description' => 'Only those assigned to the person asking'],
                'text' => ['type' => 'string', 'description' => 'Only those whose title contains this'],
            ] + $project, ['kind']),
            $tool('find_documents', $this->mayReadDocuments()
                ? 'Search titles, numbers and the full text of documents. Use a few key words, not a sentence. Gives the best page and an excerpt.'
                : 'Search documents by title, number or description. Their contents are not available to you.',
                ['words' => ['type' => 'string']] + $project, ['words']),
            $this->mayReadDocuments() ? $tool('read_document', 'Read the text of a document from a page on. Use before answering about what a document says.',
                ['document_id' => ['type' => 'integer'], 'from_page' => ['type' => 'integer']], ['document_id']) : null,
            $tool('contracts_and_quantities', 'Contracts and bill of quantities items of one project.', $project + ['text' => ['type' => 'string', 'description' => 'Only BOQ items whose description contains this']], ['project_id']),
            $this->seesTenders() ? $tool('list_tenders', 'The company\'s tenders with status, deadline and value.', []) : null,
        ]));
    }

    public function call(string $name, array $args): array
    {
        try {
            return match ($name) {
                'list_projects' => ['projects' => $this->projects->map($this->projectRow(...))->values()->all()],
                'project_overview' => $this->overview($this->project($args)),
                'list_records' => $this->records($args),
                'find_documents' => $this->findDocuments((string) ($args['words'] ?? ''), $args),
                'read_document' => $this->readDocument((int) ($args['document_id'] ?? 0), max(1, (int) ($args['from_page'] ?? 1))),
                'contracts_and_quantities' => $this->commercial($this->project($args), (string) ($args['text'] ?? '')),
                'list_tenders' => $this->seesTenders() ? ['tenders' => Tender::where('company_id', $this->user->company_id)->latest()->limit(self::ROWS)
                    ->get(['reference', 'title', 'client_name', 'status', 'submission_deadline', 'estimated_value', 'bid_amount', 'win_probability'])->toArray()] : self::no(),
                default => ['error' => 'No such tool.'],
            };
        } catch (\DomainException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    private static function no(): array
    {
        return ['error' => 'The person asking is not allowed to see this.'];
    }

    private function seesTenders(): bool
    {
        return ! $this->user->isExternal() && $this->user->can('viewAny', Tender::class);
    }

    private function sees(CdeProject $project, string $permission): bool
    {
        return app(ProjectResponsibilityMatrix::class)->allows($this->user, $project, $permission);
    }

    private function project(array $args): CdeProject
    {
        return $this->projects->get((int) ($args['project_id'] ?? 0)) ?? throw new \DomainException('No such project for this person. Use an id from list_projects.');
    }

    /** Ids of the projects where the person can open this page; one project when asked for one. */
    private function projectsWith(string $page, array $args = []): array
    {
        $projects = empty($args['project_id']) ? $this->projects : collect([$this->project($args)]);

        return $projects->filter(fn ($project) => ProjectNavigation::canOpen($project, $this->user, $page))->pluck('id')->all();
    }

    private function projectRow(CdeProject $project): array
    {
        return ['id' => $project->id, 'name' => $project->name, 'code' => $project->code, 'status' => $project->status,
            'start' => $project->start_date?->toDateString(), 'end' => $project->end_date?->toDateString()]
            + ($this->sees($project, 'see_costs') ? ['budget' => (float) $project->budget, 'currency' => $project->currency] : []);
    }

    private function query(string $kind, array $args = [])
    {
        [$model, $page] = self::RECORDS[$kind];
        $ids = $this->projectsWith($page, $args);
        // The company's own records without a project are for its administrators here.
        $query = $model::query()->whereIn('cde_project_id', $ids);
        if (empty($args['project_id']) && $this->user->canManageCompany()) {
            $query = $model::query()->where(fn ($q) => $q->whereIn('cde_project_id', $ids)->orWhere(fn ($q) => $q->whereNull('cde_project_id')->where('company_id', $this->user->company_id)));
        }

        return $query;
    }

    private function narrow($query, string $kind, bool $open, bool $overdue)
    {
        [, , , $date, $finished] = self::RECORDS[$kind];

        return $query->when(($open || $overdue) && $finished, fn ($q) => $q->whereNotIn('status', $finished))
            ->when($overdue && $date, fn ($q) => $q->whereDate($date, '<', today()));
    }

    private function records(array $args): array
    {
        $kind = (string) ($args['kind'] ?? '');
        if (! isset(self::RECORDS[$kind])) {
            return ['error' => 'Unknown kind.'];
        }
        [, , $columns, $date] = self::RECORDS[$kind];
        $query = $this->narrow($this->query($kind, $args), $kind, ! empty($args['open_only']), ! empty($args['overdue_only']));
        if (! empty($args['assigned_to_me'])) {
            if (! in_array($kind, ['task', 'rfi', 'ncr', 'snag'], true)) {
                return ['error' => 'These records are not assigned to one person.'];
            }
            $query->where('assigned_to', $this->user->id);
        }
        $title = collect($columns)->first(fn ($c) => in_array($c, ['title', 'subject', 'name', 'work_performed'], true));
        if (filled($args['text'] ?? null)) {
            $query->where($title, 'like', '%'.addcslashes($args['text'], '%_\\').'%');
        }

        $total = (clone $query)->count();
        $rows = $date ? $query->orderByRaw("{$date} is null")->orderBy($date) : $query->latest($kind === 'site_diary' ? 'diary_date' : 'created_at');

        return ['total' => $total, 'shown' => min($total, self::ROWS), 'today' => today()->toDateString(),
            'records' => $rows->limit(self::ROWS)->get(['cde_project_id', ...$columns])->map(fn ($row) => ['project' => $this->projects->get($row->cde_project_id)?->name]
                + collect($columns)->mapWithKeys(fn ($c) => [$c => $row->{$c} instanceof \DateTimeInterface ? $row->{$c}->format('Y-m-d') : (is_string($row->{$c}) ? mb_substr(strip_tags($row->{$c}), 0, 400) : $row->{$c})])
                    ->filter(fn ($v) => $v !== null && $v !== '')->all())->all()];
    }

    private function overview(CdeProject $project): array
    {
        $only = ['project_id' => $project->id];
        $out = ['project' => $this->projectRow($project), 'today' => today()->toDateString()];
        foreach (self::RECORDS as $kind => [, $page]) {
            if ($this->projectsWith($page, $only)) {
                $out[$kind] = $kind === 'site_diary' ? ['total' => $this->query($kind, $only)->count()] : ['total' => $this->query($kind, $only)->count(),
                    'open' => $this->narrow($this->query($kind, $only), $kind, true, false)->count(),
                ] + (self::RECORDS[$kind][3] ? ['overdue' => $this->narrow($this->query($kind, $only), $kind, true, true)->count()] : []);
            }
        }
        $out['documents_by_status'] = CdeDocument::where('cde_project_id', $project->id)->pluck('status')->countBy(fn ($s) => CdeDocument::statusLabel($s))->all();
        if ($this->sees($project, 'see_contracts')) {
            $out['money']['contracts_total'] = (float) Contract::whereHas('projects', fn ($q) => $q->whereKey($project->id))->sum('revised_value');
            $out['money']['invoiced'] = (float) Invoice::where('cde_project_id', $project->id)->whereNotIn('status', ['draft', 'cancelled'])->sum('total_amount');
            $out['money']['paid_to_us'] = (float) Invoice::where('cde_project_id', $project->id)->whereNotIn('status', ['draft', 'cancelled'])->sum('amount_paid');
        }
        if ($this->sees($project, 'see_costs')) {
            $out['money']['expenses'] = (float) Expense::where('cde_project_id', $project->id)->where('status', '!=', 'rejected')->sum('amount');
        }

        return $out;
    }

    private function documents(array $args = [])
    {
        return CdeDocument::whereIn('cde_project_id', $this->projectsWith('cde', $args));
    }

    private function documentRow(CdeDocument $d): array
    {
        return ['document_id' => $d->id, 'cite_as' => "[D{$d->id}]", 'number' => $d->document_number, 'title' => $d->title, 'revision' => $d->revision,
            'status' => CdeDocument::statusLabel($d->status), 'project' => $this->projects->get($d->cde_project_id)?->name];
    }

    private function findDocuments(string $words, array $args): array
    {
        $terms = DocumentSearch::terms($words);
        if (! $terms) {
            return ['documents' => []];
        }
        $matches = $this->mayReadDocuments() ? DocumentSearch::best($this->documents($args)->select('cde_documents.id'), $words, 8, 500) : [];
        $byName = $this->documents($args)->where(function ($q) use ($terms) {
            foreach ($terms as $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->orWhere('title', 'like', $like)->orWhere('document_number', 'like', $like)->orWhere('description', 'like', $like);
            }
        })->latest()->limit(10)->pluck('id')->all();

        $documents = $this->documents($args)->whereKey([...array_keys($matches), ...$byName])->get()->keyBy('id');

        return ['documents' => collect([...array_keys($matches), ...$byName])->unique()->filter(fn ($id) => $documents->has($id))
            ->map(fn ($id) => (isset($matches[$id])
                ? ['page' => $matches[$id]['page'], 'cite_as' => "[D{$id} p.{$matches[$id]['page']}]", 'excerpt' => $matches[$id]['excerpt']]
                : array_filter(['description' => $documents[$id]->description])) + $this->documentRow($documents[$id]))->values()->all()]
            + ($this->mayReadDocuments() ? [] : ['note' => 'Only titles were searched: this company has not allowed the AI to read document contents.']);
    }

    private function readDocument(int $id, int $from): array
    {
        if (! $this->mayReadDocuments()) {
            return ['error' => 'This company has not allowed the AI to read document contents. A company administrator can switch it on on the AI page.'];
        }
        $document = $this->documents()->find($id);
        if (! $document) {
            return ['error' => 'No such document for this person.'];
        }
        $out = $this->documentRow($document) + ['how_to_cite' => "[D{$id} p.PAGE]", 'pages' => []];
        $size = 0;
        $pages = CdeDocumentPage::where('cde_document_id', $id)->where('page', '>=', $from)->orderBy('page')->limit(60)->get(['page', 'content']);
        foreach ($pages as $page) {
            if ($size > 0 && $size + mb_strlen($page->content) > self::READ_CHARS) {
                $out['continues_from_page'] = $page->page;
                break;
            }
            $out['pages'][] = ['page' => $page->page, 'text' => mb_substr($page->content, 0, self::READ_CHARS)];
            $size += mb_strlen($page->content);
        }

        return $out['pages'] ? $out : $out + ['note' => 'There is no readable text from this page on (a scan, a picture, or a file type that cannot be read).'];
    }

    private function commercial(CdeProject $project, string $text): array
    {
        $out = [];
        if ($this->projectsWith('contracts', ['project_id' => $project->id])) {
            $out['contracts'] = Contract::whereHas('projects', fn ($q) => $q->whereKey($project->id))->limit(self::ROWS)
                ->get(['contract_number', 'title', 'type', 'status', 'original_value', 'revised_value', 'amount_paid', 'start_date', 'end_date'])->toArray();
        }
        if ($this->projectsWith('boq', ['project_id' => $project->id])) {
            $items = BoqItem::whereIn('boq_id', Boq::where('cde_project_id', $project->id)->select('id'))
                ->when($text !== '', fn ($q) => $q->where('description', 'like', '%'.addcslashes($text, '%_\\').'%'));
            $out['boq_items_total'] = (clone $items)->count();
            $out['boq_value'] = (float) (clone $items)->sum('amount');
            $out['boq_items'] = $items->orderByDesc('amount')->limit(60)->get(['item_code', 'description', 'unit', 'quantity', 'quantity_completed', 'unit_rate', 'amount', 'category'])->toArray();
        }

        return $out ?: self::no();
    }
}
