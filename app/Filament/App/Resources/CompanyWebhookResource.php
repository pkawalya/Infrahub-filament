<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\CompanyWebhookResource\Pages;
use App\Filament\Concerns\CompanyAdminOnly;
use App\Models\CompanyWebhook;
use App\Services\Webhooks\WebhookDispatcher;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompanyWebhookResource extends Resource
{
    use CompanyAdminOnly;

    protected static ?string $model = CompanyWebhook::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static string|\UnitEnum|null $navigationGroup = 'Admin';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Webhooks';

    protected static ?string $modelLabel = 'webhook';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('company_id', auth()->user()?->company_id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Endpoint')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->placeholder('e.g. ERP Integration')
                        ->required()
                        ->maxLength(255),

                    Forms\Components\TextInput::make('url')
                        ->label('Endpoint URL')
                        ->placeholder('https://hooks.example.com/infrahub')
                        ->url()
                        ->required()
                        ->maxLength(2048)
                        ->rule(static function (): \Closure {
                            return static function (string $attribute, mixed $value, \Closure $fail): void {
                                if (! is_string($value) || ! app(WebhookDispatcher::class)->isSafeUrl($value)) {
                                    $fail('The webhook URL must be a valid public HTTPS endpoint.');
                                }
                            };
                        }),

                    Forms\Components\Toggle::make('is_active')
                        ->label('Active')
                        ->default(true)
                        ->inline(false),

                    Forms\Components\TextInput::make('secret')
                        ->label('Signing Secret')
                        ->password()
                        ->revealable()
                        ->maxLength(128)
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->placeholder(fn (?CompanyWebhook $record): string => $record
                            ? 'Leave blank to keep existing secret'
                            : 'Auto-generated if left blank')
                        ->helperText('Used to sign requests via the X-InfraHub-Signature (HMAC-SHA256) header.'),
                ])
                ->columns(2)
                ->columnSpanFull(),

            Section::make('Subscribed Events')
                ->description('Choose which company events will trigger this webhook.')
                ->schema([
                    Forms\Components\CheckboxList::make('events')
                        ->hiddenLabel()
                        ->options(CompanyWebhook::EVENTS)
                        ->required()
                        ->columns(2),
                ])
                ->columnSpanFull(),

            Forms\Components\Hidden::make('company_id')
                ->default(fn () => auth()->user()?->company_id),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->color('primary'),

                Tables\Columns\TextColumn::make('url')
                    ->limit(45)
                    ->tooltip(fn (CompanyWebhook $record): string => $record->url)
                    ->copyable(),

                Tables\Columns\TextColumn::make('events')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => CompanyWebhook::EVENTS[$state] ?? $state)
                    ->color('info'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                Tables\Columns\TextColumn::make('last_status_code')
                    ->label('Last Status')
                    ->badge()
                    ->placeholder('—')
                    ->color(fn (?int $state): string => match (true) {
                        $state === null => 'gray',
                        $state >= 200 && $state < 300 => 'success',
                        default => 'danger',
                    }),

                Tables\Columns\TextColumn::make('last_triggered_at')
                    ->label('Last Triggered')
                    ->since()
                    ->placeholder('Never')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Actions\Action::make('ping')
                    ->label('Send Test Ping')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->action(function (CompanyWebhook $record): void {
                        $result = app(WebhookDispatcher::class)->ping($record);

                        if ($result['ok']) {
                            Notification::make()
                                ->title("Test ping succeeded (HTTP {$result['status']})")
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Test ping failed')
                                ->body($result['error'] ?? 'Unknown delivery error.')
                                ->danger()
                                ->send();
                        }
                    }),
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanyWebhooks::route('/'),
            'create' => Pages\CreateCompanyWebhook::route('/create'),
            'edit' => Pages\EditCompanyWebhook::route('/{record}/edit'),
        ];
    }
}
