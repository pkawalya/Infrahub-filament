<?php

namespace App\Filament\Auth;

use Closure;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Forms\Components\OneTimeCodeInput;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The emailed sign-in code, good only for the person it was sent to.
 *
 * Filament keeps one code per browser session and does not say whose it is, so a
 * code sent to one account would also open another whose password is known.
 */
class BoundEmailAuthentication extends EmailAuthentication
{
    /** Request attribute: id of the person whose code was right in this request. */
    public const VERIFIED = 'email_code_verified_for';

    private const RECIPIENT = 'email_code_recipient';

    public function sendCode(HasEmailAuthentication $user): bool
    {
        $sent = parent::sendCode($user);
        if ($sent) {
            session()->put(self::RECIPIENT, (string) $user->getAuthIdentifier());
        }

        return $sent;
    }

    public function verifyCode(string $code): bool
    {
        request()->attributes->remove(self::VERIFIED);
        $recipient = session(self::RECIPIENT);

        // Signed in already (profile): it has to be your own code.
        if (blank($recipient) || (auth()->check() && $recipient !== (string) auth()->id()) || ! parent::verifyCode($code)) {
            return false;
        }
        request()->attributes->set(self::VERIFIED, $recipient);

        return true;
    }

    public static function verifiedFor(Authenticatable $user): bool
    {
        return request()->attributes->get(self::VERIFIED) === (string) $user->getAuthIdentifier();
    }

    public function getChallengeFormComponents(Authenticatable $user): array
    {
        $components = parent::getChallengeFormComponents($user);
        foreach ($components as $component) {
            if ($component instanceof OneTimeCodeInput) {
                // Runs after Filament's own rule, which calls verifyCode().
                $component->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (! static::verifiedFor($user)) {
                        $fail(__('filament-panels::auth/multi-factor/email/provider.login_form.code.messages.invalid'));
                    }
                });
            }
        }

        return $components;
    }
}
