<?php

namespace App\Filament\Auth;

use App\Models\User;
use App\Support\TrustedDevice;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Illuminate\Contracts\Auth\Authenticatable;

/** The emailed sign-in code, not asked for again on a device the person chose to trust. */
class RememberedEmailAuthentication extends EmailAuthentication
{
    public const VERIFIED = 'email_code_verified';

    public function isEnabled(Authenticatable $user): bool
    {
        // Only while signing in: in the profile it is still "on".
        if (Filament::auth()->guest() && $user instanceof User && TrustedDevice::trusts($user)) {
            return false;
        }

        return parent::isEnabled($user);
    }

    /** Leaves a mark on this request: only a code that was right makes a device trusted. */
    public function verifyCode(string $code): bool
    {
        $right = parent::verifyCode($code);
        request()->attributes->set(self::VERIFIED, $right);

        return $right;
    }

    public function getChallengeFormComponents(Authenticatable $user): array
    {
        return [
            ...parent::getChallengeFormComponents($user),
            Checkbox::make('remember_device')
                ->label('Don\'t ask for a code on this device for '.TrustedDevice::DAYS.' days')
                ->helperText('Leave this off on a shared computer.'),
        ];
    }
}
