<?php

namespace App\Filament\App\Resources\CompanyUserResource\Pages;

use App\Filament\App\Resources\CompanyUserResource;
use App\Services\CompanyMembership;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

/**
 * Edits the person's membership in THIS company (level + company roles)
 * and — only for accounts not shared with another company — their identity.
 */
class EditCompanyUser extends \Filament\Resources\Pages\EditRecord
{
    protected static string $resource = CompanyUserResource::class;

    protected function getHeaderActions(): array
    {
        return [CompanyUserResource::removeAction()->after(fn () => $this->redirect(CompanyUserResource::getUrl()))];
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

        // Identity fields: never for accounts shared with another company.
        $identity = $service->isShared($record) ? [] : array_intersect_key($data, array_flip(['name', 'email', 'password']));
        $record->fill($identity + array_intersect_key($data, array_flip(['job_title', 'department', 'phone'])))->save();

        if ($record->id !== auth()->id() && isset($data['company_level'])) {
            $level = $data['company_level'];
            $roles = $service->rolesForLevel($level, $companyId, $data['company_role_ids'] ?? []);
            $service->grant($record, $companyId, $level, $roles);
        }

        return $record;
    }
}
