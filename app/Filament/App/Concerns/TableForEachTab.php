<?php

namespace App\Filament\App\Concerns;

use Filament\Tables\Concerns\InteractsWithTable;

/**
 * For pages whose table depends on $activeTab. Filament builds the table before
 * the click on a tab is handled, and remembers filters, search, sort and columns
 * per page. So on its own a click still shows the previous tab's table, and one
 * tab's filters act on another. Here every tab has its own table and memory.
 */
trait TableForEachTab
{
    use InteractsWithTable;

    public function updatedActiveTab(): void
    {
        $this->tableFilters = $this->tableDeferredFilters = $this->tableSort = null;
        $this->tableSearch = '';
        $this->tableColumnSearches = $this->tableColumns = [];
        $this->cachedDefaultTableColumnState = null;
        $this->cacheSchema('tableFiltersForm', null); // forget the previous tab's filter form

        // Build the table again as on opening the page, with what this tab remembers.
        $this->shouldMountInteractsWithTable = true;
        $this->bootedInteractsWithTable();
        $this->shouldMountInteractsWithTable = false;

        $this->resetPage();
        $this->deselectAllTableRecords();
        $this->flushCachedTableRecords();
    }

    private function tabSessionKey(string $what): string
    {
        return 'tables.'.md5($this::class.'|'.$this->activeTab)."_{$what}";
    }

    public function getTableFiltersSessionKey(): string
    {
        return $this->tabSessionKey('filters');
    }

    public function getTableSearchSessionKey(): string
    {
        return $this->tabSessionKey('search');
    }

    public function getTableColumnSearchesSessionKey(): string
    {
        return $this->tabSessionKey('column_search');
    }

    public function getTableSortSessionKey(): string
    {
        return $this->tabSessionKey('sort');
    }

    public function getTableColumnsSessionKey(): string
    {
        return $this->tabSessionKey('columns');
    }

    public function getHasReorderedTableColumnsSessionKey(): string
    {
        return $this->tabSessionKey('has_reordered_columns');
    }
}
