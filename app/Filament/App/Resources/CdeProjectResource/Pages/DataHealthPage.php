<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages;

use App\Filament\App\Support\ResponsibilityMatrixForm;
use App\Models\ProjectObligation;
use App\Models\ProjectObligationItem;
use App\Models\ProjectParty;
use App\Services\HandOff\HandOffTracker;
use App\Services\Obligations\ObligationTracker;
use App\Services\Obligations\RecordTypes;
use App\Services\ProjectResponsibilityMatrix;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/**
 * Project → Data health: who is on the project (parties), which records
 * each party must produce, and what is missing — so gaps are named, dated
 * and owned instead of silently absent.
 */
class DataHealthPage extends BaseModulePage
{
    protected static string $moduleCode = '';

    protected static ?string $title = 'Data health';

    protected static ?string $navigationLabel = 'Data health';

    protected string $view = 'filament.app.pages.data-health';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Always show the current picture.
        app(ObligationTracker::class)->sync($this->record);
    }

    /** Company admins/managers and the project's manager configure; everyone on the project sees. */
    public function canManage(): bool
    {
        $user = auth()->user();

        if (app(ProjectResponsibilityMatrix::class)->isAuditor($user, $this->record)) {
            return false;
        }

        return $user->canManageCompany()
            || $user->user_type === 'manager'
            || (int) $this->record->manager_id === (int) $user->id;
    }

    /** Every action here states its own permission. */
    protected function capabilityFor(string $action, ?\Illuminate\Database\Eloquent\Model $record): ?string
    {
        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->projectSettingsAction(),
            $this->standardSetupAction(),
            $this->responsibilityMatrixAction(),
            $this->addPartyAction(),
            $this->addGroupAction(),
            $this->requireRecordAction(),
        ];
    }

    public function getViewData(): array
    {
        $summary = app(ObligationTracker::class)->summary($this->record);

        return [
            'summary' => $summary,
            'handOffs' => app(HandOffTracker::class)->openHandOffsForProject($this->record),
            'parties' => ProjectParty::where('cde_project_id', $this->record->id)->with('lead')->withCount(['obligations'])->orderBy('name')->get()
                ->map(fn ($p) => $p->setAttribute('member_names', DB::table('cde_project_members')
                    ->join('users', 'users.id', '=', 'cde_project_members.user_id')
                    ->where('cde_project_members.cde_project_id', $this->record->id)
                    ->where('cde_project_members.project_party_id', $p->id)->pluck('users.name')->all())),
            'obligations' => ProjectObligation::where('cde_project_id', $this->record->id)->with('party')->orderBy('record_type')->get(),
            'unassignedMembers' => DB::table('cde_project_members')->join('users', 'users.id', '=', 'cde_project_members.user_id')
                ->where('cde_project_members.cde_project_id', $this->record->id)->whereNull('cde_project_members.project_party_id')
                ->pluck('users.name')->all(),
            'groups' => \App\Models\ProjectGroup::where('cde_project_id', $this->record->id)->with(['lead', 'members'])->orderBy('name')->get(),
            'capabilityLabels' => ProjectResponsibilityMatrix::ALL,
            'canManage' => $this->canManage(),
            'roleLabels' => app(\App\Services\ProjectStandards::class)->roleOptions($this->record),
            'standards' => app(\App\Services\ProjectStandards::class)->forProject($this->record),
        ];
    }

    // ─── Actions ────────────────────────────────────────────────────

    protected function partyOptions(): array
    {
        return ProjectParty::where('cde_project_id', $this->record->id)->orderBy('name')->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->name.' ('.app(\App\Services\ProjectStandards::class)->roleLabel($p->role, $this->record).')'])->all();
    }

    protected function memberOptions(): array
    {
        return DB::table('cde_project_members')->join('users', 'users.id', '=', 'cde_project_members.user_id')
            ->where('cde_project_members.cde_project_id', $this->record->id)
            ->orderBy('users.name')->pluck('users.name', 'users.id')->all();
    }

    // ── Groups: teams inside the project, across parties ──────────────

    protected function groupSchema(?int $ignoreId = null): array
    {
        return [
            Forms\Components\TextInput::make('name')->label('Group name')->required()->maxLength(80)
                ->placeholder('e.g. Design review panel, QA team')
                ->rule(fn () => \Illuminate\Validation\Rule::unique('project_groups', 'name')
                    ->where('cde_project_id', $this->record->id)->ignore($ignoreId))
                ->helperText('Approval-chain steps that name this group are approved by its members.'),
            Forms\Components\TextInput::make('description')->maxLength(255)->placeholder('What this group is for'),
            Forms\Components\Select::make('member_ids')->label('Members')->multiple()
                ->options(fn () => $this->memberOptions())
                ->helperText('Project members, from any party. Invite people to the project first if they are missing.'),
            Forms\Components\Select::make('lead_user_id')->label('Group lead (acts when work is routed to the group)')
                ->options(fn () => $this->memberOptions())->searchable()->nullable(),
            Forms\Components\CheckboxList::make('capabilities')->label('Extra permissions for members')
                ->options(collect(ProjectResponsibilityMatrix::ALL)->except(['view', 'external_costs'])->all())
                ->columns(2)->bulkToggleable()
                ->helperText('Added to what each member\'s party may already do. Auditors stay read-only.'),
        ];
    }

    protected function group(int $id): \App\Models\ProjectGroup
    {
        return \App\Models\ProjectGroup::where('cde_project_id', $this->record->id)->findOrFail($id);
    }

    protected function saveGroup(\App\Models\ProjectGroup $group, array $data): void
    {
        $members = array_map('intval', array_keys(array_intersect_key(array_flip($data['member_ids'] ?? []), $this->memberOptions())));
        $group->fill([
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'lead_user_id' => isset($this->memberOptions()[$data['lead_user_id'] ?? 0]) ? $data['lead_user_id'] : null,
            'capabilities' => array_values(array_intersect($data['capabilities'] ?? [], array_keys(ProjectResponsibilityMatrix::ALL))),
        ])->save();
        $group->members()->sync($members);
        ProjectResponsibilityMatrix::forget();
    }

    public function addGroupAction(): Action
    {
        return Action::make('addGroup')
            ->label('Add group')->icon('heroicon-o-user-group')->color('gray')
            ->visible(fn () => $this->canManage())
            ->modalDescription('A team inside this project, across parties — people can be in several groups.')
            ->schema(fn () => $this->groupSchema())
            ->action(function (array $data) {
                $group = new \App\Models\ProjectGroup(['cde_project_id' => $this->record->id]);
                $this->saveGroup($group, $data);
                Notification::make()->success()->title("Group {$group->name} added")->send();
            });
    }

    public function editGroupAction(): Action
    {
        return Action::make('editGroup')
            ->visible(fn () => $this->canManage())
            ->modalHeading('Edit group')
            ->fillForm(function (array $arguments) {
                $group = $this->group((int) ($arguments['group'] ?? 0));

                return $group->only(['name', 'description', 'lead_user_id']) + [
                    'capabilities' => $group->capabilities ?? [],
                    'member_ids' => $group->members()->pluck('users.id')->all(),
                ];
            })
            ->schema(fn (array $arguments) => $this->groupSchema((int) ($arguments['group'] ?? 0)))
            ->action(function (array $data, array $arguments) {
                $this->saveGroup($this->group((int) ($arguments['group'] ?? 0)), $data);
                Notification::make()->success()->title('Group saved')->send();
            })
            ->extraModalFooterActions(fn (array $arguments) => [
                Action::make('deleteGroup')->label('Delete group')->color('danger')->requiresConfirmation()
                    ->modalDescription('Members keep their parties. Records routed to this group go back to normal routing on their next change.')
                    ->action(function () use ($arguments) {
                        $this->group((int) ($arguments['group'] ?? 0))->delete();
                        Notification::make()->success()->title('Group deleted')->send();
                    })
                    ->cancelParentActions(),
            ]);
    }

    public function addPartyAction(): Action
    {
        return Action::make('addParty')
            ->label('Add party')->icon('heroicon-o-building-office')->color('gray')
            ->visible(fn () => $this->canManage())
            ->modalDescription('An organisation on this project — the client, the consultant, each contractor, the auditor…')
            ->schema([
                Forms\Components\TextInput::make('name')->label('Organisation')->required()->maxLength(255)
                    ->placeholder('e.g. Kolin Construction'),
                Forms\Components\Select::make('role')->options(fn () => app(\App\Services\ProjectStandards::class)->roleOptions($this->record))->required()->live(),
                $this->subcontractorField(),
                Forms\Components\Select::make('lead_user_id')->label('Party Lead (weekly summary & escalations)')
                    ->options(fn () => $this->memberOptions())->searchable()->nullable(),
                Forms\Components\TextInput::make('contact_email')->label('Lead / Contact Email')->email()->maxLength(255)->nullable(),
                Forms\Components\Select::make('member_ids')->label('People representing them')->multiple()
                    ->options(fn () => $this->memberOptions())
                    ->helperText('Project members. Invite people to the project first if they are missing.'),
            ])
            ->action(function (array $data) {
                $party = ProjectParty::create([
                    'cde_project_id' => $this->record->id,
                    'name' => trim($data['name']),
                    'role' => $data['role'],
                    'lead_user_id' => $data['lead_user_id'] ?? null,
                    'contact_email' => $data['contact_email'] ?? null,
                    'subcontractor_id' => $data['role'] === 'subcontractor' ? ($data['subcontractor_id'] ?? null) : null,
                ]);
                $this->assignMembers($party, $data['member_ids'] ?? []);
                Notification::make()->success()->title("{$party->name} added")->send();
            });
    }

    public function editPartyAction(): Action
    {
        return Action::make('editParty')
            ->visible(fn () => $this->canManage())
            ->fillForm(function (array $arguments) {
                $party = $this->party($arguments['party'] ?? 0);

                return [
                    'name' => $party->name,
                    'role' => $party->role,
                    'lead_user_id' => $party->lead_user_id,
                    'contact_email' => $party->contact_email,
                    'subcontractor_id' => $party->subcontractor_id,
                    'member_ids' => DB::table('cde_project_members')
                        ->where('cde_project_id', $this->record->id)->where('project_party_id', $party->id)->pluck('user_id')->all(),
                ];
            })
            ->schema([
                Forms\Components\TextInput::make('name')->label('Organisation')->required()->maxLength(255),
                Forms\Components\Select::make('role')->options(fn () => app(\App\Services\ProjectStandards::class)->roleOptions($this->record))->required()->live(),
                $this->subcontractorField(),
                Forms\Components\Select::make('lead_user_id')->label('Party Lead (weekly summary & escalations)')
                    ->options(fn () => $this->memberOptions())->searchable()->nullable(),
                Forms\Components\TextInput::make('contact_email')->label('Lead / Contact Email')->email()->maxLength(255)->nullable(),
                Forms\Components\Select::make('member_ids')->label('People representing them')->multiple()
                    ->options(fn () => $this->memberOptions()),
            ])
            ->action(function (array $data, array $arguments) {
                $party = $this->party($arguments['party'] ?? 0);
                $party->update([
                    'name' => trim($data['name']),
                    'role' => $data['role'],
                    'lead_user_id' => $data['lead_user_id'] ?? null,
                    'contact_email' => $data['contact_email'] ?? null,
                    'subcontractor_id' => $data['role'] === 'subcontractor' ? ($data['subcontractor_id'] ?? null) : null,
                ]);
                $this->assignMembers($party, $data['member_ids'] ?? []);
                Notification::make()->success()->title('Party saved')->send();
            });
    }

    public function responsibilityMatrixAction(): Action
    {
        return Action::make('responsibilityMatrix')
            ->label('Responsibility matrix')
            ->icon('heroicon-o-shield-check')
            ->color('gray')
            ->visible(fn () => $this->canManage())
            ->modalWidth('4xl')
            ->modalHeading('Project Responsibility Matrix')
            ->modalDescription('What each party on this project may do, and which records it may see. A party always sees its own records: what it raised, what is assigned to it and what was sent to it.')
            ->fillForm(fn () => ResponsibilityMatrixForm::state(app(ProjectResponsibilityMatrix::class)->matrixForProject($this->record)))
            ->schema(fn () => ResponsibilityMatrixForm::fields(app(\App\Services\ProjectStandards::class)->roleOptions($this->record), auditorSees: true))
            ->action(function (array $data) {
                $standards = $this->record->standards ?? [];
                $standards['matrix'] = ResponsibilityMatrixForm::matrix($data, auditorSees: true);
                $this->record->update(['standards' => $standards]);
                ProjectResponsibilityMatrix::forget();
                Notification::make()->success()->title('Responsibility matrix saved')->send();
            });
    }

    public function requireRecordAction(): Action
    {
        return Action::make('requireRecord')
            ->label('Require a record')->icon('heroicon-o-clipboard-document-check')
            ->visible(fn () => $this->canManage())
            ->modalDescription('InfraHub will expect this record every period and flag anything missing.')
            ->schema($this->obligationSchema())
            ->action(function (array $data) {
                ProjectObligation::updateOrCreate(
                    ['cde_project_id' => $this->record->id, 'record_type' => $data['record_type'], 'project_party_id' => $data['project_party_id'] ?? null],
                    $this->obligationAttributes($data) + ['is_active' => true]
                );
                app(ObligationTracker::class)->sync($this->record);
                Notification::make()->success()->title('Requirement saved')->send();
            });
    }

    public function editObligationAction(): Action
    {
        return Action::make('editObligation')
            ->visible(fn () => $this->canManage())
            ->fillForm(function (array $arguments) {
                $o = $this->obligation($arguments['obligation'] ?? 0);

                return $o->only(['record_type', 'project_party_id', 'frequency', 'weekdays', 'grace_days', 'is_active'])
                    + ['starts_on' => $o->starts_on?->toDateString(), 'ends_on' => $o->ends_on?->toDateString()];
            })
            ->schema([...$this->obligationSchema(), Forms\Components\Toggle::make('is_active')->label('Active')])
            ->action(function (array $data, array $arguments) {
                $this->obligation($arguments['obligation'] ?? 0)->update($this->obligationAttributes($data) + [
                    'record_type' => $data['record_type'], 'project_party_id' => $data['project_party_id'] ?? null, 'is_active' => (bool) ($data['is_active'] ?? true),
                ]);
                app(ObligationTracker::class)->sync($this->record);
                Notification::make()->success()->title('Requirement saved')->send();
            });
    }

    public function waiveAction(): Action
    {
        return Action::make('waive')
            ->visible(fn () => $this->canManage())
            ->modalHeading('Mark as not needed')
            ->modalDescription('For example a public holiday or site shutdown. The reason is kept in the history.')
            ->schema([Forms\Components\TextInput::make('reason')->required()->maxLength(255)->placeholder('Public holiday')])
            ->action(function (array $data, array $arguments) {
                $item = ProjectObligationItem::where('cde_project_id', $this->record->id)->findOrFail($arguments['item'] ?? 0);
                $item->update(['status' => 'waived', 'waived_reason' => $data['reason'], 'waived_by' => auth()->id()]);
                Notification::make()->success()->title('Marked as not needed')->send();
            });
    }

    /** Project-level standards live in the project's Settings → Standards tab. */
    public function projectSettingsAction(): Action
    {
        return Action::make('projectSettings')
            ->label('Project settings')->icon('heroicon-o-cog-6-tooth')->color('gray')
            ->visible(fn () => $this->canManage())
            ->url(fn () => \App\Filament\App\Resources\CdeProjectResource::getUrl('edit', ['record' => $this->record]).'?tab=standards::data::tab');
    }

    /** One click: require the usual records for the modules this project uses. */
    public function standardSetupAction(): Action
    {
        return Action::make('standardSetup')
            ->label('Standard setup')->icon('heroicon-o-sparkles')->color('gray')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading('Apply the standard requirements?')
            ->modalDescription('Adds the records in your company template (Setup → Project standards), each assigned to the party with the matching role. Existing requirements are kept. Tracking starts today.')
            ->action(function () {
                $parties = ProjectParty::where('cde_project_id', $this->record->id)->get();
                $template = app(\App\Services\ProjectStandards::class)->forProject($this->record)['records_template'];
                $added = 0;
                foreach (RecordTypes::options() as $key => $label) {
                    $rule = $template[$key] ?? null;
                    if (! ($rule['enabled'] ?? false)) {
                        continue; // switched off in Setup → Project standards
                    }
                    $type = RecordTypes::get($key);
                    $party = $parties->firstWhere('role', $type['role']) ?? $parties->firstWhere('role', 'main_contractor');
                    $o = ProjectObligation::firstOrCreate(
                        ['cde_project_id' => $this->record->id, 'record_type' => $key, 'project_party_id' => $party?->id],
                        ['frequency' => $rule['frequency'] ?? $type['frequency'], 'grace_days' => (int) ($rule['grace_days'] ?? 1), 'starts_on' => today(), 'is_active' => true]
                    );
                    $added += (int) $o->wasRecentlyCreated;
                }
                app(ObligationTracker::class)->sync($this->record);
                Notification::make()->success()->title("{$added} requirements added")->send();
            });
    }

    // ─── Helpers ────────────────────────────────────────────────────

    protected function obligationSchema(): array
    {
        return [
            Forms\Components\Select::make('record_type')->label('Record')->options(RecordTypes::options())->required()->live()
                ->afterStateUpdated(fn ($state, $set) => $set('frequency', RecordTypes::get((string) $state)['frequency'] ?? 'weekly')),
            Forms\Components\Select::make('project_party_id')->label('Responsible party')->options(fn () => $this->partyOptions())
                ->placeholder('Not assigned yet'),
            Forms\Components\Select::make('frequency')->options(ProjectObligation::FREQUENCIES)->default('daily')->required()->live(),
            Forms\Components\CheckboxList::make('weekdays')->label('Working days')
                ->options([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'])
                ->default([1, 2, 3, 4, 5, 6])->columns(7)
                ->visible(fn ($get) => $get('frequency') === 'daily'),
            Forms\Components\TextInput::make('grace_days')->label('Days allowed after the period ends')->numeric()->minValue(0)->maxValue(31)->default(1)->required(),
            Forms\Components\DatePicker::make('starts_on')->label('Track from')->default(today())->required()
                ->helperText('Earlier dates also report what was missed back then.'),
            Forms\Components\DatePicker::make('ends_on')->label('Until (optional)'),
        ];
    }

    protected function obligationAttributes(array $data): array
    {
        return [
            'frequency' => $data['frequency'],
            'weekdays' => $data['frequency'] === 'daily' ? array_map('intval', $data['weekdays'] ?? [1, 2, 3, 4, 5, 6]) : null,
            'grace_days' => (int) $data['grace_days'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
        ];
    }

    /** Which subcontractor record a subcontractor party is, so its people see their packages. */
    protected function subcontractorField(): Forms\Components\Select
    {
        return Forms\Components\Select::make('subcontractor_id')->label('Subcontractor record')
            ->options(fn () => \App\Models\Subcontractor::where('company_id', $this->record->company_id)->orderBy('name')->pluck('name', 'id'))
            ->searchable()
            ->helperText('Its people see the work packages of this subcontractor, and no others.')
            ->visible(fn ($get) => $get('role') === 'subcontractor');
    }

    protected function assignMembers(ProjectParty $party, array $userIds): void
    {
        DB::table('cde_project_members')->where('cde_project_id', $this->record->id)->where('project_party_id', $party->id)
            ->update(['project_party_id' => null]);
        DB::table('cde_project_members')->where('cde_project_id', $this->record->id)->whereIn('user_id', $userIds)
            ->update(['project_party_id' => $party->id]);
        // Invited without an organisation: linking them is what gives access.
        DB::table('cde_project_members')->where('project_party_id', $party->id)->where('role', \App\Services\ProjectVisibility::PENDING)
            ->update(['role' => \App\Services\TeamInvitations::MEMBER_ROLES[$party->role] ?? 'member']);
        ProjectResponsibilityMatrix::forget();
    }

    protected function party(int $id): ProjectParty
    {
        return ProjectParty::where('cde_project_id', $this->record->id)->findOrFail($id);
    }

    protected function obligation(int $id): ProjectObligation
    {
        return ProjectObligation::where('cde_project_id', $this->record->id)->findOrFail($id);
    }
}
