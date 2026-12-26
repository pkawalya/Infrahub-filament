<?php

namespace App\Filament\App\Support;

use App\Services\Sheq\SheqSignOff;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\View;

/** Runs a SHEQ sign-off step from a page and tells the person what happened. */
class SignOffActions
{
    public static function submit(Model $record): bool
    {
        return self::run(function (SheqSignOff $signOff) use ($record) {
            $signOff->submit($record, auth()->user());
            $step = $record->openReview()->first()?->currentStep();

            return ['Submitted for sign-off', $step ? "First step: {$step->name}." : null];
        });
    }

    public static function approve(Model $record, ?string $note = null): bool
    {
        return self::run(function (SheqSignOff $signOff) use ($record, $note) {
            $next = $signOff->approve($record, auth()->user(), $note);

            return $next ? ['Step signed off', "Next step: {$next}."] : ['Signed off and closed', null];
        });
    }

    public static function sendBack(Model $record, string $reason): bool
    {
        return self::run(function (SheqSignOff $signOff) use ($record, $reason) {
            $signOff->sendBack($record, auth()->user(), $reason);

            return ['Returned for changes', null];
        });
    }

    public static function withdraw(Model $record): bool
    {
        return self::run(function (SheqSignOff $signOff) use ($record) {
            $signOff->withdraw($record, auth()->user());

            return ['Taken back from sign-off', null];
        });
    }

    public static function reopen(Model $record, string $reason): bool
    {
        return self::run(function (SheqSignOff $signOff) use ($record, $reason) {
            $signOff->reopen($record, auth()->user(), $reason);

            return ['Reopened', null];
        });
    }

    /** Runs a callback and turns any DomainException into a danger notification. */
    public static function run(\Closure $do): bool
    {
        try {
            $result = $do(app(SheqSignOff::class));
            if (is_array($result)) {
                [$title, $body] = $result;
                Notification::make()->success()->title($title)->body($body)->send();
            }

            return true;
        } catch (\DomainException $e) {
            Notification::make()->danger()->title('Not done')->body($e->getMessage())->send();

            return false;
        }
    }

    /** Table column showing the current sign-off step or result. */
    public static function column(): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make('sign_off_state')
            ->label('Sign-off')
            ->badge()
            ->placeholder('—')
            ->state(function (Model $record): ?string {
                $review = $record->openReview;
                if ($review) {
                    return $review->currentStep()?->name ?? 'Waiting';
                }

                return app(SheqSignOff::class)->isSignedOff($record) ? 'Signed off' : null;
            })
            ->color(fn (?string $state) => match (true) {
                $state === 'Signed off' => 'success',
                $state !== null => 'warning',
                default => 'gray',
            })
            ->toggleable();
    }

    /** Modal showing the sign-off timeline, plus the actions available to the signed-in user. */
    public static function viewAction(): Action
    {
        return Action::make('viewSignOff')
            ->label('Sign-off')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('info')
            ->modalWidth('2xl')
            ->modalHeading(fn (Model $record) => 'Sign-off — '.app(SheqSignOff::class)->numberOf($record))
            ->visible(fn (Model $record) => app(SheqSignOff::class)->followsWorkflow($record) || $record->reviews()->exists())
            ->modalContent(fn (Model $record) => View::make('filament.app.components.sheq-sign-off', ['record' => $record]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->extraModalFooterActions([
                Action::make('signOffApprove')
                    ->label('Sign off')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (Model $record) => app(SheqSignOff::class)->canAct($record, auth()->user()))
                    ->schema([
                        Forms\Components\Textarea::make('note')->label('Note (optional)')->rows(2),
                    ])
                    ->action(function (array $data, Model $record): void {
                        self::approve($record, $data['note'] ?? null);
                    }),

                Action::make('signOffReturn')
                    ->label('Return for changes')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->visible(fn (Model $record) => app(SheqSignOff::class)->canAct($record, auth()->user()))
                    ->schema([
                        Forms\Components\Textarea::make('reason')->label('What needs to change')->rows(3)->required(),
                    ])
                    ->action(function (array $data, Model $record): void {
                        self::sendBack($record, $data['reason']);
                    }),

                Action::make('signOffSubmit')
                    ->label('Submit for sign-off')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->visible(fn (Model $record) => app(SheqSignOff::class)->canSubmit($record, auth()->user()))
                    ->requiresConfirmation()
                    ->action(function (Model $record): void {
                        self::submit($record);
                    }),

                Action::make('signOffWithdraw')
                    ->label('Take back')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (Model $record) => app(SheqSignOff::class)->canWithdraw($record, auth()->user()))
                    ->requiresConfirmation()
                    ->action(function (Model $record): void {
                        self::withdraw($record);
                    }),

                Action::make('signOffReopen')
                    ->label('Reopen')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (Model $record) => app(SheqSignOff::class)->canReopen($record, auth()->user()))
                    ->schema([
                        Forms\Components\Textarea::make('reason')->label('Why it is reopened')->rows(3)->required(),
                    ])
                    ->action(function (array $data, Model $record): void {
                        self::reopen($record, $data['reason']);
                    }),
            ]);
    }
}
