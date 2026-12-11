<?php

namespace App\Filament\App\Pages\Auth;

use App\Filament\Concerns\SecureLogin;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;

class Login extends BaseLogin
{
    use SecureLogin {
        authenticate as secureAuthenticate;
    }

    public function mount(): void
    {
        if (Filament::auth()->user()?->isSuperAdmin()) {
            redirect()->to(Filament::getPanel('admin')->getUrl());

            return;
        }

        parent::mount();
    }

    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();
        $email = strtolower($data['email'] ?? '');
        $user = $email !== '' ? User::where('email', $email)->first() : null;

        if (! $user?->isSuperAdmin()) {
            return $this->secureAuthenticate();
        }

        // Temporarily evaluate panel access against the admin panel so super_admin
        // accounts without a company_id can still authenticate here and land on /admin.
        $previousPanel = Filament::getCurrentPanel();
        Filament::setCurrentPanel('admin');

        try {
            $response = $this->secureAuthenticate();
        } finally {
            Filament::setCurrentPanel($previousPanel);
        }

        if ($response === null) {
            return null;
        }

        session()->forget('url.intended');

        return new class implements LoginResponse
        {
            public function toResponse($request)
            {
                return redirect()->to(Filament::getPanel('admin')->getUrl());
            }
        };
    }
}
