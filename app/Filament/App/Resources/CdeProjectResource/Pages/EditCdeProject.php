<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages;

use App\Filament\App\Resources\CdeProjectResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCdeProject extends EditRecord
{
    protected static string $resource = CdeProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->requiresConfirmation()
                ->modalDescription('Are you sure you want to delete this project? Data deletion cannot be undone.')
                ->form([
                    \Filament\Forms\Components\TextInput::make('password')
                        ->password()
                        ->required()
                        ->currentPassword()
                        ->label('Enter your password to confirm deletion'),
                ]),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Remove the virtual 'modules' field before updating the project record
        unset($data['modules']);

        if (array_key_exists('standards', $data)) {
            // Merge: keys the form doesn't show (e.g. the responsibility matrix) must survive.
            $data['standards'] = array_replace(
                $this->record->standards ?? [],
                \App\Services\ProjectStandards::normalizeProject($data['standards']) ?? []
            );
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $modules = $this->data['modules'] ?? [];
        $this->record->syncModules($modules, auth()->id());
    }
}
