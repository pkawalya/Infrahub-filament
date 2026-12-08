<?php

namespace App\Filament\App\Support;

use App\Models\CdeProject;
use App\Models\ProjectInvitation;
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
            ->modalDescription('Anyone with an InfraHub account — in any company — is added straight away. New people get an email to set their password.')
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
                    ->default('member')
                    ->required()
                    ->helperText('People already in your company keep their current level.'),
                Forms\Components\Select::make('project_ids')
                    ->label('Projects')
                    ->multiple()
                    ->options(fn () => CdeProject::where('company_id', auth()->user()->company_id)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->placeholder('No projects (company access only)')
                    ->hidden(fn () => (bool) $project),
                Forms\Components\Select::make('project_role')
                    ->label($project ? 'Role on this project' : 'Role on the selected projects')
                    ->options(ProjectInvitation::$roles)
                    ->default('member')
                    ->required(),
            ])
            ->modalSubmitActionLabel('Invite')
            ->action(function (array $data) use ($project) {
                $actor = auth()->user();
                $level = array_key_exists($data['level'], static::grantableLevels()) ? $data['level'] : 'member';
                $projectIds = $project ? [$project->id] : ($data['project_ids'] ?? []);

                $result = app(TeamInvitations::class)->invite(
                    $actor->company,
                    static::parse($data['emails']),
                    $level,
                    array_fill_keys($projectIds, $data['project_role']),
                    $actor,
                );

                static::report($result);
            });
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
        $levels = CompanyMembership::LEVELS;
        if (! auth()->user()?->canManageCompany()) {
            unset($levels['company_admin'], $levels['manager']);
        }

        return $levels;
    }

    public static function canInvite(?CdeProject $project): bool
    {
        $user = auth()->user();
        if (! $user?->company_id) {
            return false;
        }

        return $user->canManageCompany()
            || $user->user_type === 'manager'
            || ($project && (int) $project->manager_id === (int) $user->id);
    }

    public static function report(array $result): void
    {
        $lines = [];
        if ($result['added']) {
            $lines[] = count($result['added']).' added (existing accounts): '.implode(', ', $result['added']);
        }
        if ($result['updated']) {
            $lines[] = count($result['updated']).' already in the company — project access updated';
        }
        if ($result['invited']) {
            $lines[] = count($result['invited']).' invited by email: '.implode(', ', $result['invited']);
        }
        if ($result['skipped']) {
            $lines[] = 'Skipped — '.implode('; ', $result['skipped']);
        }

        $done = count($result['added']) + count($result['updated']) + count($result['invited']);

        Notification::make()
            ->title($done ? "{$done} ".Str::plural('person', $done).' given access' : 'Nobody was added')
            ->body(implode("\n", $lines))
            ->{$done ? 'success' : 'warning'}()
            ->persistent((bool) $result['skipped'])
            ->send();
    }
}
