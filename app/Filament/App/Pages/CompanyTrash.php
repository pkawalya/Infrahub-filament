<?php

namespace App\Filament\App\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CompanyTrash extends Page
{
    use \App\Filament\Concerns\CompanyAdminOnly;

    protected string $view = 'filament.app.pages.company-trash';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-trash';

    protected static ?string $navigationLabel = 'Trash';

    protected static string|\UnitEnum|null $navigationGroup = 'Admin';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Company Trash';

    /** Active type filter tab */
    public string $activeType = 'all';

    /** Search query */
    public string $search = '';

    // ─── Model Registry ──────────────────────────────────────────

    /**
     * All model classes that support SoftDeletes and belong to a company.
     * Each entry: [ 'label' => string, 'model' => FQCN, 'labelField' => string, 'icon' => string ]
     */
    public static function modelRegistry(): array
    {
        return [
            'assets' => ['label' => 'Assets',               'model' => \App\Models\Asset::class,               'labelField' => 'name',                'icon' => 'heroicon-o-cube'],
            'change_orders' => ['label' => 'Change Orders',        'model' => \App\Models\ChangeOrder::class,         'labelField' => 'title',               'icon' => 'heroicon-o-document-plus'],
            'clients' => ['label' => 'Clients',              'model' => \App\Models\Client::class,              'labelField' => 'name',                'icon' => 'heroicon-o-user-group'],
            'contracts' => ['label' => 'Contracts',            'model' => \App\Models\Contract::class,            'labelField' => 'title',               'icon' => 'heroicon-o-document-text'],
            'crew_attendance' => ['label' => 'Crew Attendance',      'model' => \App\Models\CrewAttendance::class,      'labelField' => 'site_location',       'icon' => 'heroicon-o-clock'],
            'daily_site_diaries' => ['label' => 'Daily Site Diaries',   'model' => \App\Models\DailySiteDiary::class,      'labelField' => 'diary_date',          'icon' => 'heroicon-o-calendar-days'],
            'drawings' => ['label' => 'Drawings',             'model' => \App\Models\Drawing::class,             'labelField' => 'title',               'icon' => 'heroicon-o-map'],
            'equipment_allocations' => ['label' => 'Equipment Allocations', 'model' => \App\Models\EquipmentAllocation::class, 'labelField' => 'notes',               'icon' => 'heroicon-o-wrench'],
            'equipment_fuel_logs' => ['label' => 'Equipment Fuel Logs',  'model' => \App\Models\EquipmentFuelLog::class,    'labelField' => 'supplier',            'icon' => 'heroicon-o-fire'],
            'grns' => ['label' => 'Goods Received',       'model' => \App\Models\GoodsReceivedNote::class,   'labelField' => 'grn_number',          'icon' => 'heroicon-o-inbox-arrow-down'],
            'invoices' => ['label' => 'Invoices',             'model' => \App\Models\Invoice::class,             'labelField' => 'invoice_number',      'icon' => 'heroicon-o-receipt-percent'],
            'purchase_orders' => ['label' => 'Purchase Orders',      'model' => \App\Models\PurchaseOrder::class,       'labelField' => 'po_number',           'icon' => 'heroicon-o-shopping-cart'],
            'quotations' => ['label' => 'Quotations',           'model' => \App\Models\Quotation::class,           'labelField' => 'quotation_number',        'icon' => 'heroicon-o-clipboard-document-list'],
            'safety_incidents' => ['label' => 'Safety Incidents',     'model' => \App\Models\SafetyIncident::class,      'labelField' => 'title',               'icon' => 'heroicon-o-exclamation-triangle'],
            'stock_transfers' => ['label' => 'Stock Transfers',      'model' => \App\Models\StockTransfer::class,       'labelField' => 'transfer_number',           'icon' => 'heroicon-o-arrows-right-left'],
            'subcontractors' => ['label' => 'Subcontractors',       'model' => \App\Models\Subcontractor::class,       'labelField' => 'name',                'icon' => 'heroicon-o-building-storefront'],
            'suppliers' => ['label' => 'Suppliers',            'model' => \App\Models\Supplier::class,            'labelField' => 'name',                'icon' => 'heroicon-o-truck'],
            'tasks' => ['label' => 'Tasks',                'model' => \App\Models\Task::class,                'labelField' => 'title',               'icon' => 'heroicon-o-clipboard-document-check'],
            'work_orders' => ['label' => 'Work Orders',          'model' => \App\Models\WorkOrder::class,           'labelField' => 'title',               'icon' => 'heroicon-o-wrench-screwdriver'],
        ];
    }

    // ─── Data Loading ─────────────────────────────────────────────

    private function cid(): int
    {
        return auth()->user()->company_id;
    }

    /**
     * Load all (or filtered) trashed records, returning a flat collection of items.
     * Each item has: type, type_key, label, deleted_at, id, icon
     */
    public function getTrashedItems(): Collection
    {
        $cid = $this->cid();
        $registry = static::modelRegistry();
        $results = collect();

        foreach ($registry as $typeKey => $meta) {
            if ($this->activeType !== 'all' && $this->activeType !== $typeKey) {
                continue;
            }

            /** @var \Illuminate\Database\Eloquent\Model $model */
            $model = $meta['model'];
            $table = (new $model)->getTable();

            // Skip gracefully if the table hasn't been migrated yet
            if (! Schema::hasTable($table)) {
                continue;
            }

            $labelField = $meta['labelField'];
            $query = $model::onlyTrashed()->where('company_id', $cid);

            if ($this->search !== '') {
                $query->where($labelField, 'like', '%'.$this->search.'%');
            }

            $records = $query->select(['id', $labelField, 'deleted_at'])->get();

            foreach ($records as $record) {
                $results->push([
                    'id' => $record->id,
                    'type_key' => $typeKey,
                    'type_label' => $meta['label'],
                    'icon' => $meta['icon'],
                    'label' => $record->{$labelField} ?? "#{$record->id}",
                    'deleted_at' => $record->deleted_at,
                ]);
            }
        }

        return $results->sortByDesc('deleted_at')->values();
    }

    /**
     * Get counts per type for the tab badges.
     */
    public function getTypeCounts(): array
    {
        $cid = $this->cid();
        $counts = ['all' => 0];

        foreach (static::modelRegistry() as $typeKey => $meta) {
            $model = $meta['model'];
            $table = (new $model)->getTable();
            if (! Schema::hasTable($table)) {
                $counts[$typeKey] = 0;

                continue;
            }
            $count = $model::onlyTrashed()->where('company_id', $cid)->count();
            $counts[$typeKey] = $count;
            $counts['all'] += $count;
        }

        return $counts;
    }

    // ─── Actions ──────────────────────────────────────────────────

    /** Restore a single record */
    public function restore(string $typeKey, int $id): void
    {
        \Illuminate\Support\Facades\Cache::forget('trash-badge:'.auth()->user()?->company_id);
        $meta = static::modelRegistry()[$typeKey] ?? null;
        if (! $meta) {
            return;
        }

        $record = $meta['model']::onlyTrashed()->where('company_id', $this->cid())->find($id);
        if (! $record) {
            return;
        }

        $record->restore();

        Notification::make()
            ->title("{$meta['label']} restored successfully")
            ->success()
            ->send();
    }

    /** Permanently delete a single record */
    public function forceDelete(string $typeKey, int $id): void
    {
        \Illuminate\Support\Facades\Cache::forget('trash-badge:'.auth()->user()?->company_id);
        $meta = static::modelRegistry()[$typeKey] ?? null;
        if (! $meta) {
            return;
        }

        $record = $meta['model']::onlyTrashed()->where('company_id', $this->cid())->find($id);
        if (! $record) {
            return;
        }

        $record->forceDelete();

        Notification::make()
            ->title("{$meta['label']} permanently deleted")
            ->warning()
            ->send();
    }

    /** Restore ALL trashed records for the current company */
    public function restoreAll(): void
    {
        \Illuminate\Support\Facades\Cache::forget('trash-badge:'.auth()->user()?->company_id);
        $cid = $this->cid();
        $total = 0;

        foreach (static::modelRegistry() as $typeKey => $meta) {
            if ($this->activeType !== 'all' && $this->activeType !== $typeKey) {
                continue;
            }
            $model = $meta['model'];
            if (! Schema::hasTable((new $model)->getTable())) {
                continue;
            }
            $count = $model::onlyTrashed()->where('company_id', $cid)->count();
            $model::onlyTrashed()->where('company_id', $cid)->restore();
            $total += $count;
        }

        Notification::make()
            ->title("{$total} record(s) restored")
            ->success()
            ->send();
    }

    /** Permanently delete ALL trashed records for the current company */
    public function emptyTrash(): void
    {
        \Illuminate\Support\Facades\Cache::forget('trash-badge:'.auth()->user()?->company_id);
        $cid = $this->cid();
        $total = 0;

        foreach (static::modelRegistry() as $typeKey => $meta) {
            if ($this->activeType !== 'all' && $this->activeType !== $typeKey) {
                continue;
            }
            $model = $meta['model'];
            if (! Schema::hasTable((new $model)->getTable())) {
                continue;
            }
            $count = $model::onlyTrashed()->where('company_id', $cid)->count();
            $model::onlyTrashed()->where('company_id', $cid)->forceDelete();
            $total += $count;
        }

        Notification::make()
            ->title("{$total} record(s) permanently deleted")
            ->danger()
            ->send();
    }

    // ─── Header Actions ───────────────────────────────────────────

    protected function getHeaderActions(): array
    {
        return [
            Action::make('restoreAll')
                ->label('Restore All')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Restore All Trashed Records?')
                ->modalDescription('This will restore all items currently visible in the trash. Items will return to their original location.')
                ->action(fn () => $this->restoreAll()),

            Action::make('emptyTrash')
                ->label('Empty Trash')
                ->icon('heroicon-o-fire')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Permanently Delete All?')
                ->modalDescription('⚠️ This action CANNOT be undone. All trashed records will be permanently removed from the database.')
                ->modalSubmitActionLabel('Yes, empty trash')
                ->action(fn () => $this->emptyTrash()),
        ];
    }

    // ─── Navigation Badge ─────────────────────────────────────────

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->check()) {
            return null;
        }

        $cid = auth()->user()->company_id;

        // Counting 20 tables on every page load is wasteful for a badge: remember it briefly.
        $total = \Illuminate\Support\Facades\Cache::remember("trash-badge:{$cid}", 120, function () use ($cid) {
            $total = 0;
            foreach (static::modelRegistry() as $meta) {
                $model = $meta['model'];
                try {
                    $total += $model::onlyTrashed()->where('company_id', $cid)->count();
                } catch (\Illuminate\Database\QueryException) {
                    // table not migrated in this environment
                }
            }

            return $total;
        });

        return $total > 0 ? (string) $total : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }
}
