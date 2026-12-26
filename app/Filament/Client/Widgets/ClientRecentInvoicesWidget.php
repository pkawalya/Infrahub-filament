<?php

namespace App\Filament\Client\Widgets;

use App\Filament\Client\Resources\ClientInvoiceResource;
use App\Models\Invoice;
use App\Support\CurrencyHelper;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class ClientRecentInvoicesWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Recent Invoices';

    public static function canView(): bool
    {
        $settings = auth()->user()?->company?->settings['client_portal'] ?? [];

        return $settings['show_invoices'] ?? true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->getInvoicesQuery())
            ->columns([
                Tables\Columns\TextColumn::make('invoice_number')
                    ->label('Invoice #')
                    ->weight('bold')
                    ->color('primary'),

                Tables\Columns\TextColumn::make('cdeProject.name')
                    ->label('Project')
                    ->limit(28)
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? ucwords(str_replace('_', ' ', $state)) : '—')
                    ->color(fn (?string $state): string => match ($state) {
                        'sent' => 'info',
                        'partially_paid' => 'warning',
                        'paid' => 'success',
                        'overdue' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total')
                    ->formatStateUsing(CurrencyHelper::formatter())
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('amount_paid')
                    ->label('Paid')
                    ->formatStateUsing(CurrencyHelper::formatter()),

                Tables\Columns\TextColumn::make('due_date')
                    ->label('Due Date')
                    ->date('M d, Y')
                    ->placeholder('—')
                    ->color(fn (Invoice $record): ?string => $record->due_date?->isPast() && $record->status !== 'paid' ? 'danger' : null),
            ])
            ->recordUrl(fn (): string => ClientInvoiceResource::getUrl('index'))
            ->emptyStateHeading('No invoices issued yet')
            ->emptyStateDescription('Invoices issued for your projects will appear here.')
            ->emptyStateIcon('heroicon-o-banknotes')
            ->paginated(false)
            ->striped();
    }

    protected function getInvoicesQuery(): Builder
    {
        $user = auth()->user();

        if (! $user) {
            return Invoice::query()->whereRaw('1 = 0');
        }

        return Invoice::query()
            ->when($user->company_id, fn (Builder $query, $companyId) => $query->where('company_id', $companyId))
            ->where(function (Builder $query) use ($user) {
                $query->whereHas('cdeProject', function (Builder $q) use ($user) {
                    $q->whereHas('client', fn (Builder $c) => $c->where('user_id', $user->id));
                })->orWhereHas('cdeProject', function (Builder $q) use ($user) {
                    $q->whereHas('members', fn (Builder $m) => $m->where('users.id', $user->id));
                });
            })
            ->whereIn('status', ['sent', 'partially_paid', 'paid', 'overdue'])
            ->with(['cdeProject'])
            ->latest('issue_date')
            ->limit(6);
    }
}
