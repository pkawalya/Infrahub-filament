<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Resources\WorkflowTemplateResource;
use App\Models\ProjectParty;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectStandards;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Setup → Workflows & responsibilities (company admins).
 *
 *  - Who acts next: for each record type and stage, which party holds the
 *    ball. Drives ball-in-court, the hand-off inbox and escalations.
 *  - Responsibility matrix: what each party role may do on a project, as the
 *    company default. Projects can still adjust it on their Data health page.
 *  - Approval chains stay in Workflow templates (linked from here).
 */
class WorkflowSettingsPage extends Page
{
    use \App\Filament\Concerns\CompanyAdminOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Workflows & responsibilities';

    protected static ?string $title = 'Workflows & responsibilities';

    protected static ?string $slug = 'settings/workflows';

    protected string $view = 'filament.app.pages.workflow-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $company = auth()->user()->company;
        $standards = app(ProjectStandards::class)->company($company);
        $matrix = app(ProjectResponsibilityMatrix::class)->companyMatrix($company);

        $this->form->fill([
            ...\App\Filament\App\Support\DistributionRulesForm::fill($standards),
            'routes' => $standards['routes'],
            'matrix' => collect($matrix)->map(fn ($caps) => array_keys(array_filter($caps)))->all(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approvalChains')->label('Approval chains')->icon('heroicon-o-queue-list')->color('gray')
                ->url(fn () => WorkflowTemplateResource::getUrl('index'))
                ->tooltip('Multi-step sign-off sequences (Workflow templates)'),
            Action::make('reset')->label('Restore defaults')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Put routing, the responsibility matrix and distribution rules back to the built-in defaults. Projects with their own settings keep them.')
                ->action(function () {
                    app(ProjectStandards::class)->saveCompany(auth()->user()->company, [
                        'routes' => ProjectStandards::defaults()['routes'], 'matrix' => [],
                        'distribution' => ProjectStandards::DISTRIBUTION_DEFAULTS, 'distribution_triggers' => [],
                    ]);
                    $this->mount();
                    Notification::make()->success()->title('Defaults restored')->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $company = auth()->user()->company;
        $choices = ProjectStandards::routeChoices($company);
        $roleLabels = app(ProjectStandards::class)->roleOptions($company);

        $routeSections = collect(ProjectStandards::ROUTES)->map(fn ($route, $type) => Section::make($route['label'])
            ->schema(collect($route['stages'])->map(fn ($stage, $key) => Forms\Components\Select::make("routes.{$type}.{$key}")
                ->label($stage['label'])
                ->options($choices)->required()->native(false)
                ->helperText($stage['person']
                    ? 'A person assigned on the record acts first; otherwise this party\'s lead.'
                    : 'This party\'s lead (or first member) holds the ball.'))->values()->all())
            ->columns(2)->compact())->values()->all();

        $matrixFields = collect(array_keys(ProjectParty::ROLES))->map(fn ($role) => Forms\Components\CheckboxList::make("matrix.{$role}")
            ->label($roleLabels[$role] ?? ProjectParty::ROLES[$role])
            ->options(ProjectResponsibilityMatrix::CAPABILITIES)
            ->columns(3)->bulkToggleable()
            ->disabled($role === 'auditor')
            ->helperText($role === 'auditor' ? 'Auditors are always read-only.' : null))->all();

        return $schema->statePath('data')->components([
            Section::make('Who acts next')
                ->description('Sets whose turn it is at each stage, which drives ball-in-court, the hand-off list, reminders and escalations. "Originator\'s own party" sends the record back to whoever raised it. Projects can change this under Settings → Standards → Review routing.')
                ->schema($routeSections),

            Section::make('Document distribution')
                ->description('When documents are issued for a purpose (Documents → Distribute), these party roles receive them: one transmittal per party, emailed with a one-click "acknowledge" link. A reply date is set where a reply is expected. You can also send documents out automatically when they reach a status. Projects can change this under Settings → Standards.')
                ->schema(\App\Filament\App\Support\DistributionRulesForm::fields($company))->collapsible(),

            Section::make('Responsibility matrix (company default)')
                ->description('What each party role may do on a project. Company admins and the project manager can always do everything. Each project can still adjust this on its Data health page.')
                ->schema($matrixFields)->collapsible(),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $valid = array_keys(ProjectStandards::routeChoices());

        $routes = [];
        foreach (ProjectStandards::ROUTES as $type => $route) {
            foreach ($route['stages'] as $key => $stage) {
                $choice = $data['routes'][$type][$key] ?? null;
                $routes[$type][$key] = in_array($choice, $valid, true) ? $choice : $stage['default'];
            }
        }

        $matrix = [];
        foreach (array_keys(ProjectParty::ROLES) as $role) {
            if ($role === 'auditor') {
                continue;
            }
            $on = $data['matrix'][$role] ?? [];
            $matrix[$role] = collect(ProjectResponsibilityMatrix::CAPABILITIES)->map(fn ($l, $cap) => in_array($cap, $on, true))->all();
        }

        app(ProjectStandards::class)->saveCompany(auth()->user()->company, [
            'routes' => $routes,
            'matrix' => $matrix,
            'distribution' => ProjectStandards::distributionRules($data['distribution'] ?? []),
            'distribution_triggers' => ProjectStandards::distributionTriggers(array_filter($data['distribution_triggers'] ?? [])),
        ]);

        Notification::make()->success()->title('Workflows & responsibilities saved')->send();
    }
}
