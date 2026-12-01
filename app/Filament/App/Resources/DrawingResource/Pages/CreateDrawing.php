<?php

namespace App\Filament\App\Resources\DrawingResource\Pages;

use App\Filament\App\Resources\DrawingResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDrawing extends CreateRecord
{
    protected static string $resource = DrawingResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] ??= 'wip';

        return $data;
    }
}
