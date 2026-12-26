<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\CompanyUserResource\Pages;
use App\Filament\Concerns\UIStandards;
use App\Models\CdeProject;
use App\Models\User;
use App\Services\CompanyMembership;
use App\Services\InvitationService;
use Filament\Actions;
use Filament\Forms;
use Filament\Infolists;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Users: the people of the CURRENT company.
 *
 * Accounts are shared across companies (one email, one account), so this
 * page works on the person's MEMBERSHIP here: access level and roles in
 * this company, and this company's projects. Changing them never affects
 * the person's other companies. Identity (name, email, password) is never
 * editable by an admin — only a password-reset link to the owner's inbox.
 */
class CompanyUserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'Admin';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $slug = 'settings/users';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'Users';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->company_id && ($user->isSuperAdmin() || $user->isCompanyAdmin());
    }

    public static function canCreate(): bool
    {
        return false; // people are added with "Invite people" (one flow, no typed passwords)
    }

    public static function canDelete($record): bool
    {
        return false; // accounts may be shared with other companies: use "Remove from company"
    }

    protected static function companyId(): int
    {
        return (int) auth()->user()->company_id;
    }

    public static function getEloquentQuery(): Builder
    {
        $companyId = static::companyId();

        return parent::getEloquentQuery()
            ->memberOf($companyId)
            ->addSelect([
                'company_level' => DB::table('company_user')->select('user_type')
                    ->whereColumn('user_id', 'users.id')->where('company_id', $companyId)->limit(1),
                'other_companies' => DB::table('company_user')->selectRaw('count(*)')
                    ->whereColumn('user_id', 'users.id')->where('company_id', '!=', $companyId)->where('is_active', true),
                'invited_until' => DB::table('user_invitations')->selectRaw('max(expires_at)')
                    ->whereColumn('user_id', 'users.id')->where('status', 'pending'),
                'project_count' => DB::table('cde_project_members')->selectRaw('count(*)')
                    ->join('cde_projects', 'cde_projects.id', '=', 'cde_project_members.cde_project_id')
                    ->whereColumn('cde_project_members.user_id', 'users.id')
                    ->where('cde_projects.company_id', $companyId)->whereNull('cde_projects.deleted_at'),
            ]);
    }

    // ─── Edit form ──────────────────────────────────────────────────

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Person')->schema([
                // Identity belongs to the person, not to any company: admins can't
                // change someone's name, email or password (that would allow
                // account takeover). Use "Send password reset link" instead.
                Forms\Components\TextInput::make('name')->disabled()->dehydrated(false)
                    ->helperText('People manage their own name, email and password from their profile.'),
                Forms\Components\TextInput::make('email')->disabled()->dehydrated(false),
                Forms\Components\TextInput::make('job_title')->maxLength(255),
                Forms\Components\TextInput::make('department')->maxLength(255),
                Forms\Components\TextInput::make('phone')->maxLength(50),
            ])->columns(2),

            Schemas\Components\Section::make('Access in this company')->schema([
                Forms\Components\Radio::make('company_level')
                    ->label('Access level')
                    ->options(fn () => CompanyMembership::levelOptions(auth()->user()?->company))
                    ->descriptions(fn () => CompanyMembership::levelDescriptions(auth()->user()?->company))
                    ->required()
                    ->disabled(fn (?User $record) => $record?->id === auth()->id())
                    ->helperText(fn (?User $record) => $record?->id === auth()->id() ? 'You cannot change your own access level.' : null),
                Forms\Components\Select::make('company_role_ids')
                    ->label('Extra roles (optional)')
                    ->multiple()
                    ->options(fn () => \Spatie\Permission\Models\Role::where('company_id', static::companyId())->pluck('name', 'id'))
                    ->helperText('Your company\'s custom roles, on top of the access level.')
                    ->visible(fn () => \Spatie\Permission\Models\Role::where('company_id', static::companyId())->exists()),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Person')->schema([
                Infolists\Components\TextEntry::make('name')->icon('heroicon-o-user'),
                Infolists\Components\TextEntry::make('email')->icon('heroicon-o-envelope')->copyable(),
                Infolists\Components\TextEntry::make('company_level')->label('Access level here')->badge()
                    ->formatStateUsing(fn (?string $state) => $state ? CompanyMembership::levelLabel($state, auth()->user()?->company) : $state)
                    ->color(fn (?string $state): string => UIStandards::userTypeColor((string) $state)),
                Infolists\Components\TextEntry::make('other_companies')->label('Other companies')
                    ->formatStateUsing(fn ($state) => $state ? "Also works in {$state} other ".str('company')->plural((int) $state) : 'Only this company'),
                Infolists\Components\TextEntry::make('job_title')->placeholder('—'),
                Infolists\Components\TextEntry::make('phone')->placeholder('—'),
                Infolists\Components\TextEntry::make('last_login_at')->label('Last sign-in')
                    ->dateTime(UIStandards::DATETIME_FORMAT)->placeholder('Never'),
            ])->columns(2),
        ]);
    }

    // ─── List: fast access management ───────────────────────────────

    public static function table(Table $table): Table
    {
        $levels = CompanyMembership::levelOptions(auth()->user()?->company);

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('bold')
                    ->description(fn (User $record) => $record->other_companies ? 'Shared account' : null),
                Tables\Columns\TextColumn::make('email')->searchable()->sortable()->copyable(),
                Tables\Columns\SelectColumn::make('company_level')
                    ->label('Access level')
                    ->options($levels)
                    ->selectablePlaceholder(false)
                    ->disabled(fn (User $record) => $record->id === auth()->id())
                    ->updateStateUsing(function (User $record, $state) {
                        static::setLevel(collect([$record]), $state);

                        return $state;
                    }),
                Tables\Columns\TextColumn::make('project_count')->label('Projects')->numeric()->sortable()
                    ->badge()->color('gray'),
                Tables\Columns\TextColumn::make('joined')->label('Status')->badge()
                    ->state(fn (User $record) => match (true) {
                        $record->hasJoined() => 'Joined',
                        $record->invited_until && now()->lt($record->invited_until) => 'Invited',
                        default => 'Link expired',
                    })
                    ->color(fn (string $state) => ['Joined' => 'success', 'Invited' => 'info'][$state] ?? 'warning')
                    ->description(fn (User $record) => ! $record->hasJoined() && $record->invited_until && now()->lt($record->invited_until)
                        ? 'until '.\Carbon\Carbon::parse($record->invited_until)->format('j M') : null),
                Tables\Columns\TextColumn::make('last_login_at')->label('Last sign-in')
                    ->dateTime(UIStandards::DATETIME_FORMAT)->sortable()->placeholder('Not recorded'),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('company_level')->label('Access level')->options($levels)
                    ->query(fn (Builder $query, array $data) => filled($data['value'])
                        ? $query->hasLevelIn(static::companyId(), [$data['value']]) : $query),
                Tables\Filters\TernaryFilter::make('joined')->label('Joined')
                    ->trueLabel('Has joined')->falseLabel('Not yet')
                    ->queries(true: fn ($query) => $query->joined(), false: fn ($query) => $query->joined(false)),
            ])
            ->recordActions([
                static::projectAccessAction(),
                Actions\EditAction::make(),
                Actions\ActionGroup::make([
                    Actions\ViewAction::make(),
                    Actions\Action::make('resendInvitation')
                        ->label('Resend invitation')->icon('heroicon-o-envelope')
                        ->visible(fn (User $record) => ! $record->hasJoined())
                        ->requiresConfirmation()
                        ->action(function (User $record) {
                            $ok = app(InvitationService::class)->resendInvitation($record);
                            Notification::make()->{$ok ? 'success' : 'danger'}()
                                ->title($ok ? "Invitation sent to {$record->email}" : 'The invitation could not be sent')->send();
                        }),
                    static::removeAction(),
                ]),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\BulkAction::make('setLevel')
                        ->label('Change access level')->icon('heroicon-o-shield-check')
                        ->schema([
                            Forms\Components\Radio::make('level')->options($levels)
                                ->descriptions(fn () => CompanyMembership::levelDescriptions(auth()->user()?->company))->required(),
                        ])
                        ->action(fn (Collection $records, array $data) => static::setLevel($records, $data['level']))
                        ->deselectRecordsAfterCompletion(),
                    Actions\BulkAction::make('addToProjects')
                        ->label('Add to projects')->icon('heroicon-o-folder-plus')
                        ->schema([
                            Forms\Components\Select::make('project_ids')->label('Projects')->multiple()->required()->live()
                                ->options(fn () => CdeProject::where('company_id', static::companyId())->orderBy('name')->pluck('name', 'id')),
                            ...\App\Filament\App\Support\InvitePeopleAction::organisationFields(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            static::addToProjects($records, $data['project_ids'], \App\Filament\App\Support\InvitePeopleAction::organisation($data));
                            Notification::make()->success()
                                ->title($records->count().' '.str('person')->plural($records->count()).' added to '.count($data['project_ids']).' '.str('project')->plural(count($data['project_ids'])))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Actions\BulkAction::make('resendInvitations')
                        ->label('Resend invitations')->icon('heroicon-o-envelope')
                        ->requiresConfirmation()
                        ->modalDescription('Everyone selected who has not joined yet gets a new link.')
                        ->action(fn (Collection $records) => static::resendInvitations($records))
                        ->deselectRecordsAfterCompletion(),
                    Actions\BulkAction::make('removeFromCompany')
                        ->label('Remove from company')->icon('heroicon-o-user-minus')->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('They lose access to this company and its projects. Their account and any other companies are not affected.')
                        ->action(function (Collection $records) {
                            $records->reject(fn (User $u) => $u->id === auth()->id())
                                ->each(fn (User $u) => app(CompanyMembership::class)->revoke($u, static::companyId()));
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    /** One dialog: every project of this company, with a role each (blank = no access). */
    public static function projectAccessAction(): Actions\Action
    {
        return Actions\Action::make('projectAccess')
            ->label('Projects')->icon('heroicon-o-folder')->color('gray')
            ->modalHeading(fn (User $record) => "Project access — {$record->name}")
            ->modalWidth('lg')
            ->fillForm(fn (User $record) => [
                'projects' => CdeProject::where('company_id', static::companyId())->orderBy('name')->get()
                    ->map(function ($p) use ($record) {
                        $member = DB::table('cde_project_members')->where('cde_project_id', $p->id)->where('user_id', $record->id)->first();

                        return [
                            'project_id' => $p->id,
                            'name' => $p->name,
                            'on' => (bool) $member,
                            'party_id' => $member?->project_party_id,
                        ];
                    })->all(),
            ])
            ->schema([
                Forms\Components\Repeater::make('projects')->hiddenLabel()
                    ->schema([
                        Forms\Components\Hidden::make('project_id'),
                        Forms\Components\Hidden::make('name'),
                        Forms\Components\Toggle::make('on')->label(fn ($get) => $get('name'))->live()->inline(false),
                        Forms\Components\Select::make('party_id')->label('Organisation')
                            ->options(fn ($get) => \App\Models\ProjectParty::where('cde_project_id', $get('project_id'))->orderBy('name')->get()->mapWithKeys(fn ($p) => [$p->id => $p->label()]))
                            ->placeholder(fn (User $record) => static::levelOf($record) === 'external' ? 'Not set: no access yet' : 'Own staff')
                            ->visible(fn ($get) => (bool) $get('on')),
                    ])
                    ->columns(2)->addable(false)->deletable(false)->reorderable(false),
            ])
            ->action(function (User $record, array $data) {
                $ownProjects = CdeProject::where('company_id', static::companyId())->pluck('id')->map(fn ($id) => (int) $id)->all();
                foreach ($data['projects'] ?? [] as $row) {
                    if (! in_array((int) $row['project_id'], $ownProjects, true)) {
                        continue;
                    }
                    if ($row['on'] ?? false) {
                        $party = \App\Models\ProjectParty::where('cde_project_id', $row['project_id'])->find($row['party_id'] ?? 0);
                        $current = DB::table('cde_project_members')->where('cde_project_id', $row['project_id'])->where('user_id', $record->id)->first();
                        if ($current && (int) $current->project_party_id === (int) $party?->id) {
                            continue;
                        }
                        DB::table('cde_project_members')->updateOrInsert(
                            ['cde_project_id' => $row['project_id'], 'user_id' => $record->id],
                            [
                                'role' => $party ? (\App\Services\TeamInvitations::MEMBER_ROLES[$party->role] ?? 'member') : 'member',
                                'project_party_id' => $party?->id,
                                'invited_by' => auth()->id(), 'updated_at' => now(),
                            ] + ($current ? [] : ['created_at' => now()])
                        );
                    } else {
                        DB::table('cde_project_members')->where('cde_project_id', $row['project_id'])->where('user_id', $record->id)->delete();
                        \App\Models\ProjectGroup::forgetUser($record->id, [(int) $row['project_id']]);
                    }
                }
                \App\Services\ProjectResponsibilityMatrix::forget();
                Notification::make()->success()->title('Project access saved')->send();
            });
    }

    public static function removeAction(): Actions\Action
    {
        return Actions\Action::make('removeFromCompany')
            ->label('Remove from company')->icon('heroicon-o-user-minus')->color('danger')
            ->hidden(fn (User $record) => $record->id === auth()->id())
            ->requiresConfirmation()
            ->modalDescription(fn (User $record) => "{$record->name} loses access to this company and its projects. Their account and any other companies are not affected.")
            ->action(fn (User $record) => app(CompanyMembership::class)->revoke($record, static::companyId()));
    }

    /** A new link for those who have not joined; not twice within ten minutes. */
    public static function resendInvitations(\Illuminate\Support\Collection $users): void
    {
        $waiting = $users->reject(fn (User $user) => $user->hasJoined());
        $justSent = \App\Models\UserInvitation::withoutGlobalScopes()->whereIn('user_id', $waiting->pluck('id'))
            ->where('created_at', '>', now()->subMinutes(10))->pluck('user_id')->all();
        $sent = $waiting->reject(fn (User $user) => in_array($user->id, $justSent))
            ->filter(fn (User $user) => app(InvitationService::class)->resendInvitation($user))->count();

        Notification::make()->{$sent ? 'success' : 'warning'}()
            ->title($sent ? $sent.' '.str('invitation')->plural($sent).' sent' : 'Nothing was sent')
            ->body($sent ? null : 'They have all joined, or got a link in the last ten minutes.')->send();
    }

    // ─── Writes (always through CompanyMembership) ──────────────────

    public static function setLevel(\Illuminate\Support\Collection $users, string $level): void
    {
        if (! array_key_exists($level, CompanyMembership::LEVELS)) {
            return;
        }

        $service = app(CompanyMembership::class);
        foreach ($users as $user) {
            if ($user->id === auth()->id()) {
                continue; // never lock yourself out
            }
            $current = $service->membership($user, static::companyId());
            $service->grant($user, static::companyId(), $level,
                $service->rolesForLevel($level, static::companyId(), json_decode($current->role_ids ?? '[]', true)));
        }
    }

    /** @param  ?array{name: string, role: string, subcontractor_id?: ?int}  $organisation */
    public static function addToProjects(\Illuminate\Support\Collection $users, array $projectIds, ?array $organisation): void
    {
        if (! $organisation) {
            return;
        }

        foreach ($users as $user) {
            app(\App\Services\TeamInvitations::class)->addMember($user, auth()->user()->company, $projectIds, $organisation, auth()->user());
        }
    }

    /** The person's access level in this company. */
    protected static function levelOf(User $user): ?string
    {
        return app(CompanyMembership::class)->membership($user, static::companyId())?->user_type;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanyUsers::route('/'),
            'view' => Pages\ViewCompanyUser::route('/{record}'),
            'edit' => Pages\EditCompanyUser::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $company = auth()->user()?->company;
        if (! $company) {
            return null;
        }
        $count = $company->getCachedUserCount();
        $limit = $company->getEffectiveMaxUsers();

        return $limit ? "{$count}/{$limit}" : (string) $count;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        $company = auth()->user()?->company;
        $limit = $company?->getEffectiveMaxUsers();
        if (! $limit) {
            return 'primary';
        }
        $count = $company->getCachedUserCount();

        return $count >= $limit ? 'danger' : ($count >= $limit * 0.8 ? 'warning' : 'primary');
    }
}
