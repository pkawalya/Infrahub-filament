<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\ColorPalette;
use App\Support\ContentWidthOptions;
use BackedEnum;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class SystemSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Cog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $title = 'UI Settings';

    /** Personal preferences: in the App panel they live in the user (avatar) menu. */
    public static function shouldRegisterNavigation(): bool
    {
        return \Filament\Facades\Filament::getCurrentPanel()?->getId() !== 'app';
    }

    protected string $view = 'filament.pages.system-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $userId = auth()->id();

        $this->form->fill([
            'navigation_style' => Setting::getUserValue('filament_navigation_style', 'sidebar', $userId),
            'panel_color' => Setting::getUserValue('filament_primary_color', 'blue', $userId),
            'content_width' => Setting::getUserValue('filament_content_width', ContentWidthOptions::DEFAULT, $userId),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Hidden fields — actual UI is in the Blade view
                Hidden::make('navigation_style')->live()
                    ->afterStateUpdated(fn ($state) => $this->updateNavigationStyle($state)),
                Hidden::make('panel_color')->live()
                    ->afterStateUpdated(fn ($state) => $this->updateColorTheme($state)),
                Hidden::make('content_width')->live()
                    ->afterStateUpdated(fn ($state) => $this->updateContentWidth($state)),
            ])
            ->statePath('data');
    }

    protected function updateNavigationStyle(string $style): void
    {
        Setting::setUserValue('filament_navigation_style', $style, 'ui', auth()->id());

        $this->dispatch('navigation-style-updated', style: $style);

        Notification::make()
            ->title('Navigation Updated')
            ->body($style === 'top'
                ? 'Switched to top navigation. Reloading...'
                : 'Switched to sidebar navigation. Reloading...')
            ->success()
            ->send();
    }

    protected function updateColorTheme(string $color): void
    {
        Setting::setUserValue('filament_primary_color', $color, 'ui', auth()->id());

        $this->applyColorChange($color);

        $this->dispatch('color-theme-updated', color: $color);

        $label = ColorPalette::options()[$color] ?? $color;

        Notification::make()
            ->title('Color Theme Updated')
            ->body("Changed to {$label}. Reloading...")
            ->success()
            ->send();
    }

    protected function updateContentWidth(string $width): void
    {
        $validWidths = array_keys(ContentWidthOptions::options());
        if (! in_array($width, $validWidths)) {
            $width = ContentWidthOptions::DEFAULT;
        }

        Setting::setUserValue('filament_content_width', $width, 'ui', auth()->id());

        $this->dispatch('content-width-updated', width: $width);

        $label = ContentWidthOptions::options()[$width] ?? $width;

        Notification::make()
            ->title('Content Width Updated')
            ->body("Changed to {$label}. Reloading...")
            ->success()
            ->send();
    }

    protected function applyColorChange(string $colorName): void
    {
        FilamentColor::register([
            'primary' => ColorPalette::constantFor($colorName),
        ]);
    }

    public function save(): void
    {
        $this->updateNavigationStyle($this->data['navigation_style']);
        $this->updateColorTheme($this->data['panel_color']);
        $this->updateContentWidth($this->data['content_width']);

        Notification::make()
            ->title('Settings Saved Successfully')
            ->body('Preferences saved. Reloading to apply...')
            ->success()
            ->send();

        $this->dispatch('settings-saved');
    }
}
