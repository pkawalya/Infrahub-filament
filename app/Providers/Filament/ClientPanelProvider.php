<?php

namespace App\Providers\Filament;

use App\Filament\Auth\RememberedEmailAuthentication;
use App\Filament\Concerns\PanelStandards;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\SessionSecurity;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class ClientPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // Standardized design baseline — shared by all panels
        // (palette, font, dark mode, branding, full-width layout, SPA mode).
        return PanelStandards::apply($panel)
            ->id('client')
            ->path('client')
            ->login(\App\Filament\Client\Pages\Auth\Login::class)
            ->passwordReset()
            ->emailVerification()
            ->profile()
            ->multiFactorAuthentication(
                RememberedEmailAuthentication::make()
                    ->codeExpiryMinutes(10)
                    ->codeNotification(\App\Notifications\VerifyEmailAuthenticationNotification::class),
            )
            ->brandName('InfraHub — Client Portal')
            ->discoverResources(in: app_path('Filament/Client/Resources'), for: 'App\\Filament\\Client\\Resources')
            ->discoverPages(in: app_path('Filament/Client/Pages'), for: 'App\\Filament\\Client\\Pages')
            ->discoverWidgets(in: app_path('Filament/Client/Widgets'), for: 'App\\Filament\\Client\\Widgets')
            ->pages([
                \App\Filament\Client\Pages\Dashboard::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                SessionSecurity::class,
                \App\Http\Middleware\BlockDuringCompanyRestore::class,
                ForcePasswordChange::class,
            ])
            ->databaseNotifications()
            ->renderHook(
                \Filament\View\PanelsRenderHook::HEAD_END,
                fn () => new \Illuminate\Support\HtmlString('
                    <link rel="manifest" href="/manifest.json?v=3">
                    <meta name="theme-color" content="#1d4ed8">
                    <meta name="apple-mobile-web-app-capable" content="yes">
                    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
                    <meta name="apple-mobile-web-app-title" content="InfraHub">
                    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=3">
                    <link rel="stylesheet" href="/css/offline.css">
                '),
            )
            ->renderHook(
                \Filament\View\PanelsRenderHook::BODY_END,
                fn () => new \Illuminate\Support\HtmlString('
                    <script data-navigate-once src="/js/offline-db.js?v=3"></script>
                    <script data-navigate-once src="/js/offline-ui.js?v=3"></script>
                    <script>
                        if ("serviceWorker" in navigator) {
                            window.addEventListener("load", () => {
                                navigator.serviceWorker.register("/sw.js")
                                    .then(reg => {
                                        console.log("SW registered:", reg.scope);
                                        if ("sync" in reg) {
                                            reg.sync.register("infrahub-sync").catch(() => {});
                                        }
                                    })
                                    .catch(err => console.warn("SW registration failed:", err));
                            });
                        }
                    </script>
                '),
            )
            ->renderHook(
                \Filament\View\PanelsRenderHook::BODY_END,
                fn () => view('components.pwa-install-prompt'),
            )
            ->viteTheme('resources/css/filament/client/theme.css');
    }
}
