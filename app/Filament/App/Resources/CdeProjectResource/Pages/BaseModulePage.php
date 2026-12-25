<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages;

use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Support\ProjectNavigation;
use App\Models\CdeProject;
use App\Models\Module;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Base class for project module pages.
 * Each module page extends this and specifies its module code.
 */
abstract class BaseModulePage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = CdeProjectResource::class;

    /**
     * The module code this page represents (matches Module::$availableModules keys).
     */
    protected static string $moduleCode = '';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        // Verify that this module is enabled for the project
        if (static::$moduleCode && ! $this->record->hasModule(static::$moduleCode)) {
            abort(403, 'This module is not enabled for this project.');
        }

        $this->authorizeSight();
    }

    /** Who can see this page is set per party in the responsibility matrix. */
    protected function authorizeSight(): void
    {
        abort_unless(ProjectNavigation::canOpen($this->record, auth()->user(), ProjectNavigation::keyOf(static::class)), 403,
            'Your organisation does not have access to this part of the project.');
    }

    /** Checked again on every request from an open page. */
    public function hydrate(): void
    {
        $this->authorizeSight();
    }

    /** May the signed-in person see this kind of record in full? */
    public function sees(string $permission): bool
    {
        return app(\App\Services\ProjectResponsibilityMatrix::class)->allows(auth()->user(), $this->record, $permission);
    }

    /**
     * Check if this module page should be visible for a given project.
     */
    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;

        if (! $record instanceof CdeProject) {
            return true;
        }

        return (! static::$moduleCode || $record->hasModule(static::$moduleCode))
            && ProjectNavigation::canOpen($record, auth()->user(), ProjectNavigation::keyOf(static::class));
    }

    /** A page is called what the project menu calls it. */
    public function getTitle(): string|Htmlable
    {
        return ProjectNavigation::labelOf($this) ?? static::$title ?? static::getNavigationLabel();
    }

    /** @return array<string> */
    public function getPageClasses(): array
    {
        return ['ih-module'];
    }

    /** The header button this page is mostly opened for (an action name); null = the first one. */
    protected function mainHeaderAction(): ?string
    {
        return null;
    }

    /**
     * One coloured button for the main action, one plain button next to it and
     * the rest under "More", so every module header reads the same way.
     */
    public function getCachedHeaderActions(): array
    {
        $actions = array_values(array_filter($this->cachedHeaderActions, fn ($action) => $action->isVisible()));

        if (count($actions) < 2 || collect($actions)->contains(fn ($action) => $action instanceof ActionGroup)) {
            return $actions;
        }

        $main = $this->mainHeaderAction();
        usort($actions, fn ($a, $b) => ($b->getName() === $main) <=> ($a->getName() === $main));

        $actions[0]->color('primary');
        foreach (array_slice($actions, 1) as $action) {
            $action->color('gray');
        }

        if (count($actions) < 4) {
            return $actions;
        }

        return [
            $actions[0],
            $actions[1],
            ActionGroup::make(array_slice($actions, 2))
                ->label('More')
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button()
                ->livewire($this)
                ->dropdownPlacement('bottom-end'),
        ];
    }

    public function canOnProject(string $capability = 'create_record'): bool
    {
        return \App\Filament\App\Support\GovernanceUiHelper::canOnProject($this->record, $capability);
    }

    /**
     * What someone needs on this project to use a button. Every header, row and
     * bulk action goes through here, so a new button is protected without extra
     * code; pages override this where another permission applies. null = anyone
     * who can open the page.
     */
    protected function capabilityFor(string $action, ?\Illuminate\Database\Eloquent\Model $record): ?string
    {
        return 'create_record';
    }

    protected function guardAction(Action $action): void
    {
        $action->authorize(function (Action $action): bool {
            if (preg_match('/^(view|print|export|open|back)/i', (string) $action->getName())) {
                return true;
            }
            $record = $action->getRecord();
            $needs = $this->capabilityFor((string) $action->getName(), $record instanceof \Illuminate\Database\Eloquent\Model ? $record : null);

            return $needs === null || $this->canOnProject($needs);
        });
    }

    /** Wrap the table every module page returns: its row, bulk and toolbar actions get the same check. */
    protected function guardTable(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        foreach ([...array_values($table->getFlatActions()), ...array_values($table->getFlatBulkActions())] as $action) {
            $this->guardAction($action);
        }

        return $table;
    }

    public function cacheInteractsWithHeaderActions(): void
    {
        parent::cacheInteractsWithHeaderActions();

        foreach ($this->cachedHeaderActions as $action) {
            foreach ($action instanceof ActionGroup ? $action->getFlatActions() : [$action] as $one) {
                $this->guardAction($one);
            }
        }
    }

    /** Auditors may look at everything and change nothing. */
    protected function isReadOnly(): bool
    {
        return once(fn () => ! auth()->user() || app(\App\Services\ProjectResponsibilityMatrix::class)->isAuditor(auth()->user(), $this->record));
    }

    /** @var array<int, array<int, string>> */
    private array $peopleCache = [];

    /**
     * Who can be given a record of this project: people who can open it, plus whoever already has the record.
     * In a form, $record is the row being edited, or the project itself when creating.
     *
     * @return array<int, string>
     */
    protected function peopleOptions(mixed $record = null, string $column = 'assigned_to'): array
    {
        $current = $record instanceof \Illuminate\Database\Eloquent\Model && ! $record instanceof \App\Models\CdeProject ? $record->getAttribute($column) : null;

        return $this->peopleCache[(int) $current] ??= app(\App\Services\ProjectVisibility::class)
            ->assigneeOptions((int) $this->record->company_id, (int) $this->record->id, $current ? (int) $current : null);
    }

    /** Status choices without the ones that need $capability; the record's present status stays selectable. */
    protected function statusChoices(array $statuses, array $restricted, string $capability, ?string $current = null): array
    {
        return $this->canOnProject($capability) ? $statuses : \Illuminate\Support\Arr::except($statuses, array_diff($restricted, [$current]));
    }

    /** For page methods that save: true, with a message to the user, when they may not do this. */
    protected function denied(string $capability = 'create_record'): bool
    {
        if ($this->canOnProject($capability)) {
            return false;
        }

        \Filament\Notifications\Notification::make()
            ->title('You do not have permission to do this')
            ->body('Ask your project manager if you need access.')
            ->danger()->send();

        return true;
    }

    protected function canModifyRecord(?\Illuminate\Database\Eloquent\Model $record = null, string $capability = 'create_record'): bool
    {
        if (! $this->canOnProject($capability)) {
            return false;
        }

        return ! ($record && method_exists($record, 'isLocked') && $record->isLocked());
    }

    public function getBreadcrumbs(): array
    {
        return [
            CdeProjectResource::getUrl() => 'Projects',
            CdeProjectResource::getUrl('view', ['record' => $this->record]) => $this->record->name,
            $this->getTitle(),
        ];
    }

    /**
     * Quick-create header actions scoped to the project's active modules.
     */
    protected function getHeaderActions(): array
    {
        $r = $this->record;

        // Define quick-create actions mapped to module codes
        $quickActions = [];

        if ($r->hasModule('task_workflow')) {
            $quickActions[] = Action::make('quickTask')
                ->label('Task')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('primary')
                ->url(fn () => route('filament.app.resources.cde-projects.module-task-workflow', ['record' => $r]));
        }

        if ($r->hasModule('cde')) {
            $quickActions[] = Action::make('quickDocument')
                ->label('Document')
                ->icon('heroicon-o-document-plus')
                ->color('info')
                ->url(fn () => route('filament.app.resources.cde-projects.module-cde', ['record' => $r]));
        }

        if ($r->hasModule('cde')) {
            $quickActions[] = Action::make('quickRfi')
                ->label('RFI')
                ->icon('heroicon-o-question-mark-circle')
                ->color('warning')
                ->url(fn () => route('filament.app.resources.cde-projects.module-rfi-submittals', ['record' => $r]));
        }

        if ($r->hasModule('core')) {
            $quickActions[] = Action::make('quickWorkOrder')
                ->label('Work Order')
                ->icon('heroicon-o-wrench-screwdriver')
                ->color('success')
                ->url(fn () => route('filament.app.resources.cde-projects.module-core', ['record' => $r]));
        }

        if ($r->hasModule('financials')) {
            $quickActions[] = Action::make('quickInvoice')
                ->label('Invoice')
                ->icon('heroicon-o-banknotes')
                ->color('danger')
                ->url(fn () => route('filament.app.resources.cde-projects.module-financials', ['record' => $r]));
        }

        if ($r->hasModule('sheq')) {
            $quickActions[] = Action::make('quickIncident')
                ->label('Incident')
                ->icon('heroicon-o-shield-exclamation')
                ->color('danger')
                ->url(fn () => route('filament.app.resources.cde-projects.module-sheq', ['record' => $r]));
        }

        if (empty($quickActions)) {
            return [];
        }

        return [
            ActionGroup::make($quickActions)
                ->label('Quick Create')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->button()
                ->size('sm'),
        ];
    }
}
