<?php

namespace App\Providers\Filament;

use App\Filament\App\Pages\Dashboard;
use App\Filament\Auth\RememberedEmailAuthentication;
use App\Filament\Concerns\PanelStandards;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\FilamentUserSettings;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\SessionSecurity;
use App\Http\Middleware\ShareSaasLimits;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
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

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // Standardized design baseline — shared by all panels
        // (palette, font, dark mode, branding, full-width layout, SPA mode).
        return PanelStandards::apply($panel)
            ->default()
            ->id('app')
            ->path('app')
            ->login(\App\Filament\App\Pages\Auth\Login::class)
            // Registration disabled — users are created by company/super admins only
            ->passwordReset()
            ->emailVerification()
            ->profile(\App\Filament\App\Pages\Auth\EditProfile::class)
            ->multiFactorAuthentication(
                RememberedEmailAuthentication::make()
                    ->codeExpiryMinutes(10)
                    ->codeNotification(\App\Notifications\VerifyEmailAuthenticationNotification::class),
            )
            ->brandName('InfraHub')
            ->topNavigation()
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\\Filament\\App\\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\\Filament\\App\\Pages')
            ->pages([
                Dashboard::class,
                \App\Filament\Pages\SystemSettings::class,
            ])
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\\Filament\\App\\Widgets')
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
                \App\Http\Middleware\EnsureActiveMembership::class,
                \App\Http\Middleware\BlockDuringCompanyRestore::class,
                FilamentUserSettings::class,
                CheckSubscription::class,
                ShareSaasLimits::class,
                ForcePasswordChange::class,
            ])
            // Also on every later request from an open page.
            ->authMiddleware([\App\Http\Middleware\KeepExternalPeopleInProjects::class], isPersistent: true)
            ->plugins([
                // Companies manage roles via Admin → Roles (CompanyRoleResource, company-scoped);
                // Shield's own screen stays reachable by URL but out of the menu and
                // out of global search (its roles are not company-scoped).
                FilamentShieldPlugin::make()->registerNavigation(false)->globallySearchable(false),
            ])
            ->userMenuItems([
                'ui-settings' => \Filament\Navigation\MenuItem::make()
                    ->label('UI Settings')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->url(fn () => \App\Filament\Pages\SystemSettings::getUrl())
                    ->sort(2),
                'active-sessions' => \Filament\Navigation\MenuItem::make()
                    ->label('Active Sessions')
                    ->icon('heroicon-o-computer-desktop')
                    ->url(fn () => \App\Filament\App\Pages\ActiveSessions::getUrl())
                    ->sort(3),
                'manage-plan' => \Filament\Navigation\MenuItem::make()
                    ->label(function () {
                        $company = auth()->user()?->company;
                        if (! $company?->subscription) {
                            return 'Manage Plan';
                        }
                        $planName = $company->subscription->name;
                        if ($company->subscription_expires_at?->isFuture()) {
                            $days = (int) now()->diffInDays($company->subscription_expires_at);

                            return "{$planName} · Renews in {$days}d";
                        }

                        return $planName;
                    })
                    ->icon('heroicon-o-arrow-trending-up')
                    ->url(fn () => \App\Filament\App\Pages\UpgradePlan::getUrl())
                    ->visible(fn () => (bool) auth()->user()?->canManageCompany())
                    ->sort(1),
            ])
            // Menu order. Each group stays short enough to scan at a glance:
            // day-to-day work first, company setup and administration last.
            ->navigationGroups([
                'Dashboard',
                'Projects',
                'Site',
                'Commercial',
                'Setup',
                'Admin',
            ])
            ->globalSearch(\App\Filament\App\Support\JumpToSearchProvider::class)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchDebounce('300ms')
            ->renderHook(
                \Filament\View\PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn () => new \Illuminate\Support\HtmlString(view('filament.app.components.company-switcher')->render().view('filament.app.components.project-selector')->render()),
            )
            ->renderHook(
                \Filament\View\PanelsRenderHook::CONTENT_START,
                function () {
                    if (! auth()->check()) {
                        return '';
                    }

                    return view('filament.app.components.subscription-limit-banner');
                },
            )
            ->databaseNotifications()
            ->databaseTransactions()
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
                                        // Request background sync when SW is ready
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
            ->renderHook(
                \Filament\View\PanelsRenderHook::BODY_END,
                fn () => \App\Models\ProjectSuggestion::availableTo(auth()->user()) ? \Illuminate\Support\Facades\Blade::render('@livewire(\'floating-suggestion-box\')') : '',
            )
            // Project pages: project card above the project menu, and the menu group's colour.
            ->renderHook(
                \Filament\View\PanelsRenderHook::PAGE_SUB_NAVIGATION_SIDEBAR_BEFORE,
                fn () => view('filament.app.components.project-card'),
                scopes: \App\Filament\App\Resources\CdeProjectResource::class,
            )
            ->renderHook(
                \Filament\View\PanelsRenderHook::PAGE_START,
                fn () => view('filament.app.components.project-accent'),
                scopes: \App\Filament\App\Resources\CdeProjectResource::class,
            )
            ->viteTheme('resources/css/filament/app/theme.css');
    }
}
