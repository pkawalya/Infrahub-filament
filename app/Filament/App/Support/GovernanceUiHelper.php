<?php

namespace App\Filament\App\Support;

use App\Models\CdeProject;
use App\Services\ProjectResponsibilityMatrix;
use App\Support\Tenancy;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class GovernanceUiHelper
{
    public static function canOnProject(?CdeProject $project, string $capability): bool
    {
        $user = Tenancy::currentUser();
        if (! $user) {
            return false;
        }
        if (! $project) {
            return ! $user->isClient();
        }

        return app(ProjectResponsibilityMatrix::class)->allows($user, $project, $capability);
    }

    public static function handOffColumn(): TextColumn
    {
        return TextColumn::make('ball_in_court_party_id')
            ->label('Whose Turn')
            ->badge()
            ->getStateUsing(fn (Model $record): string => method_exists($record, 'handOffBadgeLabel')
                ? $record->handOffBadgeLabel()
                : '—')
            ->color(fn (Model $record): string => method_exists($record, 'handOffBadgeColor')
                ? $record->handOffBadgeColor()
                : 'gray');
    }

    public static function lockBadgeColumn(): TextColumn
    {
        return TextColumn::make('locked_at')
            ->label('Audit Lock')
            ->badge()
            ->getStateUsing(function (Model $record): string {
                $rev = method_exists($record, 'getRevisionLabel')
                    ? $record->getRevisionLabel()
                    : ('Rev '.($record->revision_number ?? 1));

                return (method_exists($record, 'isLocked') && $record->isLocked())
                    ? "Locked ({$rev})"
                    : $rev;
            })
            ->color(fn (Model $record): string => (method_exists($record, 'isLocked') && $record->isLocked()) ? 'success' : 'gray')
            ->icon(fn (Model $record): ?string => (method_exists($record, 'isLocked') && $record->isLocked()) ? 'heroicon-o-lock-closed' : null);
    }

    public static function reviseAction(?CdeProject $project = null, string $capability = 'revise_locked'): Action
    {
        return Action::make('create_revision')
            ->label('Revise')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(function (Model $record) use ($project, $capability): bool {
                if (! method_exists($record, 'isLocked') || ! $record->isLocked()) {
                    return false;
                }
                $proj = $project ?? ($record->project ?? null);

                return self::canOnProject($proj, $capability);
            })
            ->form([
                Textarea::make('reason')
                    ->label('Revision Reason (ISO 9001 / ISO 19650)')
                    ->required()
                    ->rows(3)
                    ->placeholder('Explain why this approved record is being revised (e.g. client instruction, site condition change)...'),
            ])
            ->modalHeading('Create Formal Revision')
            ->modalDescription('The current approved state will be preserved in the immutable revision log, and the record will unlock for re-review.')
            ->action(function (Model $record, array $data): void {
                $record->revise($data['reason']);
                Notification::make()
                    ->title('Revision created')
                    ->body('Previous approved state archived. Record unlocked for re-review.')
                    ->success()
                    ->send();
            });
    }

    public static function revisionHistoryAction(): Action
    {
        return Action::make('revision_history')
            ->label('Revisions')
            ->icon('heroicon-o-clock')
            ->color('gray')
            // Lists load withExists('revisions'), so this needs no query per row there.
            ->visible(fn (Model $record): bool => method_exists($record, 'revisions')
                && (bool) ($record->getAttributes()['revisions_exists'] ?? $record->revisions()->exists()))
            ->modalHeading('ISO Revision History')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (Model $record): HtmlString {
                $revs = $record->revisions()->with('reviser')->get();
                $rows = $revs->map(function ($r) {
                    $who = e($r->reviser?->name ?? 'System');
                    $when = e($r->revised_at?->format('d M Y H:i') ?? '');
                    $lbl = e($r->revision_label);
                    $reason = e($r->reason);

                    return "<div style='padding:10px 12px;border:1px solid rgba(148,163,184,0.25);border-radius:8px;margin-bottom:8px;'>"
                        ."<div style='display:flex;justify-content:space-between;font-weight:600;font-size:13px;'>"
                        ."<span>{$lbl}</span><span style='color:#64748b;font-weight:400;'>{$who} · {$when}</span>"
                        .'</div>'
                        ."<div style='margin-top:4px;font-size:13px;'>{$reason}</div>"
                        .'</div>';
                })->implode('');

                return new HtmlString($rows ?: '<p>No revisions recorded.</p>');
            });
    }
}
