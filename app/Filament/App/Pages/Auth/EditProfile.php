<?php

namespace App\Filament\App\Pages\Auth;

use App\Console\Commands\SendActionDigest;
use App\Models\Setting;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Profile, plus how the person wants to hear about work waiting on them. */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
            Section::make('Notifications')
                ->description('Everything also appears under the bell. These choices are about email.')
                ->schema([
                    Forms\Components\Toggle::make('notify_action_email')
                        ->label('Email me when something needs my action')
                        ->helperText('Work assigned to you, approvals, reviews, reminders and overdue items.'),
                    Forms\Components\Toggle::make('notify_update_email')
                        ->label('Email me news about records I am involved in')
                        ->helperText('Comments, decisions and status changes.'),
                    Forms\Components\Select::make('digest_frequency')
                        ->label('Summary of everything waiting on me')
                        ->options(SendActionDigest::FREQUENCIES)->native(false)->required(),
                ]),
        ]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $id = $this->getUser()->getKey();

        return $data + [
            'notify_action_email' => (string) Setting::getUserValue('notify_action_email', '1', $id) !== '0',
            'notify_update_email' => (string) Setting::getUserValue('notify_update_email', '1', $id) !== '0',
            'digest_frequency' => (string) Setting::getUserValue('digest_frequency', 'weekly', $id),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $id = $this->getUser()->getKey();
        Setting::setUserValue('notify_action_email', ! empty($data['notify_action_email']) ? '1' : '0', 'notifications', $id);
        Setting::setUserValue('notify_update_email', ! empty($data['notify_update_email']) ? '1' : '0', 'notifications', $id);
        Setting::setUserValue('digest_frequency', array_key_exists($data['digest_frequency'] ?? '', SendActionDigest::FREQUENCIES) ? $data['digest_frequency'] : 'weekly', 'notifications', $id);
        unset($data['notify_action_email'], $data['notify_update_email'], $data['digest_frequency']);

        return $data;
    }
}
