<?php

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║            INFRAHUB PANEL DESIGN STANDARDS                      ║
 * ║            ───────────────────────────────────                  ║
 * ║  Single source of truth for the visual baseline shared by       ║
 * ║  every Filament panel (App, Admin, Client).                     ║
 * ║                                                                ║
 * ║  Any panel-level design decision (colors, font, width,         ║
 * ║  branding, dark mode) belongs HERE — never inside an            ║
 * ║  individual PanelProvider. This guarantees the app looks        ║
 * ║  and behaves identically everywhere.                           ║
 * ╚══════════════════════════════════════════════════════════════════╝
 */

namespace App\Filament\Concerns;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;

class PanelStandards
{
    /**
     * InfraHub identity blue (Aconex-style professional blue).
     * Used as the primary color on every panel.
     */
    public const BRAND_PRIMARY_HEX = '#1d4ed8';

    /**
     * Apply the standardized design baseline to a panel.
     *
     * Call first inside `panel(Panel $panel)` of every PanelProvider,
     * then layer panel-specific configuration (id, path, login, ...) on top.
     */
    public static function apply(Panel $panel): Panel
    {
        return $panel
            // ── Palette: one palette everywhere ─────────────────────
            ->colors([
                'primary' => Color::hex(self::BRAND_PRIMARY_HEX),
                'danger' => Color::Rose,
                'gray' => Color::Slate,
                'info' => Color::Sky,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
            ])
            // Inter is served from our own server (Filament ships it under
            // /fonts/filament). No external font CDN: the CSP blocks it anyway.
            ->font('Inter', provider: \Filament\FontProviders\LocalFontProvider::class)
            ->darkMode(true)
            ->favicon(asset('favicon.png'))
            ->brandLogo(asset('logo/infrahub-logo-light.png'))
            ->darkModeBrandLogo(asset('logo/infrahub-logo-dark.png'))
            ->brandLogoHeight('2.5rem')
            // ── Layout: content always spans 100% of available width ──
            ->maxContentWidth(Width::Full)
            // ── Sign-in and password pages: drawing beside the form ───
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_START,
                fn () => view('filament.auth.side'),
                scopes: [
                    \App\Filament\App\Pages\Auth\Login::class,
                    \App\Filament\Admin\Pages\Auth\Login::class,
                    \App\Filament\Client\Pages\Auth\Login::class,
                    RequestPasswordReset::class,
                    ResetPassword::class,
                ],
            )
            // ── Speed: SPA-mode navigation everywhere, and start loading a
            //    page when the pointer rests on its link (prefetch), so the
            //    click itself feels instant. ───────────────────────────
            ->spa(hasPrefetching: true);
    }
}
