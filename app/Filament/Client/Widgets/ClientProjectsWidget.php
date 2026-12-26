<?php

namespace App\Filament\Client\Widgets;

use App\Filament\Client\Resources\ClientProjectResource;
use App\Models\CdeProject;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class ClientProjectsWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Your Projects';

    public static function canView(): bool
    {
        $settings = auth()->user()?->company?->settings['client_portal'] ?? [];

        return $settings['show_projects'] ?? true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->getProjectsQuery())
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Project')
                    ->searchable()
                    ->icon('heroicon-m-building-office-2')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('code')
                    ->label('Code')
                    ->badge()
                    ->color('primary')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? ucwords(str_replace('_', ' ', $state)) : '—')
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'completed' => 'info',
                        'on_hold' => 'warning',
                        'planning' => 'primary',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('manager.name')
                    ->label('Project Manager')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('start_date')
                    ->label('Start Date')
                    ->date('M d, Y')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('end_date')
                    ->label('Target Completion')
                    ->date('M d, Y')
                    ->placeholder('—'),
            ])
            ->recordUrl(fn (CdeProject $record): string => ClientProjectResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No projects assigned yet')
            ->emptyStateDescription('Projects linked to your client account will appear here.')
            ->emptyStateIcon('heroicon-o-building-office')
            ->paginated(false)
            ->striped();
    }

    protected function getProjectsQuery(): Builder
    {
        $user = auth()->user();

        if (! $user) {
            return CdeProject::query()->whereRaw('1 = 0');
        }

        return CdeProject::query()
            ->when($user->company_id, fn (Builder $query, $companyId) => $query->where('company_id', $companyId))
            ->where(function (Builder $query) use ($user) {
                $query->whereHas('client', fn (Builder $q) => $q->where('user_id', $user->id))
                    ->orWhereHas('members', fn (Builder $q) => $q->where('users.id', $user->id));
            })
            ->with(['manager'])
            ->latest('updated_at')
            ->limit(8);
    }
}
