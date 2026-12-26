<?php

namespace App\Filament\App\Resources\CompanyWebhookResource\Pages;

use App\Filament\App\Resources\CompanyWebhookResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCompanyWebhook extends EditRecord
{
    protected static string $resource = CompanyWebhookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
