<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages;

use App\Filament\App\Resources\CdeProjectResource;
use App\Models\Module;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewCdeProject extends ViewRecord
{
    protected static string $resource = CdeProjectResource::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Overview';

    protected string $view = 'filament.app.pages.view-cde-project';

    public function getTitle(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Same invite flow as the Users page (App\Services\TeamInvitations).
            \App\Filament\App\Support\InvitePeopleAction::make($this->record),

            Actions\Action::make('viewTeam')
                ->label('Team')
                ->icon('heroicon-o-users')
                ->color('gray')
                ->modalHeading('Project Team — '.$this->record->name)
                ->modalContent(function () {
                    $project = $this->record;
                    $members = $project->members()->with('company')->get();
                    $pendingInvites = auth()->user()->isExternal() ? collect() : $project->invitations()
                        ->where('status', 'pending')
                        ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                        ->get();

                    return view('filament.app.pages.partials.project-team', [
                        'members' => $members,
                        'pendingInvites' => $pendingInvites,
                        'manager' => $project->manager,
                    ]);
                })
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),

            Actions\EditAction::make()->color('gray'),
        ];
    }

    public function getStats(): array
    {
        $pid = $this->record->id;
        $now = now();
        $weekStart = $now->copy()->startOfWeek();

        // Through the models, so the figures count only what this person may see.
        $tasks = \App\Models\Task::where('cde_project_id', $pid)->toBase()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status NOT IN ('done','cancelled') THEN 1 ELSE 0 END) as open,
            SUM(CASE WHEN status NOT IN ('done','cancelled') AND due_date < ? THEN 1 ELSE 0 END) as overdue
        ", [$now])->first();

        $documents = \App\Models\CdeDocument::where('cde_project_id', $pid)->toBase()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as this_week', [$weekStart])->first();

        $incidents = \App\Models\SafetyIncident::where('cde_project_id', $pid)->toBase()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status NOT IN ('closed','resolved') THEN 1 ELSE 0 END) as open")->first();

        return [
            'tasks_total' => (int) $tasks->total,
            'tasks_open' => (int) $tasks->open,
            'tasks_overdue' => (int) $tasks->overdue,
            'documents' => (int) $documents->total,
            'docs_this_week' => (int) $documents->this_week,
            'folders' => \App\Models\CdeFolder::where('cde_project_id', $pid)->count(),
            'rfis' => \App\Models\Rfi::where('cde_project_id', $pid)->count(),
            'incidents' => (int) $incidents->total,
            'incidents_open' => (int) $incidents->open,
        ];
    }

    /** May this person open a part of the project (a menu item)? */
    public function opens(string $item): bool
    {
        return \App\Filament\App\Support\ProjectNavigation::canOpen($this->record, auth()->user(), $item);
    }

    /** What the budget is, for those who may see costs. */
    public function seesCosts(): bool
    {
        return \App\Filament\App\Support\GovernanceUiHelper::canOnProject($this->record, 'see_costs');
    }

    public function getRecentTasks(): \Illuminate\Support\Collection
    {
        return $this->record->tasks()
            ->with('assignee')
            ->whereNotIn('status', ['done', 'cancelled'])
            ->orderByRaw('CASE WHEN due_date < NOW() THEN 0 ELSE 1 END')
            ->orderBy('due_date')
            ->limit(5)
            ->get();
    }

    public function getRecentDocuments(): \Illuminate\Support\Collection
    {
        return $this->record->documents()
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
    }

    /** Overview "Needs attention": what waits on me, overdue reviews, missing required records. */
    public function getAttention(): array
    {
        $project = $this->record;
        $user = auth()->user();
        $mine = app(\App\Services\HandOff\HandOffTracker::class)->mine($project, $user);
        $badges = \App\Filament\App\Support\ProjectNavigation::badges($project, $user);
        $resource = static::getResource();

        $rows = [[
            'count' => $mine->count(),
            'label' => $mine->count() === 1 ? 'item waiting on you' : 'items waiting on you',
            'tone' => $mine->where('is_overdue', true)->isNotEmpty() ? 'danger' : 'primary',
            'url' => $resource::getUrl('my-actions', ['record' => $project]),
        ]];

        if ($project->hasModule('cde') && $this->opens('rfi')) {
            $rows[] = ['count' => $badges['rfi'][0] ?? 0, 'label' => 'overdue RFIs & submittals', 'tone' => 'danger',
                'url' => $resource::getUrl('module-rfi-submittals', ['record' => $project])];
        }

        if ($this->opens('data-health')) {
            $rows[] = ['count' => $badges['data-health'][0] ?? 0, 'label' => 'required records missing', 'tone' => 'warning',
                'url' => $resource::getUrl('data-health', ['record' => $project])];
        }

        return ['rows' => $rows, 'mine' => $mine];
    }

    public function getEnabledModulesList(): array
    {
        $enabled = $this->record->getEnabledModules();
        $modules = Module::$availableModules;

        return collect($enabled)
            ->map(fn ($code) => $modules[$code] ?? null)
            ->filter()
            ->values()
            ->toArray();
    }
}
