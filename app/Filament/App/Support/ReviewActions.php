<?php

namespace App\Filament\App\Support;

use App\Services\Documents\DocumentReview;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

/** Runs a review step from a page and tells the person what happened. */
class ReviewActions
{
    public static function submit(Model $record, ?string $note = null): bool
    {
        return self::run(function (DocumentReview $review) use ($record, $note) {
            $review->submit($record, auth()->user(), $note);
            $step = $record->openReview()->first()?->currentStep();

            return ['Submitted for review', $step ? "First step: {$step->name}." : null];
        });
    }

    public static function approve(Model $record, ?string $note = null): bool
    {
        return self::run(function (DocumentReview $review) use ($record, $note) {
            $next = $review->approve($record, auth()->user(), $note);

            return $next ? ['Step approved', "Next step: {$next}."] : ['Approved', null];
        });
    }

    public static function sendBack(Model $record, string $reason): bool
    {
        return self::run(function (DocumentReview $review) use ($record, $reason) {
            $review->sendBack($record, auth()->user(), $reason);

            return ['Returned for changes', null];
        });
    }

    public static function withdraw(Model $record): bool
    {
        return self::run(function (DocumentReview $review) use ($record) {
            $review->withdraw($record, auth()->user());

            return ['Taken back from review', null];
        });
    }

    private static function run(\Closure $do): bool
    {
        try {
            [$title, $body] = $do(app(DocumentReview::class));
            Notification::make()->success()->title($title)->body($body)->send();

            return true;
        } catch (\DomainException $e) {
            Notification::make()->danger()->title('Not done')->body($e->getMessage())->send();

            return false;
        }
    }
}
