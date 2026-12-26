<?php

namespace App\Filament\App\Resources\CompanyWebhookResource\Pages;

use App\Filament\App\Resources\CompanyWebhookResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCompanyWebhook extends CreateRecord
{
    protected static string $resource = CompanyWebhookResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['company_id'] = auth()->user()?->company_id;

        return $data;
    }
}
