<?php

namespace App\Filament\App\Pages;

use App\Services\CompanyMembership;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Spatie\Permission\Models\Role;

/**
 * Setup → Access levels (company admins).
 *
 * Lets a company customize the display name, description, and optional default
 * custom roles for each of the 5 base access levels (company_admin, manager,
 * technician, member, external). The 5 internal keys never change so tenancy
 * and security rules stay intact.
 */
class AccessLevelsPage extends Page
{
    use \App\Filament\Concerns\CompanyAdminOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|\UnitEnum|null $navigationGroup = 'Setup';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Access levels';

    protected static ?string $title = 'Access levels';

    protected static ?string $slug = 'settings/access-levels';

    protected string $view = 'filament.app.pages.access-levels';

    public ?array $data = [];

    public function mount(): void
    {
        $company = auth()->user()->company;
        $service = app(CompanyMembership::class);
        $levels = CompanyMembership::levelsFor($company);

        $state = [];
        foreach ($levels as $key => [$label, $description]) {
            $state[$key] = [
                'label' => $label,
                'description' => $description,
                'role_ids' => $service->defaultRoleIdsFor($key, $company),
            ];
        }

        $this->form->fill($state);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')
                ->label('Restore defaults')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Reset all access level names, descriptions and default roles back to the built-in defaults. People already in your company keep their current roles.')
                ->action(function (): void {
                    $company = auth()->user()?->company;
                    abort_unless($company, 403);
                    app(CompanyMembership::class)->saveLevels($company, []);
                    $this->mount();
                    Notification::make()->success()->title('Defaults restored')->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $companyId = auth()->user()?->company_id;
        $customRoles = Role::where('company_id', $companyId)->orderBy('name')->pluck('name', 'id')->all();

        $sections = [];
        foreach (CompanyMembership::LEVELS as $key => [$defaultLabel, $defaultDesc]) {
            $fields = [
                Forms\Components\TextInput::make("{$key}.label")
                    ->label('Name')
                    ->placeholder($defaultLabel)
                    ->required()
                    ->maxLength(80),
                Forms\Components\TextInput::make("{$key}.description")
                    ->label('Description')
                    ->placeholder($defaultDesc)
                    ->required()
                    ->maxLength(255)
                    ->columnSpan(2),
            ];

            if ($customRoles !== []) {
                $fields[] = Forms\Components\Select::make("{$key}.role_ids")
                    ->label('Default custom roles (optional)')
                    ->multiple()
                    ->options($customRoles)
                    ->searchable()
                    ->helperText('Automatically attached when someone is given this level in your company.')
                    ->columnSpanFull();
            }

            $sections[] = Section::make($defaultLabel)
                ->description("Internal key: {$key}")
                ->schema($fields)
                ->columns(3)
                ->compact();
        }

        return $schema->statePath('data')->components($sections);
    }

    public function save(): void
    {
        $company = auth()->user()?->company;
        abort_unless($company, 403);
        $state = $this->form->getState();
        app(CompanyMembership::class)->saveLevels($company, $state);
        Notification::make()->success()->title('Access levels saved')->send();
    }
}
