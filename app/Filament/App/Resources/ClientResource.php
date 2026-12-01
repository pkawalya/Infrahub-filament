<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\ClientResource\Pages;
use App\Filament\Concerns\UIStandards;
use App\Models\Client;
use Filament\Actions;
use Filament\Forms;
use Filament\Infolists;
use Filament\Resources\Resource;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static ?string $recordTitleAttribute = 'name';

    /** Fields matched by the global search bar (Ctrl/⌘+K). */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'company_name', 'email'];
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'Commercial';

    protected static ?string $navigationLabel = 'Clients';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('company_id', auth()->user()?->company_id);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Client Information')->schema([
                Infolists\Components\TextEntry::make('name')
                    ->icon('heroicon-o-user'),
                Infolists\Components\TextEntry::make('email')
                    ->icon('heroicon-o-envelope')
                    ->copyable()
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('phone')
                    ->icon('heroicon-o-phone')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('company_name')
                    ->label('Company')
                    ->icon('heroicon-o-building-office')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('tax_id')
                    ->label('Tax ID')
                    ->placeholder('—'),
                Infolists\Components\IconEntry::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])->columns(2),

            Schemas\Components\Section::make('Address')->schema([
                Infolists\Components\TextEntry::make('address')
                    ->columnSpanFull()
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('city')->placeholder('—'),
                Infolists\Components\TextEntry::make('state')->placeholder('—'),
                Infolists\Components\TextEntry::make('country')->placeholder('—'),
                Infolists\Components\TextEntry::make('postal_code')->placeholder('—'),
            ])->columns(2)->collapsible(),

            Schemas\Components\Section::make('Additional Information')->schema([
                Infolists\Components\TextEntry::make('notes')
                    ->columnSpanFull()
                    ->placeholder('No notes.'),
                Infolists\Components\TextEntry::make('created_at')
                    ->label('Client Since')
                    ->dateTime(UIStandards::DATETIME_FORMAT),
            ])->collapsible(),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make('Client Information')->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(255),
                Forms\Components\TextInput::make('email')
                    ->email()
                    ->maxLength(255)
                    ->required(fn (string $operation, $get) => $operation === 'create' && $get('create_portal_account'))
                    ->unique(table: 'users', column: 'email', ignoreRecord: true, modifyRuleUsing: fn ($rule, $get) => $get('create_portal_account') ? $rule : $rule->ignore(0))
                    ->helperText(fn ($get) => $get('create_portal_account') ? 'This email will be used for portal login.' : null),
                Forms\Components\TextInput::make('phone')->maxLength(50),
                Forms\Components\TextInput::make('company_name')->label('Company'),
                Forms\Components\TextInput::make('tax_id')->label('Tax ID'),
                Forms\Components\Toggle::make('is_active')->default(true),
            ])->columns(2),

            Schemas\Components\Section::make('Portal Access')
                ->description('Give this client access to the Client Portal where they can view their projects, invoices, and documents.')
                ->schema([
                    Forms\Components\Toggle::make('create_portal_account')
                        ->label('Create Portal Account')
                        ->helperText('A user account will be created and login credentials sent to the client\'s email.')
                        ->default(false)
                        ->live()
                        ->dehydrated(false),

                    Forms\Components\TextInput::make('portal_password')
                        ->label('Temporary Password')
                        ->password()
                        ->revealable()
                        ->default(fn () => \Illuminate\Support\Str::random(10))
                        ->helperText('The client will be asked to change this on first login.')
                        ->visible(fn ($get) => $get('create_portal_account'))
                        ->required(fn ($get) => $get('create_portal_account'))
                        ->dehydrated(false),
                ])
                ->collapsible()
                ->visible(fn (string $operation) => $operation === 'create'),

            Schemas\Components\Section::make('Address')->schema([
                Forms\Components\Textarea::make('address')->rows(2)->columnSpanFull(),
                Forms\Components\TextInput::make('city'),
                Forms\Components\TextInput::make('state'),
                Forms\Components\TextInput::make('country'),
                Forms\Components\TextInput::make('postal_code'),
            ])->columns(2)->collapsible(),

            Schemas\Components\Section::make('Notes')->schema([
                Forms\Components\Textarea::make('notes')->rows(3)->columnSpanFull(),
            ])->collapsible()->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('phone'),
                Tables\Columns\TextColumn::make('company_name')->label('Company')->searchable()->limit(UIStandards::LIMIT_NAME),
                Tables\Columns\TextColumn::make('work_orders_count')->counts('workOrders')->label('Work Orders'),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
                Tables\Columns\IconColumn::make('user_id')
                    ->label('Portal')
                    ->boolean()
                    ->getStateUsing(fn ($record) => ! empty($record->user_id))
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('gray'),
                Tables\Columns\TextColumn::make('created_at')->dateTime(UIStandards::DATETIME_FORMAT)->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active'),
            ])
            ->actions([
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
            ])
            ->bulkActions([
                Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'view' => Pages\ViewClient::route('/{record}'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
        ];
    }
}
