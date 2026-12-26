<?php

namespace App\Filament\App\Support;

use App\Models\CdeProject;
use App\Models\ProjectParty;
use App\Services\CompanyMembership;
use App\Services\TeamInvitations;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * One "Invite people" action for the whole app (Users page, every project).
 *
 * Paste any number of emails (comma/new-line separated, optionally
 * "Name <email>"), pick an access level, pick projects — done. Existing
 * accounts from any company are added immediately; new people get a link
 * to choose their password. See App\Services\TeamInvitations.
 */
class InvitePeopleAction
{
    public static function make(?CdeProject $project = null): Action
    {
        return Action::make('invitePeople')
            ->label('Invite people')
            ->icon('heroicon-o-user-plus')
            ->color('primary')
            ->visible(fn () => static::canInvite($project))
            ->modalHeading($project ? 'Invite people to '.$project->name : 'Invite people')
            ->modalDescription('People already in your company get access right away. Everyone else gets an email invitation to accept.')
            ->modalIcon('heroicon-o-user-plus')
            ->modalWidth('2xl')
            ->schema([
                Forms\Components\Textarea::make('emails')
                    ->label('Email addresses')
                    ->placeholder("jane@contractor.com, sam@client.org\nor: Jane Doe <jane@contractor.com>")
                    ->helperText('Separate with commas or new lines. Up to 50 at a time.')
                    ->rows(3)
                    ->required()
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        $people = static::parse((string) $value);
                        if ($people === []) {
                            $fail('Enter at least one valid email address.');
                        } elseif (count($people) > 50) {
                            $fail('Invite at most 50 people at a time.');
                        }
                    }),
                Forms\Components\Radio::make('level')
                    ->label('Access level in the company')
                    ->options(fn () => array_map(fn ($l) => $l[0], static::grantableLevels()))
                    ->descriptions(fn () => array_map(fn ($l) => $l[1], static::grantableLevels()))
                    ->default($project ? 'external' : null)
                    ->required()->live()
                    ->helperText('People already in your company keep their current level.'),
                Forms\Components\Select::make('project_ids')
                    ->label('Projects')
                    ->multiple()
                    ->options(fn () => CdeProject::where('company_id', auth()->user()->company_id)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->placeholder('No projects (company access only)')
                    ->live()
                    ->required(fn ($get) => $get('level') === 'external')
                    ->hidden(fn () => (bool) $project),
                ...static::organisationFields($project),
            ])
            ->modalSubmitActionLabel('Invite')
            ->action(function (array $data) use ($project) {
                $actor = auth()->user();
                $level = array_key_exists($data['level'], static::grantableLevels()) ? $data['level'] : 'external';
                $projectIds = $project ? [$project->id] : ($data['project_ids'] ?? []);
                $organisation = $projectIds ? static::organisation($data) : null;

                if ($projectIds && ! $organisation) {
                    Notification::make()->title('Choose the organisation these people represent')->danger()->send();

                    return;
                }

                $result = app(TeamInvitations::class)->invite(
                    $actor->company,
                    static::parse($data['emails']),
                    $level,
                    array_fill_keys($projectIds, 'member'),
                    $actor,
                    $organisation,
                );

                static::report($result);
            });
    }

    /**
     * Who the people represent on the project(s): one already there, or a new
     * one. It decides what they may see and do, so it is always asked.
     */
    public static function organisationFields(?CdeProject $project = null): array
    {
        $ids = fn ($get) => $project ? [$project->id] : array_filter((array) ($get('project_ids') ?? []));
        $isNew = fn ($get) => $ids($get) !== [] && $get('organisation') === 'new';

        return [
            Forms\Components\Select::make('organisation')->label('Organisation')
                ->options(function ($get) use ($ids) {
                    $known = ProjectParty::whereIn('cde_project_id', $ids($get))->orderBy('name')->get()
                        ->mapWithKeys(fn ($p) => [$p->role.'|'.$p->name => $p->label()])->all();

                    return $known + ['new' => 'Another organisation…'];
                })
                ->required()->searchable()->live()
                ->helperText('Who they represent. This decides what they can see and do on the project.')
                ->visible(fn ($get) => $ids($get) !== []),
            Forms\Components\TextInput::make('organisation_name')->label('Name of the organisation')->maxLength(255)
                ->required()->visible($isNew),
            Forms\Components\Select::make('organisation_role')->label('Its part in the project')
                ->options(fn () => ($project ? app(\App\Services\ProjectStandards::class)->roleOptions($project) : ProjectParty::ROLES))
                ->helperText('Governing bodies and funders are auditors: they can read, and change nothing.')
                ->required()->live()->visible($isNew),
            Forms\Components\Select::make('organisation_subcontractor_id')->label('Subcontractor record')
                ->options(fn () => \App\Models\Subcontractor::where('company_id', auth()->user()->company_id)->orderBy('name')->pluck('name', 'id'))
                ->searchable()->helperText('Its people see the work packages of this subcontractor, and no others.')
                ->visible(fn ($get) => $isNew($get) && $get('organisation_role') === 'subcontractor'),
        ];
    }

    /** @return ?array{name: string, role: string, subcontractor_id?: ?int} */
    public static function organisation(array $data): ?array
    {
        if (($data['organisation'] ?? null) === 'new') {
            [$role, $name] = [$data['organisation_role'] ?? '', trim((string) ($data['organisation_name'] ?? ''))];
        } else {
            [$role, $name] = array_pad(explode('|', (string) ($data['organisation'] ?? ''), 2), 2, '');
        }

        return $name !== '' && array_key_exists($role, ProjectParty::ROLES)
            ? ['name' => $name, 'role' => $role, 'subcontractor_id' => $data['organisation_subcontractor_id'] ?? null] : null;
    }

    /** "Jane <jane@x.com>, sam@y.org" → [['email' => …, 'name' => …], …] (unique, valid). */
    public static function parse(string $input): array
    {
        $people = [];
        foreach (preg_split('/[\n,;]+/', $input) as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }
            if (preg_match('/^(.*?)\s*<([^>]+)>$/', $chunk, $m)) {
                [$name, $email] = [trim($m[1], " \"'"), trim($m[2])];
            } else {
                [$name, $email] = [null, $chunk];
            }
            $email = Str::lower($email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $people[$email] = ['email' => $email, 'name' => $name ?: null];
            }
        }

        return array_values($people);
    }

    /** Company admins can grant any level; others can't hand out admin/manager. */
    public static function grantableLevels(): array
    {
        $levels = CompanyMembership::levelsFor(auth()->user()?->company);
        if (! auth()->user()?->canManageCompany()) {
            unset($levels['company_admin'], $levels['manager']);
        }

        return $levels;
    }

    public static function canInvite(?CdeProject $project): bool
    {
        $user = auth()->user();
        if (! $user?->company_id || $user->isExternal()) {
            return false;
        }

        return $user->canManageCompany()
            || $user->user_type === 'manager'
            || ($project && (int) $project->manager_id === (int) $user->id);
    }

    public static function report(array $result): void
    {
        // Same wording whether or not an email already has an account.
        $lines = [];
        if ($result['sent']) {
            $lines[] = count($result['sent']).' invitation(s) sent: '.implode(', ', $result['sent']);
        }
        if ($result['updated']) {
            $lines[] = count($result['updated']).' already in your company — project access updated';
        }
        if ($result['skipped']) {
            $lines[] = 'Not sent — '.implode('; ', $result['skipped']);
        }

        $done = count($result['sent']) + count($result['updated']);

        Notification::make()
            ->title($done ? 'Invitations sent' : 'Nothing was sent')
            ->body(implode("\n", $lines))
            ->{$done ? 'success' : 'warning'}()
            ->persistent((bool) $result['skipped'])
            ->send();
    }
}
