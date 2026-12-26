<?php

namespace App\Filament\App\Resources\CompanyWebhookResource\Pages;

use App\Filament\App\Resources\CompanyWebhookResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCompanyWebhooks extends ListRecords
{
    protected static string $resource = CompanyWebhookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('New webhook')
                ->icon('heroicon-o-plus-circle'),
        ];
    }
}
