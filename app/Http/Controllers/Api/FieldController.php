<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesRepeatedRequests;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\CrewAttendance;
use App\Models\DailySiteDiary;
use App\Models\Expense;
use App\Models\MaterialRequisition;
use App\Models\Milestone;
use App\Models\Product;
use App\Models\SafetyIncident;
use App\Models\Task;
use App\Models\User;
use App\Services\InventoryNotificationService;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use App\Support\RecordNumber;
use App\Support\StoragePath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One request per phone screen, for the app in mobile/ and the web pages under
 * /mobile. Everything follows the same project and permission rules as the web.
 */
class FieldController extends BaseApiController
{
    use HandlesRepeatedRequests;

    private const CLOSED = ['done', 'cancelled'];

    // ─── Home and projects ──────────────────────────────────────────

    public function home(Request $request): JsonResponse
    {
        $user = $request->user();
        $can = $this->abilities($user);
        $projects = $can['projects']
            ? $this->projectsOf($user)->orderByRaw("field(status, 'active', 'on_hold', 'planning') = 0, field(status, 'active', 'on_hold', 'planning')")->orderBy('name')->limit(100)->get()
            : collect();
        $progress = $this->progressOf($projects);

        $mine = $can['tasks'] ? $this->tasksFor($request)->where('assigned_to', $user->id)->whereNotIn('status', self::CLOSED) : null;
        $overdue = $mine ? (clone $mine)->whereDate('due_date', '<', today())->count() : 0;

        $alerts = array_values(array_filter([
            $overdue ? ['kind' => 'tasks', 'text' => $overdue === 1 ? '1 of your tasks is overdue' : "{$overdue} of your tasks are overdue"] : null,
            $can['safety'] && ($open = $this->onOpenProjects($request, SafetyIncident::where('company_id', $user->company_id))->whereIn('severity', ['high', 'critical'])->whereNotIn('status', ['resolved', 'closed'])->count())
                ? ['kind' => 'safety', 'text' => $open === 1 ? '1 serious safety incident is open' : "{$open} serious safety incidents are open"] : null,
            $can['materials'] && ($low = $this->products($user)->filter->isLowStock()->count())
                ? ['kind' => 'materials', 'text' => $low === 1 ? '1 material is low on stock' : "{$low} materials are low on stock"] : null,
        ]));

        return $this->success([
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'job_title' => $user->job_title, 'company' => $user->company?->name,
            ],
            'can' => $can,
            'weather' => (object) Company::options('weather_types'),
            'projects' => $projects->map(fn (CdeProject $p) => $this->card($p, $progress->get($p->id)))->values(),
            'my_open_tasks' => $mine ? (clone $mine)->count() : 0,
            'attendance' => $can['attendance'] ? $this->presence($this->onOpenProjects($request, CrewAttendance::where('company_id', $user->company_id))->whereDate('attendance_date', today())->get()) : null,
            'alerts' => $alerts,
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function project(Request $request, int $project): JsonResponse
    {
        $user = $request->user();
        $project = $this->findProject($request, $project);
        $matrix = app(ProjectResponsibilityMatrix::class);
        $tasks = $user->canModule('tasks') ? Task::where('cde_project_id', $project->id) : null;

        $budget = null;
        if ($matrix->allows($user, $project, 'see_costs') && (float) $project->budget > 0) {
            $spent = (float) Expense::where('cde_project_id', $project->id)->where('status', '!=', 'rejected')->sum('amount');
            $budget = [
                'total' => $project->formatCurrency((float) $project->budget, 0),
                'spent' => $project->formatCurrency($spent, 0),
                'percent' => round($spent / (float) $project->budget * 100, 1),
            ];
        }

        return $this->success([
            ...$this->card($project, $this->progressOf(collect([$project]))->get($project->id)),
            'description' => $project->description,
            'manager' => $project->manager?->name,
            'budget' => $budget,
            'tasks' => $tasks ? [
                'total' => (clone $tasks)->count(),
                'done' => (clone $tasks)->where('status', 'done')->count(),
                'overdue' => (clone $tasks)->whereNotIn('status', self::CLOSED)->whereDate('due_date', '<', today())->count(),
            ] : null,
            'timeline' => $matrix->allows($user, $project, 'see_schedule')
                ? Milestone::where('cde_project_id', $project->id)->where('status', '!=', 'cancelled')->whereNotNull('target_date')
                    ->orderBy('target_date')->limit(30)->get()
                    ->map(fn (Milestone $m) => [
                        'name' => $m->name, 'date' => $m->target_date->toDateString(),
                        'status' => $m->status, 'late' => $m->isOverdue(),
                    ])
                : [],
        ]);
    }

    // ─── Tasks ──────────────────────────────────────────────────────

    public function tasks(Request $request): JsonResponse
    {
        $request->validate([
            'status' => 'nullable|in:pending,in_progress,done,overdue',
            'project_id' => 'nullable|integer', 'mine' => 'nullable|boolean', 'search' => 'nullable|string|max:100',
        ]);

        $page = $this->tasksFor($request)
            ->where('is_summary', false)
            ->when($request->boolean('mine'), fn ($q) => $q->where('assigned_to', $request->user()->id))
            ->when($request->integer('project_id'), fn ($q, $id) => $q->where('cde_project_id', $id))
            ->when($request->input('search'), fn ($q, $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($request->input('status'), fn ($q, $s) => match ($s) {
                'pending' => $q->whereIn('status', ['to_do', 'todo', 'blocked']),
                'in_progress' => $q->whereIn('status', ['in_progress', 'review']),
                'done' => $q->where('status', 'done'),
                'overdue' => $q->whereNotIn('status', self::CLOSED)->whereDate('due_date', '<', today()),
            })
            ->with(['project:id,name', 'assignee:id,name,job_title'])
            ->orderByRaw("status in ('done', 'cancelled')")->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')
            ->paginate($this->perPage($request));

        $page->setCollection($page->getCollection()->map(fn (Task $t) => $this->taskRow($t)));

        return $this->paginated($page);
    }

    public function taskProgress(Request $request, int $task): JsonResponse
    {
        $data = $request->validate(['progress' => 'required|integer|between:0,100']);
        $task = $this->tasksFor($request)->findOrFail($task);
        $this->requireOnProject($request, $task->project, 'create_record');

        $progress = (int) $data['progress'];
        $status = match (true) {
            $progress === 100 => 'done',
            $progress > 0 && in_array($task->status, ['to_do', 'todo', 'done'], true) => 'in_progress',
            $progress === 0 && $task->status === 'done' => 'to_do',
            default => $task->status,
        };
        $task->update(['progress_percent' => $progress, 'status' => $status]);

        return $this->success($this->taskRow($task->fresh(['project', 'assignee'])), 'Progress saved');
    }

    // ─── Attendance ─────────────────────────────────────────────────

    /** Everyone on the project with what is recorded for them on the day. */
    public function attendance(Request $request): JsonResponse
    {
        $request->validate(['project_id' => 'required|integer', 'date' => 'nullable|date']);
        $project = $this->findProject($request, $request->integer('project_id'));
        $day = Carbon::parse($request->input('date', today()))->toDateString();

        $people = app(ProjectVisibility::class)->assignable($project->company_id, $project->id)
            ->where('users.user_type', '!=', 'external')->orderBy('name')->get(['users.id', 'users.name', 'users.job_title']);
        $records = CrewAttendance::where('company_id', $project->company_id)->where('cde_project_id', $project->id)
            ->whereDate('attendance_date', $day)->with('worker:id,name,job_title')->get()->keyBy('user_id');
        // Someone recorded here who has since left the project still counts for that day.
        $people = $people->concat($records->map->worker->filter()->whereNotIn('id', $people->pluck('id')))->unique('id');

        return $this->success([
            'date' => $day,
            ...$this->presence($records->values(), $people->count()),
            'people' => $people->map(fn (User $p) => [
                'id' => $p->id, 'name' => $p->name, 'job_title' => $p->job_title ?: 'Team member',
                'status' => $records->get($p->id)?->status,
                'clock_in' => $this->hhmm($records->get($p->id)?->clock_in),
                'clock_out' => $this->hhmm($records->get($p->id)?->clock_out),
            ])->values(),
        ]);
    }

    public function clock(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_id' => 'required|integer', 'user_id' => 'required|integer',
            'direction' => 'required|in:in,out',
            // Two weeks back is enough for a phone that was offline; older days are corrected on the website.
            'date' => 'required|date|before_or_equal:tomorrow|after_or_equal:-14 days', 'time' => 'required|date_format:H:i',
        ]);
        $project = $this->findProject($request, (int) $data['project_id']);
        $this->requireOnProject($request, $project, 'create_record');
        if (! app(ProjectVisibility::class)->assignable($project->company_id, $project->id)->whereKey($data['user_id'])->exists()) {
            return $this->error('This person is not on the project.', 422);
        }
        $day = Carbon::parse($data['date'])->toDateString();

        return DB::transaction(function () use ($request, $data, $project, $day): JsonResponse {
            User::whereKey($data['user_id'])->lockForUpdate()->value('id'); // two phones, one record per day
            $record = CrewAttendance::where('company_id', $project->company_id)->where('user_id', $data['user_id'])->whereDate('attendance_date', $day)->first();

            if ($record && (int) $record->cde_project_id !== $project->id) {
                return $this->error('Already recorded on another project that day.', 422);
            }
            if ($data['direction'] === 'in') {
                // Sent twice, or by two people: the first time stands.
                if (! $record?->clock_in) {
                    if ($record && ($record->approved_by || (in_array($record->status, ['absent', 'leave'], true) && ! $request->user()->canModule('crew', 'update')))) {
                        return $this->error('This day is already recorded as '.strtolower(CrewAttendance::$statuses[$record->status] ?? $record->status).'. Ask someone who may change attendance.', 422);
                    }
                    $record ??= new CrewAttendance(['company_id' => $project->company_id, 'cde_project_id' => $project->id, 'user_id' => $data['user_id'], 'attendance_date' => $day]);
                    $record->fill(['clock_in' => $data['time'], 'status' => $record->status === 'late' ? 'late' : 'present'])->save();
                }
            } else {
                if (! $record?->clock_in) {
                    return $this->error('Check in first.', 422);
                }
                // The first check-out stands too: this route only adds, corrections are made on the website.
                if (! $record->clock_out) {
                    if ($record->approved_by) {
                        return $this->error('This day is already approved.', 422);
                    }
                    $minutes = Carbon::parse($record->clock_in)->diffInMinutes(Carbon::parse($data['time']), false);
                    $record->update(['clock_out' => $data['time'], 'hours_worked' => round(($minutes < 0 ? $minutes + 1440 : $minutes) / 60, 2)]);
                }
            }

            return $this->success([
                'id' => (int) $record->user_id, 'status' => $record->status,
                'clock_in' => $this->hhmm($record->clock_in), 'clock_out' => $this->hhmm($record->clock_out),
            ], 'Saved');
        });
    }

    // ─── Daily site report ──────────────────────────────────────────

    public function reports(Request $request): JsonResponse
    {
        $page = $this->onOpenProjects($request, DailySiteDiary::where('company_id', $request->user()->company_id))
            ->when($request->integer('project_id'), fn ($q, $id) => $q->where('cde_project_id', $id))
            ->with(['project:id,name', 'preparer:id,name'])->latest('diary_date')->latest('id')
            ->paginate($this->perPage($request));
        $page->setCollection($page->getCollection()->map(fn (DailySiteDiary $d) => $this->reportRow($d)));

        return $this->paginated($page);
    }

    /** One report per person, project and day: sending more that day adds to it. */
    public function storeReport(Request $request): JsonResponse
    {
        return $this->withIdempotency($request, $request->user(), 'field-report', function () use ($request): JsonResponse {
            $data = $request->validate([
                'project_id' => 'required|integer',
                'date' => 'required|date|before_or_equal:tomorrow',
                'weather' => 'nullable|string|max:50',
                'workers' => 'nullable|integer|between:0,100000',
                'notes' => 'required|string|max:10000',
                'issue' => 'nullable|string|max:5000',
                'photos' => 'nullable|array|max:10',
                'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:10240',
            ]);
            $user = $request->user();
            $project = $this->findProject($request, (int) $data['project_id']);
            $this->requireOnProject($request, $project, 'create_record');
            $day = Carbon::parse($data['date'])->toDateString();

            // The same disk and folder as the photo field on the web form.
            $disk = Storage::disk(config('filament.default_filesystem_disk'));
            $photos = [];
            try {
                return DB::transaction(function () use ($request, $data, $user, $project, $day, $disk, &$photos): JsonResponse {
                    User::whereKey($user->id)->lockForUpdate()->value('id');
                    $report = DailySiteDiary::where('cde_project_id', $project->id)->where('prepared_by', $user->id)->whereDate('diary_date', $day)->latest('id')->first();
                    if ($report?->isApproved()) {
                        return $this->error('The report for this day is already approved.', 422);
                    }
                    $report ??= new DailySiteDiary(['company_id' => $project->company_id, 'cde_project_id' => $project->id, 'diary_date' => $day, 'prepared_by' => $user->id]);

                    foreach ($request->file('photos', []) as $photo) {
                        $photos[] = $disk->putFile(StoragePath::companyUploads('site-diary-photos'), $photo);
                    }
                    $add = fn (?string $old, ?string $new) => implode("\n\n", array_filter([$old, $new])) ?: null;
                    $report->fill([
                        'work_performed' => $add($report->work_performed, $data['notes']),
                        'delays' => $add($report->delays, $data['issue'] ?? null),
                        'photos' => [...($report->photos ?? []), ...$photos],
                        ...array_filter(['weather' => $data['weather'] ?? null, 'workers_on_site' => $data['workers'] ?? null], fn ($v) => $v !== null),
                    ])->save();

                    return $this->success($this->reportRow($report->fresh(['project', 'preparer'])), 'Report sent', 201);
                });
            } catch (\Throwable $e) {
                $disk->delete($photos);
                throw $e;
            }
        });
    }

    /**
     * The link itself is the permission: signed, for a day, and only given to people who
     * may read the report. It opens that one photo, and nothing once the report is deleted.
     */
    public function photo(Request $request, int $report, int $index): StreamedResponse
    {
        // No one is signed in here, so the company and party filters cannot apply; deleted stays deleted.
        $path = array_values(DailySiteDiary::withoutGlobalScopes()->whereNull('deleted_at')->findOrFail($report)->photos ?? [])[$index] ?? null;
        abort_unless($path && hash_equals($this->photoKey($path), (string) $request->query('photo')), 404);
        $disk = Storage::disk(config('filament.default_filesystem_disk'));
        abort_unless($disk->exists($path) && str_starts_with((string) $disk->mimeType($path), 'image/') && $disk->mimeType($path) !== 'image/svg+xml', 404);

        return $disk->response($path, headers: ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ─── Materials ──────────────────────────────────────────────────

    public function materials(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->sees($user, 'see_stock'), 403, 'Stock is only open to your own site staff.');
        $products = $this->products($user);
        $costs = $user->canModule('financials') && $this->sees($user, 'see_costs');
        $money = fn (float $amount) => $user->company->formatCurrency($amount, 0);

        return $this->success([
            'total_items' => $products->count(),
            'low_stock' => $products->filter->isLowStock()->count(),
            'total_value' => $costs ? $money($products->sum(fn (Product $p) => $p->total_stock * (float) $p->cost_price)) : null,
            'items' => $products->sortByDesc(fn (Product $p) => $p->isLowStock())->values()->map(fn (Product $p) => [
                'id' => $p->id, 'name' => $p->name, 'supplier' => $p->supplier?->name,
                'unit' => $p->unit_of_measure ?: 'units',
                'in_stock' => $p->total_stock, 'reserved' => (int) $p->stockLevels->sum('quantity_reserved'),
                'reorder_level' => (int) $p->reorder_level, 'low' => $p->isLowStock(),
                'unit_cost' => $costs ? $money((float) $p->cost_price) : null,
            ]),
        ]);
    }

    public function storeRequisition(Request $request): JsonResponse
    {
        return $this->withIdempotency($request, $request->user(), 'field-requisition', function () use ($request): JsonResponse {
            $data = $request->validate([
                'project_id' => 'required|integer',
                'product_id' => ['required', 'integer', $this->ownedIn('products', $request)],
                'quantity' => 'required|integer|between:1,1000000',
                'purpose' => 'required|string|max:255',
                'required_date' => 'nullable|date',
            ]);
            $user = $request->user();
            $project = $this->findProject($request, (int) $data['project_id']);
            $this->requireOnProject($request, $project, 'create_record');
            $this->requireOnProject($request, $project, 'see_stock');

            $requisition = DB::transaction(function () use ($data, $project, $user) {
                $requisition = MaterialRequisition::create([
                    'company_id' => $project->company_id, 'cde_project_id' => $project->id,
                    'requisition_number' => RecordNumber::next(MaterialRequisition::class, 'requisition_number', 'REQ-', $project->company_id, $project->id),
                    'requester_id' => $user->id, 'status' => 'pending', 'priority' => 'normal',
                    'purpose' => $data['purpose'], 'required_date' => $data['required_date'] ?? null,
                ]);
                $requisition->items()->create(['product_id' => $data['product_id'], 'quantity_requested' => $data['quantity']]);

                return $requisition;
            });
            // The request is saved; a mail problem must not make the phone send it again.
            rescue(fn () => app(InventoryNotificationService::class)->requisitionCreated($requisition->load(['requester', 'items', 'warehouse']), $user));

            return $this->success(['id' => $requisition->id, 'number' => $requisition->requisition_number], "{$requisition->requisition_number} sent for approval", 201);
        });
    }

    // ─── Notifications ──────────────────────────────────────────────

    public function notifications(Request $request): JsonResponse
    {
        return $this->success($request->user()->notifications()->latest()->limit(50)->get()->map(fn ($n) => [
            'id' => $n->id, 'read' => $n->read_at !== null, 'at' => $n->created_at?->toIso8601String(),
            'title' => trim(strip_tags((string) ($n->data['title'] ?? 'Notification'))),
            'body' => trim(html_entity_decode(strip_tags((string) ($n->data['body'] ?? '')))),
        ]));
    }

    public function readNotifications(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->success(message: 'All read');
    }

    // ─── Shared ─────────────────────────────────────────────────────

    /** What this person sees and may do, so the phone only offers what will work. */
    private function abilities(User $user): array
    {
        $stock = $user->canModule('inventory') && $this->sees($user, 'see_stock');

        return [
            'projects' => $user->canModule('projects'),
            'tasks' => $user->canModule('tasks'), 'update_tasks' => $user->canModule('tasks', 'update'),
            'attendance' => $user->canModule('crew'), 'clock' => $user->canModule('crew', 'create'),
            'reports' => $user->canModule('field_logs'), 'send_report' => $user->canModule('field_logs', 'create'),
            'safety' => $user->canModule('safety'), 'report_safety' => $user->canModule('safety', 'create'),
            'materials' => $stock, 'request_material' => $stock && $user->canModule('inventory', 'create'),
        ];
    }

    /** Stock belongs to the company, not to one project: it opens when any of their projects opens it, as on the web. */
    private function sees(User $user, string $capability): bool
    {
        $matrix = app(ProjectResponsibilityMatrix::class);

        return $user->canManageCompany() || $this->projectsOf($user)->get()->contains(fn (CdeProject $p) => $matrix->allows($user, $p, $capability));
    }

    private function photoKey(string $path): string
    {
        return substr(hash('sha256', $path), 0, 16);
    }

    private function projectsOf(User $user)
    {
        return app(ProjectVisibility::class)->openProjects(CdeProject::where('company_id', $user->company_id), $user);
    }

    private function findProject(Request $request, int $id): CdeProject
    {
        return $this->projectsOf($request->user())->findOrFail($id);
    }

    private function tasksFor(Request $request)
    {
        return $this->onOpenProjects($request, Task::where('company_id', $request->user()->company_id));
    }

    /** Per project: average progress of the tasks that carry work, and how many are overdue. */
    private function progressOf(Collection $projects): Collection
    {
        return Task::whereIn('cde_project_id', $projects->pluck('id'))->where('is_summary', false)->where('status', '!=', 'cancelled')
            ->groupBy('cde_project_id')
            ->selectRaw("cde_project_id, round(avg(case when status = 'done' then 100 else coalesce(progress_percent, 0) end)) as done, sum(status != 'done' and due_date < ?) as overdue", [today()->toDateString()])
            ->toBase()->get()->keyBy('cde_project_id');
    }

    private function card(CdeProject $project, ?object $work): array
    {
        $late = $project->end_date?->lt(today()) && ! in_array($project->status, ['completed', 'cancelled'], true);
        $behind = $project->status === 'active' && (int) $work?->overdue > 0;

        return [
            'id' => $project->id, 'name' => $project->name, 'code' => $project->code,
            'place' => implode(', ', array_filter([$project->city, $project->country])) ?: null,
            'status' => $project->status,
            'status_label' => match (true) {
                $late => 'Late',
                $project->status === 'active' => $behind ? 'Behind' : 'On track',
                default => CdeProject::$statuses[$project->status] ?? $project->status,
            },
            'late' => $late || $behind,
            'progress' => (int) $work?->done,
            'start_date' => $project->start_date?->toDateString(), 'end_date' => $project->end_date?->toDateString(),
            'days_left' => $project->end_date ? (int) today()->diffInDays($project->end_date, false) : null,
        ];
    }

    private function taskRow(Task $task): array
    {
        return [
            'id' => $task->id, 'title' => $task->title, 'description' => $task->description,
            'project' => $task->project?->name, 'project_id' => $task->cde_project_id,
            'priority' => $task->priority ?: 'medium', 'status' => $task->status,
            'status_label' => Task::$statuses[$task->status] ?? 'To Do',
            'progress' => $task->status === 'done' ? 100 : (int) $task->progress_percent,
            'due_date' => $task->due_date?->toDateString(),
            'overdue' => $task->due_date && $task->due_date->lt(today()) && ! in_array($task->status, self::CLOSED, true),
            'assignee' => $task->assignee?->name, 'assignee_role' => $task->assignee?->job_title,
        ];
    }

    private function reportRow(DailySiteDiary $report): array
    {
        return [
            'id' => $report->id, 'date' => $report->diary_date->toDateString(),
            'project' => $report->project?->name, 'by' => $report->preparer?->name,
            'weather' => trim(preg_replace('/[^\p{L}\p{N} ]+/u', '', Company::options('weather_types')[$report->weather] ?? (string) $report->weather)) ?: null, 'workers' => $report->total_workforce,
            'notes' => $report->work_performed, 'issue' => $report->delays,
            'approved' => $report->isApproved(),
            'photos' => array_map(
                fn (string $path, int $i) => URL::temporarySignedRoute('field.photo', now()->addDay(), ['report' => $report->id, 'index' => $i, 'photo' => $this->photoKey($path)]),
                array_values($report->photos ?? []), array_keys(array_values($report->photos ?? [])),
            ),
        ];
    }

    /** @param Collection<int, CrewAttendance> $records */
    private function presence(Collection $records, ?int $expected = null): array
    {
        $here = $records->whereIn('status', ['present', 'late', 'half_day'])->count();
        $all = max($expected ?? $records->count(), $here);

        return ['present' => $here, 'absent' => $all - $here, 'expected' => $all, 'rate' => $all ? (int) round($here / $all * 100) : 0];
    }

    /** Products the company keeps in stock. */
    private function products(User $user): Collection
    {
        return Product::where('company_id', $user->company_id)->where('is_active', true)->where('is_asset', false)
            ->with(['stockLevels', 'supplier:id,name'])->orderBy('name')->get();
    }

    private function hhmm(?string $time): ?string
    {
        return $time ? substr($time, 0, 5) : null;
    }
}
