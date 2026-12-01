<?php

namespace App\Filament\App\Resources\CompanyRoleResource\Pages;

use App\Filament\App\Resources\CompanyRoleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCompanyRole extends EditRecord
{
    protected static string $resource = CompanyRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
