<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages;

use App\Services\HandOff\HandOffTracker;

/**
 * Project → My actions: every RFI, submittal, NCR, variation and claim where
 * it is my turn (assigned to me, or my party holds the ball), most urgent
 * first. Who acts at each stage is set in Setup → Workflows & responsibilities.
 */
class MyActionsPage extends BaseModulePage
{
    protected static string $moduleCode = '';

    protected static ?string $title = 'My actions';

    protected static ?string $navigationLabel = 'My actions';

    protected string $view = 'filament.app.pages.my-actions';

    public function getViewData(): array
    {
        $tracker = app(HandOffTracker::class);
        $user = auth()->user();

        return [
            'items' => $tracker->openHandOffsForProject($this->record, $user),
            'hasParty' => (bool) $tracker->userPartyIds($this->record, $user),
            'dataHealthUrl' => static::getResource()::getUrl('data-health', ['record' => $this->record]),
        ];
    }
}
