<?php

namespace App\Filament\App\Resources\CompanyUserResource\Pages;

use App\Filament\App\Resources\CompanyUserResource;
use App\Services\CompanyMembership;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

/**
 * Edits the person's membership in THIS company (level + company roles)
 * and their work details. Identity is never editable by an admin.
 */
class EditCompanyUser extends \Filament\Resources\Pages\EditRecord
{
    protected static string $resource = CompanyUserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('sendPasswordReset')
                ->label('Send password reset link')->icon('heroicon-o-key')->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn () => "Email {$this->record->email} a link to choose a new password. Only they can use it.")
                ->action(function () {
                    $status = \Illuminate\Support\Facades\Password::sendResetLink(['email' => $this->record->email]);
                    \Filament\Notifications\Notification::make()
                        ->{$status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT ? 'success' : 'warning'}()
                        ->title($status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT ? 'Reset link sent' : 'Could not send the link right now')
                        ->send();
                }),
            CompanyUserResource::removeAction()->after(fn () => $this->redirect(CompanyUserResource::getUrl())),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $membership = app(CompanyMembership::class)->membership($this->record, (int) auth()->user()->company_id);
        $data['company_level'] = $membership->user_type ?? 'member';
        $data['company_role_ids'] = Role::whereIn('id', json_decode($membership->role_ids ?? '[]', true))
            ->where('company_id', auth()->user()->company_id)->pluck('id')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $service = app(CompanyMembership::class);
        $companyId = (int) auth()->user()->company_id;

        // Never identity (name, email, password): only work details.
        $record->fill(array_intersect_key($data, array_flip(['job_title', 'department', 'phone'])))->save();

        if ($record->id !== auth()->id() && isset($data['company_level'])) {
            $level = $data['company_level'];
            $roles = $service->rolesForLevel($level, $companyId, $data['company_role_ids'] ?? []);
            $service->grant($record, $companyId, $level, $roles);
        }

        return $record;
    }
}
