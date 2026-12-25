<x-filament-panels::page>
    {{-- Heroicon SVG helpers (inline, 16px default) --}}
    @php
        $ico = fn($path, $size = 16) => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:' . $size . 'px;height:' . $size . 'px;display:inline-block;vertical-align:middle"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '" /></svg>';
        // Standard Heroicons (outline)
        $iCube = $ico('M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9');
        $iTag = $ico('M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z M6 6h.008v.008H6V6z');
        $iStore = $ico('M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z');
        $iCart = $ico('M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z');
        $iInbox = $ico('M9 3.75H6.912a2.25 2.25 0 00-2.15 1.588L2.35 13.177a2.25 2.25 0 00-.1.661V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18v-4.162c0-.224-.034-.447-.1-.661L19.238 5.338a2.25 2.25 0 00-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 012.012 1.244l.256.512a2.25 2.25 0 002.013 1.244h3.218a2.25 2.25 0 002.013-1.244l.256-.512a2.25 2.25 0 012.013-1.244h3.859');
        $iClipboard = $ico('M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15a2.25 2.25 0 012.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z');
        $iArrows = $ico('M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5');
        $iScale = $ico('M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0012 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 01-2.031.352 5.988 5.988 0 01-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 01-2.031.352 5.989 5.989 0 01-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971z');
        $iPlus = $ico('M12 4.5v15m7.5-7.5h-15');
        $iPencil = $ico('M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125');
        $iChart = $ico('M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z');
        $iWrench = $ico('M11.42 15.17l-5.1 5.1a2.121 2.121 0 01-3-3l5.1-5.1m3 3l6.172-6.171a2.121 2.121 0 00-3-3l-6.172 6.171m3 3l-3-3');
        $iBolt = $ico('M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z');
        $iWarn = $ico('M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z');
        $iTrash = $ico('M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0');
        $iSave = $ico('M17.593 3.322c1.1.128 1.907 1.077 1.907 2.185V21L12 17.25 4.5 21V5.507c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0111.186 0z');
        // Lifecycle icons
        $iEye = $ico('M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178zM15 12a3 3 0 11-6 0 3 3 0 016 0z');
        $iCheckout = $ico('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5'); // arrow-up-tray
        $iCheckin = $ico('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12M12 16.5V3'); // arrow-down-tray
        $iTransfer = $ico('M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5'); // arrows-right-left
        $iPause = $ico('M14.25 9v6m-4.5 0V9M21 12a9 9 0 11-18 0 9 9 0 0118 0z'); // pause-circle
        $iMapPin = $ico('M15 10.5a3 3 0 11-6 0 3 3 0 016 0z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z');
        $iClock = $ico('M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z');
        $iDots = $ico('M6.75 12a.75.75 0 11-1.5 0 .75.75 0 011.5 0zM12.75 12a.75.75 0 11-1.5 0 .75.75 0 011.5 0zM18.75 12a.75.75 0 11-1.5 0 .75.75 0 011.5 0z'); // ellipsis-horizontal
        $iTruck = $ico('M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12');
        $iRoute = $ico('M9 6.75V15m0-8.25a1.5 1.5 0 110 3 1.5 1.5 0 010-3zM9 15a1.5 1.5 0 100 3 1.5 1.5 0 000-3zm6-5.25V18m0-11.25a1.5 1.5 0 110 3 1.5 1.5 0 010-3zM15 18a1.5 1.5 0 100 3 1.5 1.5 0 000-3z');
        $iSignal = $ico('M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z');
        $iFloppy = $ico('M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z');
        $iSaveDoc = $ico('M9 3.75H6.912a2.25 2.25 0 00-2.15 1.588L2.35 13.177a2.25 2.25 0 00-.1.661V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18v-4.162c0-.224-.034-.447-.1-.661L19.238 5.338a2.25 2.25 0 00-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 012.012 1.244l.256.512a2.25 2.25 0 002.013 1.244h3.218a2.25 2.25 0 002.013-1.244l.256-.512a2.25 2.25 0 012.013-1.244h3.859');
    @endphp


    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    {{-- Low Stock Alert --}}
    @php $reorderItems = $this->getReorderAlerts(); @endphp
    @if($reorderItems->isNotEmpty())
        <div class="ih-errors" style="display:flex;align-items:center;gap:8px;margin:0">
            <svg style="width:16px;height:16px;flex-shrink:0;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
            <strong>{{ $reorderItems->count() }} item{{ $reorderItems->count() > 1 ? 's' : '' }} below reorder level:</strong>
            {{ $reorderItems->take(5)->pluck('name')->join(', ') }}{{ $reorderItems->count() > 5 ? '…' : '' }}
        </div>
    @endif

    {{-- ═══════════════ INVENTORY SUB-TABS ═══════════════ --}}
    @php $activeInventoryTab = $this->activeInventoryTab ?? 'products'; @endphp

    @php
        // 14 tabs in 4 groups: pick a group, then a tab inside it.
        $invTabs = [
            'products' => $iCube . ' Products', 'stores' => $iStore . ' Stores', 'stock_monitor' => $iSignal . ' Stock Monitor', 'assets' => $iTag . ' Assets',
            'requisitions' => $iClipboard . ' Requisitions', 'purchase_orders' => $iCart . ' Purchase Orders', 'grn' => $iInbox . ' Goods received',
            'issuances' => $iClipboard . ' Issuances', 'delivery_notes' => $iTruck . ' Delivery Notes', 'transfers' => $iArrows . ' Transfers', 'tracking' => $iRoute . ' Tracking',
            'adjustments' => $iScale . ' Adjustments', 'inv_reports' => $iSignal . ' Reports', 'audit_trail' => $iRoute . ' Audit Trail',
        ];
        $invGroups = [
            'Stock' => ['hint' => 'What we hold', 'tabs' => ['products', 'stores', 'stock_monitor', 'assets']],
            'Buying' => ['hint' => 'Request → order → receive', 'tabs' => ['requisitions', 'purchase_orders', 'grn']],
            'Moving' => ['hint' => 'Issue, deliver, transfer', 'tabs' => ['issuances', 'delivery_notes', 'transfers', 'tracking']],
            'Control' => ['hint' => 'Adjust, report, audit', 'tabs' => ['adjustments', 'inv_reports', 'audit_trail']],
        ];
        $activeGroup = collect($invGroups)->search(fn ($g) => in_array($activeInventoryTab, $g['tabs'], true)) ?: 'Stock';
    @endphp

    <div class="ih-groups" role="tablist" aria-label="Inventory areas">
        @foreach($invGroups as $group => $g)
            <button type="button" role="tab" aria-selected="{{ $activeGroup === $group ? 'true' : 'false' }}"
                wire:click="$set('activeInventoryTab', '{{ $g['tabs'][0] }}')" class="ih-group {{ $activeGroup === $group ? 'active' : '' }}">
                <b>{{ $group }}</b><small>{{ $g['hint'] }}</small>
            </button>
        @endforeach
    </div>

    <div class="mod-tabs" role="tablist" aria-label="{{ $activeGroup }}">
        @foreach($invGroups[$activeGroup]['tabs'] as $tab)
            <button type="button" role="tab" aria-selected="{{ $activeInventoryTab === $tab ? 'true' : 'false' }}"
                wire:click="$set('activeInventoryTab', '{{ $tab }}')" class="mod-tab {{ $activeInventoryTab === $tab ? 'active' : '' }}">
                {!! $invTabs[$tab] !!}
            </button>
        @endforeach
    </div>

    @php
        $canManage = $this->canOnProject('manage_stock');
        $canRequest = $this->canOnProject('create_record');
    @endphp
    @if($errors->any())
        <div class="ih-errors" role="alert" style="position:fixed;top:1rem;left:50%;transform:translateX(-50%);z-index:10001;">{{ $errors->first() }}</div>
    @endif

    {{-- ═══════════════ PRODUCTS TAB ═══════════════ --}}
    @if($activeInventoryTab === 'products')
        <div class="ih-bar">
@if($canManage)
            <button class="ih-btn" wire:click="$set('showProductModal', true)">
                {!! $iPlus !!} Add Product
            </button>
@endif
        </div>
        {{ $this->table }}
    @endif

    {{-- ═══════════════ STORES TAB ═══════════════ --}}
    @if($activeInventoryTab === 'stores')
        <div class="ih-bar">
@if($canManage)
            <button class="ih-btn" wire:click="$set('showStoreModal', true)">
                {!! $iPlus !!} Add Store / Warehouse
            </button>
@endif
        </div>

        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap:16px;">
            @forelse($this->getStores() as $store)
                <div class="ih-card" style="padding:16px">
                    <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                        <div class="inv-icon-box"
                            style="width:42px; height:42px; border-radius:10px; background:linear-gradient(135deg,#dbeafe,#e0e7ff); display:flex; align-items:center; justify-content:center; font-size:20px;">
                            {!! $ico('M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z', 32) !!}
                        </div>
                        <div>
                            <div style="font-weight:700; font-size:15px;">{{ $store->name }}</div>
                            <div style="font-size:11px; color:var(--ih-text-faint);">{{ $store->code ?? 'No code' }} ·
                                {{ $store->city ?? 'No city' }}
                            </div>
                        </div>
                        <span
                            style="margin-left:auto; padding:3px 10px; border-radius:99px; font-size:10px; font-weight:700;
                                                                                                                                                                                                                                                                                                                                                                                                                                                    {{ $store->is_active ? 'background:#dcfce7; color:#16a34a;' : 'background:#fee2e2; color:#ef4444;' }}">
                            {{ $store->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>

                    <div class="ih-grid-2">
                        <div><span class="ih-muted inv-label">Manager:</span>
                            <strong>{{ $store->manager?->name ?? '—' }}</strong>
                        </div>
                        <div><span class="ih-muted">Products:</span> <strong>{{ $store->stockLevels->count() }}</strong>
                        </div>
                        <div style="grid-column:1/-1;"><span class="ih-muted">Address:</span> {{ $store->address ?? '—' }}
                        </div>
                    </div>

                    <div class="inv-divider"
                        style="display:flex; gap:6px; margin-top:12px; padding-top:10px; border-top:1px solid var(--ih-line);">
@if($canManage)
                        <button class="ih-btn ih-btn--ghost ih-btn--sm" wire:click="openEditStoreModal({{ $store->id }})">{!! $iPencil !!}
                            Edit</button>
@endif
                        <button class="ih-btn ih-btn--sm" wire:click="openStockMonitor({{ $store->id }})">{!! $iSignal !!}
                            Monitor</button>
                    </div>
                </div>
            @empty
                <div class="ih-empty" style="grid-column:1/-1">
                    <div style="margin-bottom:8px;color:var(--ih-text-faint)">
                        {!! $ico('M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z', 32) !!}
                    </div>
                    <div style="font-weight:600;">No Stores Yet</div>
                    <div style="font-size:13px;">Add your first store or warehouse to manage inventory locations.</div>
                </div>
            @endforelse
        </div>
    @endif

    {{-- ═══════════════ REQUISITIONS TAB ═══════════════ --}}
    @if($activeInventoryTab === 'requisitions')
        <div class="ih-bar">
            <p>Ask for materials here. Once approved, the store can issue them.</p>
            @if($canRequest)
                <button type="button" wire:click="initNewRequisition" class="ih-btn">{!! $iPlus !!} New requisition</button>
            @endif
        </div>

        <div class="ih-card ih-scroll">
            <table class="ih-table">
                <thead><tr><th>Number</th><th>For</th><th>Status</th><th>Needed by</th><th>Priority</th><th>Requested by</th><th>Store</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse($this->getRequisitions() as $req)
                        @php $tone = ['pending' => 'warning', 'approved' => 'success', 'partially_issued' => 'info', 'issued' => 'info', 'rejected' => 'danger'][$req->status] ?? 'gray'; @endphp
                        <tr wire:key="req-{{ $req->id }}">
                            <td style="font-weight:600">{{ $req->requisition_number }}</td>
                            <td>{{ $req->purpose ?: '—' }}
                                <div class="ih-muted">{{ $req->items->map(fn ($i) => $i->quantity_requested.' × '.($i->product?->name ?? 'item'))->take(2)->join(', ') }}{{ $req->items->count() > 2 ? ' +'.($req->items->count() - 2).' more' : '' }}</div>
                                @if($req->status === 'rejected' && $req->rejection_reason)<div class="ih-muted">Reason: {{ $req->rejection_reason }}</div>@endif
                            </td>
                            <td><span class="ih-chip ih-chip--{{ $tone }}">{{ $req->status === 'pending' ? 'Waiting for approval' : (\App\Models\MaterialRequisition::$statuses[$req->status] ?? $req->status) }}</span></td>
                            <td>{{ $req->required_date?->format('d M Y') ?? '—' }}</td>
                            <td>@if(in_array($req->priority, ['high', 'urgent']))<span class="ih-chip ih-chip--danger">{{ ucfirst($req->priority) }}</span>@else{{ ucfirst($req->priority) }}@endif</td>
                            <td>{{ $req->requester?->name ?? '—' }}</td>
                            <td>{{ $req->warehouse?->name ?? 'Any' }}</td>
                            <td>
                                <div class="ih-actions">
                                    @if($req->status === 'pending' && $this->canDecide($req->requester_id))
                                        <button type="button" wire:click="mountAction('rejectRequisition', { id: {{ $req->id }} })" class="ih-btn ih-btn--ghost ih-btn--sm">Reject</button>
                                        <button type="button" wire:click="approveRequisition({{ $req->id }})" wire:confirm="Approve {{ $req->requisition_number }}?" class="ih-btn ih-btn--sm">Approve</button>
                                    @endif
                                    @if($canManage && in_array($req->status, ['approved', 'partially_issued']))
                                        <button type="button" wire:click="promptIssueRequisition({{ $req->id }})" class="ih-btn ih-btn--sm">Issue</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="ih-empty"><b>No requisitions yet</b>Request the materials your team needs from the store.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ═══════════════ PURCHASE ORDERS TAB ═══════════════ --}}
    @if($activeInventoryTab === 'purchase_orders')
        @include('filament.app.pages.modules.partials.steps', ['steps' => $this->getPOPipeline()])
        <div class="ih-bar">
@if($canManage)
            <button class="ih-btn" wire:click="initNewPO">
                {!! $iPlus !!} New Purchase Order
            </button>
@endif
        </div>
        {{ $this->table }}
    @endif

    {{-- ═══════════════ GRN TAB ═══════════════ --}}
    @if($activeInventoryTab === 'grn')
        <div class="ih-bar">
@if($canManage)
            <button class="ih-btn" wire:click="initNewGRN()">
                {!! $iInbox !!} Receive Goods
            </button>
@endif
        </div>

        <table class="ih-table">
            <thead>
                <tr>
                    <th>GRN #</th>
                    <th>PO Ref</th>
                    <th>Warehouse</th>
                    <th>Status</th>
                    <th>Items</th>
                    <th>Date</th>
                    <th>Received By</th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->getGRNs() as $grn)
                    <tr>
                        <td style="font-weight:600">{{ $grn->grn_number }}</td>
                        <td>{{ $grn->purchaseOrder?->po_number ?? '—' }}</td>
                        <td>{{ $grn->warehouse?->name ?? '—' }}</td>
                        <td>
                            <span
                                style="padding:2px 10px;border-radius:99px;font-size:11px;font-weight:600;
                                                                                                                                                                                                                                                                                                                                                                {{ match ($grn->status) { 'accepted' => 'background:#d1fae5;color:#065f46', 'partial' => 'background:#fef3c7;color:#92400e', 'rejected' => 'background:#fee2e2;color:#991b1b', default => 'background:var(--ih-subtle);color:var(--ih-text-faint)'} }}">
                                {{ \App\Models\GoodsReceivedNote::$statuses[$grn->status] ?? $grn->status }}
                            </span>
                        </td>
                        <td>{{ $grn->items->count() }} items ({{ $grn->total_received }}
                            rcvd{{ $grn->total_rejected > 0 ? ", {$grn->total_rejected} rejected" : '' }})</td>
                        <td>{{ $grn->received_date?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $grn->receivedBy?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="ih-empty" colspan="7">
                            <div style="margin-bottom:8px;color:var(--ih-text-faint)">
                                {!! $ico('M9 3.75H6.912a2.25 2.25 0 00-2.15 1.588L2.35 13.177a2.25 2.25 0 00-.1.661V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18v-4.162c0-.224-.034-.447-.1-.661L19.238 5.338a2.25 2.25 0 00-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 012.012 1.244l.256.512a2.25 2.25 0 002.013 1.244h3.218a2.25 2.25 0 002.013-1.244l.256-.512a2.25 2.25 0 012.013-1.244h3.859', 32) !!}
                            </div>
                            <div style="font-weight:600">No Goods Received Notes yet</div>
                            <div style="font-size:12px;margin-top:4px">Receive goods against purchase orders</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{-- Quick receive from open POs --}}
        @php $openPOs = $this->getAvailablePOs(); @endphp
        @if(count($openPOs) > 0)
            <div class="ih-card" style="margin-top:16px;padding:16px">
                <div style="font-size:13px;font-weight:700;margin-bottom:8px">{!! $iBolt !!} Quick Receive Against PO</div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    @foreach($openPOs as $poId => $poNum)
@if($canManage)
                        <button class="ih-btn ih-btn--ghost ih-btn--sm" wire:click="initNewGRN({{ $poId }})">
                            {!! $iInbox !!} {{ $poNum }}
                        </button>
@endif
                    @endforeach
                </div>
            </div>
        @endif
    @endif

    {{-- ═══════════════ MATERIAL ISSUANCES TAB ═══════════════ --}}
    @if($activeInventoryTab === 'issuances')
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <div style="font-size:11px; color:var(--ih-text-faint); font-style:italic;">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:14px;height:14px;display:inline;vertical-align:text-bottom;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
                Materials can only be issued against approved requisitions
            </div>
@if($canManage)
            <button class="ih-btn" wire:click="$set('showIssuanceModal', true)">
                {!! $iPlus !!} Issue from Requisition
            </button>
@endif
        </div>

        <div style="overflow-x:auto;">
            <table class="ih-table">
                <thead>
                    <tr>
                        <th>Issue #</th>
                        <th>Issued To</th>
                        <th>Purpose</th>
                        <th>Store</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($this->getIssuances() as $iss)
                        @php
                            $statusColors = ['draft' => 'background:#f3f4f6; color:#6b7280;', 'issued' => 'background:#dbeafe; color:#2563eb;', 'partial_return' => 'background:#fef3c7; color:#d97706;', 'returned' => 'background:#dcfce7; color:#16a34a;'];
                        @endphp
                        <tr>
                            <td style="font-weight:600">{{ $iss->issuance_number }}</td>
                            <td>{{ $iss->issuedTo?->name ?? $iss->issued_to_name ?? '—' }}</td>
                            <td>
                                {{ \App\Models\MaterialIssuance::$purposes[$iss->purpose] ?? $iss->purpose }}
                            </td>
                            <td>{{ $iss->warehouse?->name ?? '—' }}</td>
                            <td>{{ $iss->items_count ?? $iss->items->count() }} items</td>
                            <td>
                                <span
                                    style="padding:3px 10px; border-radius:99px; font-size:11px; font-weight:600; {{ $statusColors[$iss->status] ?? '' }}">
                                    {{ \App\Models\MaterialIssuance::$statuses[$iss->status] ?? $iss->status }}
                                </span>
                            </td>
                            <td>
                                {{ $iss->issue_date?->format('M d, Y') ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="padding:40px; text-align:center; color:var(--ih-text-faint);">
                                <div style="margin-bottom:8px;color:var(--ih-text-faint)">
                                    {!! $ico('M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15a2.25 2.25 0 012.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z', 32) !!}
                                </div>
                                <div style="font-weight:600;">No Material Issuances</div>
                                <div style="font-size:13px;">Issue materials to track who received what.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ═══════════════ TRANSFERS TAB ═══════════════ --}}
    @if($activeInventoryTab === 'transfers')
        <div class="ih-bar">
@if($canManage)
            <button class="ih-btn" wire:click="initNewTransfer">
                {!! $iArrows !!} New Transfer
            </button>
@endif
        </div>

        <table class="ih-table">
            <thead>
                <tr>
                    <th>Transfer #</th>
                    <th>From → To</th>
                    <th>Status</th>
                    <th>Priority</th>
                    <th>Items</th>
                    <th>Date</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->getTransfers() as $transfer)
                    <tr>
                        <td style="font-weight:600">{{ $transfer->transfer_number }}</td>
                        <td>{{ $transfer->fromWarehouse?->name ?? '—' }} →
                            {{ $transfer->toWarehouse?->name ?? '—' }}
                        </td>
                        <td>
                            <span
                                style="padding:2px 10px;border-radius:99px;font-size:11px;font-weight:600;
                                                                                                                                                                                                                                                                                                                                                        {{ match ($transfer->status) { 'received' => 'background:#d1fae5;color:#065f46', 'in_transit' => 'background:#dbeafe;color:#1e40af', 'cancelled' => 'background:#fee2e2;color:#991b1b', default => 'background:var(--ih-subtle);color:var(--ih-text-faint)'} }}">
                                {{ \App\Models\StockTransfer::$statuses[$transfer->status] ?? $transfer->status }}
                            </span>
                        </td>
                        <td>
                            <span
                                style="padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;
                                                                                                                                                                                                                                                                                                                                                        {{ match ($transfer->priority) { 'urgent' => 'background:#fee2e2;color:#991b1b', 'high' => 'background:#fef3c7;color:#92400e', default => 'background:var(--ih-subtle);color:var(--ih-text-faint)'} }}">
                                {{ ucfirst($transfer->priority ?? 'normal') }}
                            </span>
                        </td>
                        <td>{{ $transfer->items->count() }} products</td>
                        <td>{{ $transfer->created_at?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $transfer->creator?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="ih-empty" colspan="7">
                            <div style="margin-bottom:8px;color:var(--ih-text-faint)">
                                {!! $ico('M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5', 32) !!}
                            </div>
                            <div style="font-weight:600">No Stock Transfers</div>
                            <div style="font-size:12px;margin-top:4px">Transfer stock between warehouses</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    {{-- ═══════════════ ADJUSTMENTS TAB ═══════════════ --}}
    @if($activeInventoryTab === 'adjustments')
        <div class="ih-bar">
@if($canManage)
            <button class="ih-btn ih-btn--danger" wire:click="initNewAdjustment">
                {!! $iScale !!} New Adjustment
            </button>
@endif
        </div>

        {{-- Reorder Alerts --}}
        @php $alerts = $this->getReorderAlerts(); @endphp
        @if($alerts->count() > 0)
            <div class="ih-card" style="margin-bottom:16px;padding:16px">
                <div style="font-size:14px;font-weight:700;color:#dc2626;margin-bottom:8px">{!! $iWarn !!} Reorder Alerts
                    ({{ $alerts->count() }} products below reorder level)</div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    @foreach($alerts as $product)
                        <span
                            style="padding:4px 12px;font-size:12px;font-weight:600;border-radius:6px;background:var(--ih-surface);border:1px solid #fca5a5;color:#dc2626">
                            {{ $product->name }} —
                            {{ $product->stockLevels->sum('quantity_on_hand') }}/{{ $product->reorder_level }} min
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        <table class="ih-table">
            <thead>
                <tr>
                    <th>Adj #</th>
                    <th>Product</th>
                    <th>Warehouse</th>
                    <th>Type</th>
                    <th style="text-align:right">Before</th>
                    <th style="text-align:right">Change</th>
                    <th style="text-align:right">After</th>
                    <th>Reason</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->getAdjustments() as $adj)
                    <tr>
                        <td style="font-weight:600">{{ $adj->adjustment_number }}</td>
                        <td>{{ $adj->product?->name ?? '—' }}</td>
                        <td>{{ $adj->warehouse?->name ?? '—' }}</td>
                        <td>
                            <span
                                style="padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;background:var(--ih-subtle);color:var(--ih-text-faint)">
                                {{ \App\Models\StockAdjustment::$types[$adj->type] ?? $adj->type }}
                            </span>
                        </td>
                        <td style="padding:10px;text-align:right;font-family:monospace">
                            {{ number_format($adj->quantity_before, 0) }}
                        </td>
                        <td
                            style="padding:10px;text-align:right;font-family:monospace;font-weight:700;color:{{ $adj->quantity_change >= 0 ? '#059669' : '#dc2626' }}">
                            {{ $adj->quantity_change >= 0 ? '+' : '' }}{{ number_format($adj->quantity_change, 0) }}
                        </td>
                        <td style="padding:10px;text-align:right;font-family:monospace;font-weight:700">
                            {{ number_format($adj->quantity_after, 0) }}
                        </td>
                        <td>{{ Str::limit($adj->reason, 40) }}</td>
                        <td>{{ $adj->performedBy?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="ih-empty" colspan="9">
                            <div style="margin-bottom:8px;color:var(--ih-text-faint)">
                                {!! $ico('M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0012 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 01-2.031.352 5.988 5.988 0 01-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 01-2.031.352 5.989 5.989 0 01-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971z', 32) !!}
                            </div>
                            <div style="font-weight:600">No Stock Adjustments</div>
                            <div style="font-size:12px;margin-top:4px">Record stock counts, damages, or corrections</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    {{-- ═══════════════ ASSETS TAB ═══════════════ --}}
    @if($activeInventoryTab === 'assets')
        @php
            $assetsPaginated = $this->getAssets();
            $stats = $this->getAssetStats();
            $statusColors = [
                'available' => ['bg' => '#dcfce7', 'text' => '#16a34a'],
                'assigned' => ['bg' => '#dbeafe', 'text' => '#2563eb'],
                'maintenance' => ['bg' => '#fef3c7', 'text' => '#d97706'],
                'retired' => ['bg' => '#f3f4f6', 'text' => '#6b7280'],
                'lost' => ['bg' => '#fee2e2', 'text' => '#ef4444'],
                'disposed' => ['bg' => '#fecaca', 'text' => '#dc2626'],
            ];
        @endphp

        {{-- ── Toolbar: Stats + Search + Filters + View Toggle ── --}}
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:16px">
            {{-- Status filter pills --}}
            <div style="display:flex;gap:4px;flex-wrap:wrap;flex:1">
                @foreach(array_merge(['all' => 'All'], \App\Models\Asset::$statuses) as $key => $label)
                    @php
                        $count = $stats[$key] ?? 0;
                        $isActive = $assetStatusFilter === $key;
                        $sc = $statusColors[$key] ?? ['bg' => '#f3f4f6', 'text' => '#6b7280'];
                    @endphp
                    <button wire:click="$set('assetStatusFilter', '{{ $key }}')"
                        style="padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;cursor:pointer;border:1.5px solid {{ $isActive ? ($sc['text'] ?? '#6366f1') : 'var(--ih-line)' }};background:{{ $isActive ? ($sc['bg'] ?? '#eef2ff') : 'white' }};color:{{ $isActive ? ($sc['text'] ?? '#4f46e5') : '#6b7280' }};transition:all .15s;display:flex;align-items:center;gap:4px">
                        {{ $label }}
                        @if($count > 0)
                            <span
                                style="background:{{ $isActive ? ($sc['text'] ?? '#4f46e5') : '#e5e7eb' }};color:{{ $isActive ? 'white' : '#6b7280' }};padding:1px 7px;border-radius:10px;font-size:10px;font-weight:700">{{ number_format($count) }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            {{-- Search --}}
            <div style="position:relative;min-width:220px">
                <svg style="position:absolute;left:10px;top:50%;transform:translateY(-50%);width:14px;height:14px;color:var(--ih-text-faint);pointer-events:none"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="m21 21-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
                <input class="ih-input" type="text" wire:model.live.debounce.300ms="assetSearch" placeholder="Search assets..." onfocus="this.style.borderColor='#6366f1'" onblur="this.style.borderColor='#d1d5db'">
            </div>

            {{-- View toggle --}}
            <div style="display:flex;border:1px solid var(--ih-line-strong);border-radius:8px;overflow:hidden">
                <button wire:click="$set('assetViewMode', 'table')"
                    style="padding:6px 12px;font-size:12px;font-weight:600;border:none;cursor:pointer;background:{{ $assetViewMode === 'table' ? '#4f46e5' : 'white' }};color:{{ $assetViewMode === 'table' ? 'white' : '#6b7280' }}">
                    {!! $ico('M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 01-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0112 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25m-17.25 0h7.5c.621 0 1.125.504 1.125 1.125M3.375 8.25c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125m17.25-3.75h-7.5c-.621 0-1.125.504-1.125 1.125m8.625-1.125c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h7.5m-7.5 0c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125M12 10.875v-1.5m0 1.5c0 .621-.504 1.125-1.125 1.125M12 10.875c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125M10.875 12c-.621 0-1.125.504-1.125 1.125M12 10.875c-.621 0-1.125.504-1.125 1.125m0 1.5v-1.5m0 0c0-.621.504-1.125 1.125-1.125m0 1.5c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125m-2.25 0c-.621 0-1.125.504-1.125 1.125m0 1.5v-1.5', 14) !!}
                    Table
                </button>
                <button wire:click="$set('assetViewMode', 'cards')"
                    style="padding:6px 12px;font-size:12px;font-weight:600;border:none;border-left:1px solid var(--ih-line-strong);cursor:pointer;background:{{ $assetViewMode === 'cards' ? '#4f46e5' : 'white' }};color:{{ $assetViewMode === 'cards' ? 'white' : '#6b7280' }}">
                    {!! $ico('M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z', 14) !!}
                    Cards
                </button>
            </div>

            {{-- Register button --}}
@if($canManage)
            <button class="ih-btn" wire:click="$set('showAssetModal', true)">
                {!! $iPlus !!} Register Asset
            </button>
@endif
        </div>

        {{-- Results count --}}
        <div style="font-size:12px;color:var(--ih-text-faint);margin-bottom:8px">
            Showing {{ $assetsPaginated->firstItem() ?? 0 }}–{{ $assetsPaginated->lastItem() ?? 0 }} of
            {{ number_format($assetsPaginated->total()) }} assets
            @if($assetSearch) <span style="color:#4f46e5;font-weight:600">matching "{{ $assetSearch }}"</span> @endif
        </div>

        {{-- ══ TABLE VIEW ══ --}}
        @if($assetViewMode === 'table')
            <div style="border:1px solid var(--ih-line);border-radius:12px;overflow:visible;position:relative">
                <table class="ih-table">
                    <thead>
                        <tr>
                            <th>
                                Asset Tag</th>
                            <th>
                                Name / Product</th>
                            <th>
                                Status</th>
                            <th>
                                Holder</th>
                            <th>
                                Location</th>
                            <th>
                                Condition</th>
                            <th style="text-align:right">
                                Book Value</th>
                            <th style="text-align:center;width:140px">
                                Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($assetsPaginated as $asset)
                            @php $sc = $statusColors[$asset->status] ?? ['bg' => '#f3f4f6', 'text' => '#6b7280']; @endphp
                            <tr onmouseenter="this.style.background='#f9fafb'" onmouseleave="this.style.background=''">
                                <td style="padding:8px 12px;font-family:monospace;font-size:12px;font-weight:600;color:#4f46e5">
                                    {{ $asset->asset_tag }}
                                </td>
                                <td>
                                    <div style="font-weight:600">{{ $asset->display_name }}</div>
                                    @if($asset->serial_number)
                                    <div style="font-size:11px;color:var(--ih-text-faint)">S/N: {{ $asset->serial_number }}</div>@endif
                                </td>
                                <td>
                                    <span
                                        style="padding:2px 8px;border-radius:6px;font-size:11px;font-weight:600;background:{{ $sc['bg'] }};color:{{ $sc['text'] }}">
                                        {{ \App\Models\Asset::$statuses[$asset->status] ?? $asset->status }}
                                    </span>
                                </td>
                                <td>{{ $asset->currentHolder?->name ?? '—' }}</td>
                                <td>
                                    {{ $asset->current_location ?? $asset->warehouse?->name ?? '—' }}
                                </td>
                                <td>
                                    <span
                                        style="{{ $asset->condition === 'damaged' ? 'color:#ef4444;font-weight:600' : '' }}">{{ \App\Models\Asset::$conditions[$asset->condition] ?? $asset->condition }}</span>
                                </td>
                                <td style="padding:8px 12px;text-align:right;font-family:monospace;font-weight:600">
                                    {{ \App\Support\CurrencyHelper::format($asset->current_book_value, 0) }}
                                </td>
                                <td style="text-align:center">
                                    <div x-data="{ open: false }"
                                        style="position:relative;display:inline-flex;gap:4px;align-items:center">
                                        {{-- Primary action --}}
                                        @if($asset->status === 'available')
@if($canManage)
                                            <button class="ih-btn ih-btn--sm" wire:click="openCheckoutModal({{ $asset->id }})" title="Checkout">{!! $iCheckout !!} Checkout</button>
@endif
                                        @elseif($asset->status === 'assigned')
@if($canManage)
                                            <button class="ih-btn ih-btn--sm" wire:click="checkinAsset({{ $asset->id }})" title="Checkin">{!! $iCheckin !!} Checkin</button>
@endif
                                        @else
                                            <button class="ih-btn ih-btn--ghost ih-btn--sm" wire:click="openAssetDetail({{ $asset->id }})" title="View">{!! $iEye !!} View</button>
                                        @endif
                                        {{-- Dropdown --}}
                                        <button class="ih-btn ih-btn--ghost ih-btn--sm" x-on:click="open = !open" title="More actions">{!! $iDots !!}</button>
                                        <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition.opacity
                                            style="position:absolute;right:0;top:100%;margin-top:4px;background:var(--ih-surface);border:1px solid var(--ih-line);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:50;min-width:170px;overflow:hidden;white-space:nowrap">
                                            <button wire:click="openAssetDetail({{ $asset->id }})" x-on:click="open=false"
                                                class="inv-dd-item"
                                                style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:var(--ih-text-soft)"
                                                onmouseover="this.style.background='#f1f5f9'"
                                                onmouseout="this.style.background=''">{!! $iEye !!} View Details</button>
@if($canManage)
                                            <button wire:click="openEditAssetModal({{ $asset->id }})" x-on:click="open=false"
                                                class="inv-dd-item"
                                                style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:var(--ih-text-soft)"
                                                onmouseover="this.style.background='#f1f5f9'"
                                                onmouseout="this.style.background=''">{!! $iPencil !!} Edit</button>
@endif
                                            <div style="border-top:1px solid var(--ih-line)"></div>
                                            @if(in_array($asset->status, ['available', 'assigned']))
@if($canManage)
                                                <button wire:click="openTransferAssetModal({{ $asset->id }})" x-on:click="open=false"
                                                    class="inv-dd-item"
                                                    style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:var(--ih-text-soft)"
                                                    onmouseover="this.style.background='#f1f5f9'"
                                                    onmouseout="this.style.background=''">{!! $iTransfer !!} Transfer</button>
@endif
                                            @endif
@if($canManage)
                                            <button wire:click="openMaintenanceModal({{ $asset->id }})" x-on:click="open=false"
                                                class="inv-dd-item"
                                                style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:var(--ih-text-soft)"
                                                onmouseover="this.style.background='#f1f5f9'"
                                                onmouseout="this.style.background=''">{!! $iWrench !!} Maintenance</button>
@endif
@if($canManage)
                                            <button wire:click="openConditionModal({{ $asset->id }})" x-on:click="open=false"
                                                class="inv-dd-item"
                                                style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:var(--ih-text-soft)"
                                                onmouseover="this.style.background='#f1f5f9'"
                                                onmouseout="this.style.background=''">{!! $iClipboard !!} Condition</button>
@endif
                                            <a href="{{ $asset->qr_code_url }}" target="_blank" class="inv-dd-item"
                                                style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;text-decoration:none;color:var(--ih-text-soft)"
                                                onmouseover="this.style.background='#f1f5f9'"
                                                onmouseout="this.style.background=''">{!! $iTag !!} QR Code</a>
                                            @if(!in_array($asset->status, ['retired', 'disposed', 'lost']))
                                                <div style="border-top:1px solid var(--ih-line)"></div>
@if($canManage)
                                                <button wire:click="openReplaceAssetModal({{ $asset->id }})" x-on:click="open=false"
                                                    class="inv-dd-item"
                                                    style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:#4f46e5"
                                                    onmouseover="this.style.background='#eef2ff'"
                                                    onmouseout="this.style.background=''">{!! $iTransfer !!} Replace</button>
@endif
@if($canManage)
                                                <button wire:click="openDisposeAssetModal({{ $asset->id }}, 'retire')"
                                                    x-on:click="open=false" class="inv-dd-item"
                                                    style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:#d97706"
                                                    onmouseover="this.style.background='#fef3c7'"
                                                    onmouseout="this.style.background=''">{!! $iPause !!} Retire</button>
@endif
@if($canManage)
                                                <button wire:click="openDisposeAssetModal({{ $asset->id }}, 'dispose')"
                                                    x-on:click="open=false" class="inv-dd-item"
                                                    style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:#dc2626"
                                                    onmouseover="this.style.background='#fee2e2'"
                                                    onmouseout="this.style.background=''">{!! $iTrash !!} Dispose</button>
@endif
@if($canManage)
                                                <button wire:click="openDisposeAssetModal({{ $asset->id }}, 'lost')"
                                                    x-on:click="open=false" class="inv-dd-item"
                                                    style="display:flex;width:100%;padding:7px 14px;font-size:12px;align-items:center;gap:8px;border:none;background:none;cursor:pointer;color:#ef4444"
                                                    onmouseover="this.style.background='#fee2e2'"
                                                    onmouseout="this.style.background=''">{!! $iWarn !!} Report Lost</button>
@endif
                                            @endif
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="ih-empty" colspan="8">
                                    <div style="font-weight:600">
                                        {{ $assetSearch ? 'No assets match your search' : 'No Assets Registered' }}
                                    </div>
                                    <div style="font-size:12px;margin-top:4px">
                                        {{ $assetSearch ? 'Try a different search term' : 'Register assets to track equipment, tools, and machinery.' }}
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        {{-- ══ CARD VIEW ══ --}}
        @if($assetViewMode === 'cards')
            <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(320px, 1fr));gap:16px">
                @forelse($assetsPaginated as $asset)
                    @php $sc = $statusColors[$asset->status] ?? ['bg' => '#f3f4f6', 'text' => '#6b7280']; @endphp
                    <div class="ih-card" onmouseenter="this.style.boxShadow='0 4px 16px rgba(0,0,0,.08)';this.style.transform='translateY(-2px)'" onmouseleave="this.style.boxShadow='none';this.style.transform='none'" style="padding:16px">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px">
                            <div>
                                <div style="font-weight:700;font-size:15px">{{ $asset->display_name }}</div>
                                <div style="font-size:11px;color:var(--ih-text-faint);margin-top:2px;font-family:monospace">
                                    {{ $asset->asset_tag }}
                                </div>
                                @if($asset->serial_number)
                                <div style="font-size:10px;color:var(--ih-text-faint)">S/N: {{ $asset->serial_number }}</div>@endif
                            </div>
                            <span
                                style="padding:3px 10px;border-radius:6px;font-size:11px;font-weight:600;background:{{ $sc['bg'] }};color:{{ $sc['text'] }}">
                                {{ \App\Models\Asset::$statuses[$asset->status] ?? $asset->status }}
                            </span>
                        </div>
                        <div class="ih-grid-2">
                            <div><span class="ih-muted">Holder:</span>
                                <strong>{{ $asset->currentHolder?->name ?? '—' }}</strong>
                            </div>
                            <div><span class="ih-muted">Location:</span>
                                <strong>{{ $asset->current_location ?? $asset->warehouse?->name ?? '—' }}</strong>
                            </div>
                            <div><span class="ih-muted">Condition:</span> <strong
                                    style="{{ $asset->condition === 'damaged' ? 'color:#ef4444;' : '' }}">{{ \App\Models\Asset::$conditions[$asset->condition] ?? $asset->condition }}</strong>
                            </div>
                            <div><span class="ih-muted">Book Value:</span>
                                <strong>{{ \App\Support\CurrencyHelper::format($asset->current_book_value, 0) }}</strong>
                            </div>
                        </div>
                        <div
                            style="display:flex;align-items:center;justify-content:space-between;padding-top:10px;border-top:1px solid var(--ih-line)">
                            <div style="display:flex;gap:4px;align-items:center">
                                @if($asset->status === 'available')
@if($canManage)
                                    <button class="ih-btn ih-btn--sm" wire:click="openCheckoutModal({{ $asset->id }})">{!! $iCheckout !!}
                                        Checkout</button>
@endif
                                @elseif($asset->status === 'assigned')
@if($canManage)
                                    <button class="ih-btn ih-btn--sm" wire:click="checkinAsset({{ $asset->id }})">{!! $iCheckin !!}
                                        Checkin</button>
@endif
                                @endif
                                <button class="ih-btn ih-btn--ghost ih-btn--sm" wire:click="openAssetDetail({{ $asset->id }})" title="View Details">{!! $iEye !!}</button>
@if($canManage)
                                <button class="ih-btn ih-btn--ghost ih-btn--sm" wire:click="openMaintenanceModal({{ $asset->id }})" title="Maintenance">{!! $iWrench !!}</button>
@endif
                                <a class="ih-btn ih-btn--ghost ih-btn--sm" href="{{ $asset->qr_code_url }}" target="_blank" title="QR Code">{!! $iTag !!}</a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="ih-empty" style="grid-column:1/-1">
                        <div style="font-weight:600">{{ $assetSearch ? 'No assets match your search' : 'No Assets Registered' }}
                        </div>
                        <div style="font-size:13px">Register assets to track equipment, tools, and machinery.</div>
                    </div>
                @endforelse
            </div>
        @endif

        {{-- ══ PAGINATION ══ --}}
        @if($assetsPaginated->lastPage() > 1)
            <div style="display:flex;justify-content:center;align-items:center;gap:4px;margin-top:16px;flex-wrap:wrap">
                {{-- Prev --}}
                <button wire:click="gotoAssetPage({{ max(1, $assetPage - 1) }})" @if($assetPage <= 1) disabled @endif
                    style="padding:6px 12px;border:1px solid var(--ih-line-strong);border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;background:var(--ih-surface);color:{{ $assetPage <= 1 ? '#d1d5db' : '#374151' }}">
                    ← Prev
                </button>

                {{-- Page numbers --}}
                @php
                    $lastPage = $assetsPaginated->lastPage();
                    $from = max(1, $assetPage - 3);
                    $to = min($lastPage, $assetPage + 3);
                @endphp
                @if($from > 1)
                    <button class="ih-btn ih-btn--ghost ih-btn--sm" wire:click="gotoAssetPage(1)">1</button>
                    @if($from > 2) <span style="color:var(--ih-text-faint);font-size:12px">…</span> @endif
                @endif
                @for($p = $from; $p <= $to; $p++)
                    <button wire:click="gotoAssetPage({{ $p }})"
                        style="padding:6px 10px;border:1px solid {{ $p === $assetPage ? '#4f46e5' : 'var(--ih-line-strong)' }};border-radius:6px;font-size:12px;font-weight:{{ $p === $assetPage ? '700' : '500' }};cursor:pointer;background:{{ $p === $assetPage ? '#4f46e5' : 'white' }};color:{{ $p === $assetPage ? 'white' : '#374151' }}">
                        {{ $p }}
                    </button>
                @endfor
                @if($to < $lastPage)
                    @if($to < $lastPage - 1) <span style="color:var(--ih-text-faint);font-size:12px">…</span> @endif
                    <button class="ih-btn ih-btn--ghost ih-btn--sm" wire:click="gotoAssetPage({{ $lastPage }})">{{ $lastPage }}</button>
                @endif

                {{-- Next --}}
                <button wire:click="gotoAssetPage({{ min($lastPage, $assetPage + 1) }})" @if($assetPage >= $lastPage) disabled
                @endif
                    style="padding:6px 12px;border:1px solid var(--ih-line-strong);border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;background:var(--ih-surface);color:{{ $assetPage >= $lastPage ? '#d1d5db' : '#374151' }}">
                    Next →
                </button>
            </div>
        @endif
    @endif

    {{-- ═══════════════ ADD PRODUCT MODAL ═══════════════ --}}
    @if($showProductModal ?? false)
        <div class="ih-overlay" wire:click.self="$set('showProductModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showProductModal', false)">
            <div class="ih-dialog" style="max-width:600px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iCube !!} {{ $editingProductId ? 'Edit' : 'Add' }}
                        Product</h3>
                    <button class="ih-close" wire:click="$set('showProductModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitProduct">
                    <div class="ih-grid">
                        <div>
                            <label class="ih-label">Name *</label>
                            <input class="ih-input" type="text" wire:model="productForm.name" required>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">SKU</label>
                                <input class="ih-input" type="text" wire:model="productForm.sku">
                            </div>
                            <div>
                                <label class="ih-label">Brand</label>
                                <input class="ih-input" type="text" wire:model="productForm.brand">
                            </div>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Model
                                    #</label>
                                <input class="ih-input" type="text" wire:model="productForm.model_number">
                            </div>
                            <div>
                                <label class="ih-label">Serial
                                    #</label>
                                <input class="ih-input" type="text" wire:model="productForm.serial_number">
                            </div>
                        </div>
                        <div class="ih-grid-3">
                            <div>
                                <label class="ih-label">Unit</label>
                                <select class="ih-input" wire:model="productForm.unit_of_measure">
                                    @foreach(\App\Models\Product::$units as $k => $v) <option value="{{ $k }}">{{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-label">Cost
                                    Price</label>
                                <input class="ih-input" type="number" wire:model="productForm.cost_price" step="0.01">
                            </div>
                            <div>
                                <label class="ih-label">Sell
                                    Price</label>
                                <input class="ih-input" type="number" wire:model="productForm.selling_price" step="0.01">
                            </div>
                        </div>
                        <div class="ih-grid-3">
                            <div>
                                <label class="ih-label">Condition</label>
                                <select class="ih-input" wire:model="productForm.condition">
                                    @foreach(\App\Models\Product::$conditions as $k => $v) <option value="{{ $k }}">{{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-label">Reorder
                                    Level</label>
                                <input class="ih-input" type="number" wire:model="productForm.reorder_level">
                            </div>
                            <div>
                                <label class="ih-label">Location</label>
                                <input class="ih-input" type="text" wire:model="productForm.location">
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Description</label>
                            <textarea class="ih-input" wire:model="productForm.description" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showProductModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove
                                wire:target="submitProduct">{{ $editingProductId ? 'Save' : 'Add Product' }}</span>
                            <span wire:loading wire:target="submitProduct">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ ADD STORE MODAL ═══════════════ --}}
    @if($showStoreModal ?? false)
        <div class="ih-overlay" wire:click.self="$set('showStoreModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showStoreModal', false)">
            <div class="ih-dialog" style="max-width:500px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iStore !!} {{ $editingStoreId ? 'Edit' : 'Add' }} Store
                    </h3>
                    <button class="ih-close" wire:click="$set('showStoreModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitStore">
                    <div class="ih-grid">
                        <div>
                            <label class="ih-label">Store Name
                                *</label>
                            <input class="ih-input" type="text" wire:model="storeForm.name" required>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Code</label>
                                <input class="ih-input" type="text" wire:model="storeForm.code">
                            </div>
                            <div>
                                <label class="ih-label">City</label>
                                <input class="ih-input" type="text" wire:model="storeForm.city">
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Address</label>
                            <textarea class="ih-input" wire:model="storeForm.address" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showStoreModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove
                                wire:target="submitStore">{{ $editingStoreId ? 'Save' : 'Add Store' }}</span>
                            <span wire:loading wire:target="submitStore">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ ISSUE MATERIALS MODAL ═══════════════ --}}
    @if($showIssuanceModal ?? false)
        <div class="ih-overlay" wire:click.self="$set('showIssuanceModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showIssuanceModal', false)">
            <div class="ih-dialog" style="max-width:550px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iClipboard !!} Issue Materials</h3>
                    <button class="ih-close" wire:click="$set('showIssuanceModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitIssuance">
                    <div class="ih-grid">
                        {{-- Requisition (MANDATORY) --}}
                        <div style="background:#fffbeb;border:1px solid #fbbf24;border-radius:10px;padding:12px">
                            <label class="ih-label">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:14px;height:14px;display:inline;vertical-align:text-bottom;">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                </svg>
                                Approved Requisition * <span style="font-weight:400;color:#b45309">(required)</span>
                            </label>
                            @php $reqOptions = $this->getApprovedRequisitionOptions(); @endphp
                            @if(count($reqOptions) > 0)
                                <x-searchable-select :wire-model="'issuanceForm.requisition_id'"
                                    :options="$reqOptions" placeholder="-- Select Approved Requisition --" :required="true" />
                            @else
                                <div style="padding:10px;background:#fef2f2;border-radius:8px;font-size:12px;color:#991b1b;text-align:center;">
                                    No approved requisitions available. Create and approve a requisition first in the <strong>Requisitions</strong> tab.
                                </div>
                            @endif
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Issued To
                                    (User)</label>
                                <x-searchable-select :wire-model="'issuanceForm.issued_to'"
                                    :options="$this->getTeamOptions()" placeholder="-- Select User --" />
                            </div>
                            <div>
                                <label class="ih-label">Or External
                                    Name</label>
                                <input class="ih-input" type="text" wire:model="issuanceForm.issued_to_name">
                            </div>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Purpose</label>
                                <select class="ih-input" wire:model="issuanceForm.purpose">
                                    @foreach(\App\Models\MaterialIssuance::$purposes as $k => $v) <option value="{{ $k }}">
                                        {{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-label">From Store
                                    *</label>
                                <x-searchable-select :wire-model="'issuanceForm.warehouse_id'"
                                    :options="$this->getStoreOptions()" placeholder="-- Select Store --" :required="true" />
                            </div>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Issue
                                    Date</label>
                                <input class="ih-input" type="date" wire:model="issuanceForm.issue_date">
                            </div>
                            <div>
                                <label class="ih-label">Expected
                                    Return</label>
                                <input class="ih-input" type="date" wire:model="issuanceForm.expected_return_date">
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Product *</label>
                            <div style="display:flex;gap:6px">
                                <div style="flex:1"><x-searchable-select :wire-model="'issuanceForm.product_id'"
                                        :options="$this->getProductOptions()" placeholder="-- Select Product --"
                                        :required="true" /></div>
                                <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickProduct" title="Add Product">+</button>
                            </div>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Quantity
                                    *</label>
                                <input class="ih-input" type="number" wire:model="issuanceForm.quantity" min="1" required>
                            </div>
                            <div>
                                <label class="ih-label">Condition</label>
                                <select class="ih-input" wire:model="issuanceForm.condition">
                                    @foreach(\App\Models\Product::$conditions as $k => $v) <option value="{{ $k }}">{{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Notes</label>
                            <textarea class="ih-input" wire:model="issuanceForm.notes" rows="2"></textarea>
                        </div>
                    </div>

                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showIssuanceModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitIssuance">Issue Materials</span>
                            <span wire:loading wire:target="submitIssuance">Issuing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ REGISTER ASSET MODAL ═══════════════ --}}
    @if($showAssetModal ?? false)
        <div class="ih-overlay" wire:click.self="$set('showAssetModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showAssetModal', false)">
            <div class="ih-dialog" style="max-width:560px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iTag !!} Register Asset</h3>
                    <button class="ih-close" wire:click="$set('showAssetModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitAsset">
                    <div class="ih-grid">
                        <div>
                            <label class="ih-label">Name *</label>
                            <input class="ih-input" type="text" wire:model="assetForm.name" required>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Product
                                    Type</label>
                                <div style="display:flex;gap:6px">
                                    <div style="flex:1"><x-searchable-select :wire-model="'assetForm.product_id'"
                                            :options="$this->getProductOptions()" placeholder="-- Select Product --" />
                                    </div>
                                    <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickProduct" title="Add Product">+</button>
                                </div>
                            </div>
                            <div>
                                <label class="ih-label">Serial
                                    Number</label>
                                <input class="ih-input" type="text" wire:model="assetForm.serial_number">
                            </div>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Condition</label>
                                <select class="ih-input" wire:model="assetForm.condition">
                                    @foreach(\App\Models\Asset::$conditions as $k => $v) <option value="{{ $k }}">{{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-label">Store /
                                    Warehouse</label>
                                <x-searchable-select :wire-model="'assetForm.warehouse_id'"
                                    :options="$this->getStoreOptions()" placeholder="-- Select Store --" />
                            </div>
                        </div>
                        <div class="ih-grid-3">
                            <div>
                                <label class="ih-label">Purchase
                                    Date</label>
                                <input class="ih-input" type="date" wire:model="assetForm.purchase_date">
                            </div>
                            <div>
                                <label class="ih-label">Purchase
                                    Cost</label>
                                <input class="ih-input" type="number" wire:model="assetForm.purchase_cost" step="0.01">
                            </div>
                            <div>
                                <label class="ih-label">Warranty
                                    Expiry</label>
                                <input class="ih-input" type="date" wire:model="assetForm.warranty_expiry">
                            </div>
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Useful Life
                                    (years)</label>
                                <input class="ih-input" type="number" wire:model="assetForm.useful_life_years" min="1">
                            </div>
                            <div>
                                <label class="ih-label">Location</label>
                                <input class="ih-input" type="text" wire:model="assetForm.current_location">
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Notes</label>
                            <textarea class="ih-input" wire:model="assetForm.notes" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showAssetModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitAsset">Register Asset</span>
                            <span wire:loading wire:target="submitAsset">Registering...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ CHECKOUT ASSET MODAL ═══════════════ --}}
    @if($showCheckoutModal ?? false)
        <div class="ih-overlay" wire:click.self="$set('showCheckoutModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showCheckoutModal', false)">
            <div class="ih-dialog" style="max-width:450px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iCheckout !!} Checkout Asset</h3>
                    <button class="ih-close" wire:click="$set('showCheckoutModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitCheckout">
                    <div class="ih-grid">
                        <div>
                            <label class="ih-label">Assign To
                                (User)</label>
                            <x-searchable-select :wire-model="'checkoutForm.assigned_to'" :options="$this->getTeamOptions()"
                                placeholder="-- Select User --" />
                        </div>
                        <div>
                            <label class="ih-label">Or External
                                Person</label>
                            <input class="ih-input" type="text" wire:model="checkoutForm.assigned_to_name">
                        </div>
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Location</label>
                                <input class="ih-input" type="text" wire:model="checkoutForm.location">
                            </div>
                            <div>
                                <label class="ih-label">Expected
                                    Return</label>
                                <input class="ih-input" type="date" wire:model="checkoutForm.expected_return_date">
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Notes</label>
                            <textarea class="ih-input" wire:model="checkoutForm.notes" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showCheckoutModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitCheckout">Checkout</span>
                            <span wire:loading wire:target="submitCheckout">Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ MAINTENANCE LOG MODAL (Enhanced) ═══════════════ --}}
    @if($showMaintenanceModal ?? false)
        <div class="ih-overlay" wire:click.self="$set('showMaintenanceModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showMaintenanceModal', false)">
            <div class="ih-dialog" style="max-width:540px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iWrench !!} Log
                        Maintenance</h3>
                    <button class="ih-close" wire:click="$set('showMaintenanceModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitMaintenance">
                    <div class="ih-grid">
                        {{-- Row 1: Type + Priority --}}
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Type
                                    *</label>
                                <select class="ih-input" wire:model="maintenanceForm.type" required>
                                    @foreach(\App\Models\AssetMaintenanceLog::$types as $k => $v) <option value="{{ $k }}">
                                        {{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-label">Priority</label>
                                <select class="ih-input" wire:model="maintenanceForm.priority">
                                    @foreach(\App\Models\AssetMaintenanceLog::$priorities as $k => $v) <option
                                    value="{{ $k }}">{{ $v }}</option> @endforeach
                                </select>
                            </div>
                        </div>
                        {{-- Title --}}
                        <div>
                            <label class="ih-label">Title
                                *</label>
                            <input class="ih-input" type="text" wire:model="maintenanceForm.title" required placeholder="e.g. Engine oil change">
                        </div>
                        {{-- Row 2: Cost + Vendor --}}
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Cost
                                    ($)</label>
                                <input class="ih-input" type="number" wire:model="maintenanceForm.cost" step="0.01" min="0">
                            </div>
                            <div>
                                <label class="ih-label">Vendor
                                    / Technician</label>
                                <input class="ih-input" type="text" wire:model="maintenanceForm.vendor" placeholder="Service provider">
                            </div>
                        </div>
                        {{-- Row 3: Condition After + Downtime --}}
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Condition
                                    After</label>
                                <select class="ih-input" wire:model="maintenanceForm.condition_after">
                                    @foreach(\App\Models\Asset::$conditions as $k => $v) <option value="{{ $k }}">{{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-label">Downtime
                                    (Hours)</label>
                                <input class="ih-input" type="number" wire:model="maintenanceForm.downtime_hours" step="0.5" min="0">
                            </div>
                        </div>
                        {{-- Row 4: Meter Reading + Scheduled Date --}}
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Meter
                                    / Hour Reading</label>
                                <input class="ih-input" type="number" wire:model="maintenanceForm.meter_reading" step="0.1" min="0">
                            </div>
                            <div>
                                <label class="ih-label">Next
                                    Service Due</label>
                                <input class="ih-input" type="date" wire:model="maintenanceForm.next_service_date">
                            </div>
                        </div>
                        {{-- Parts Used --}}
                        <div>
                            <label class="ih-label">Parts
                                / Materials Used</label>
                            <input class="ih-input" type="text" wire:model="maintenanceForm.parts_used" placeholder="e.g. Oil filter, 5L engine oil">
                        </div>
                        {{-- Description --}}
                        <div>
                            <label class="ih-label">Description</label>
                            <textarea class="ih-input" wire:model="maintenanceForm.description" rows="2" placeholder="Work performed..."></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showMaintenanceModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitMaintenance">{!! $iWrench !!} Log
                                Maintenance</span>
                            <span wire:loading wire:target="submitMaintenance">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ GRN MODAL (Full Page) ═══════════════ --}}
    @if($showGRNModal ?? false)
        <div class="ih-overlay" role="dialog" aria-modal="true">
            <div class="ih-dialog" style="max-width:1100px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
                    <div>
                        <h3 class="ih-dialog__title">{!! $iInbox !!} Goods Received Note</h3>
                        <div style="font-size:12px;color:var(--ih-text-faint);margin-top:2px">Record received goods and update stock
                        </div>
                    </div>
                    <button class="ih-close" wire:click="$set('showGRNModal', false)" type="button" aria-label="Close">&times;</button>
                </div>

                <form wire:submit="submitGRN">
                    <div class="ih-grid-3">
                        <div>
                            <label class="ih-label">Against
                                PO</label>
                            <x-searchable-select :wire-model="'grnHeader.purchase_order_id'"
                                :options="$this->getAvailablePOs()" placeholder="-- No PO (Open Receipt) --" />
                        </div>
                        <div>
                            <label class="ih-label">Receiving
                                Warehouse *</label>
                            <div style="display:flex;gap:6px">
                                <div style="flex:1"><x-searchable-select :wire-model="'grnHeader.warehouse_id'"
                                        :options="$this->getWarehouseOptions()" placeholder="-- Select --"
                                        :required="true" /></div>
                                <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickWarehouse" title="Add Warehouse">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Received
                                Date</label>
                            <input class="ih-input" type="date" wire:model="grnHeader.received_date">
                        </div>
                        <div>
                            <label class="ih-label">Delivery
                                Note Ref</label>
                            <input class="ih-input" type="text" wire:model="grnHeader.delivery_note_ref" placeholder="Supplier DN #">
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Notes</label>
                            <input class="ih-input" type="text" wire:model="grnHeader.notes" placeholder="Optional notes...">
                        </div>
                    </div>

                    <div style="margin-bottom:16px">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                            <label class="ih-label">{!! $iCube !!} Received Items</label>
                            <button type="button" wire:click="addGRNItem"
                                style="display:inline-flex;align-items:center;gap:4px;padding:6px 14px;font-size:12px;font-weight:600;border-radius:6px;border:1px dashed #059669;background:#ecfdf5;color:#059669;cursor:pointer">+
                                Add Line</button>
                        </div>
                        <table class="ih-table">
                            <thead>
                                <tr>
                                    <th style="width:30px">#
                                    </th>
                                    <th>Product</th>
                                    <th>Description
                                    </th>
                                    <th style="text-align:right;width:80px">
                                        Expected</th>
                                    <th style="text-align:right;width:80px">
                                        Received</th>
                                    <th style="text-align:right;width:80px">
                                        Rejected</th>
                                    <th style="width:100px">
                                        Condition</th>
                                    <th style="width:40px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $grnProductOpts = $this->getProductOptions(); @endphp
                                @foreach($grnItems as $idx => $item)
                                    <tr>
                                        <td style="font-weight:600">{{ $idx + 1 }}</td>
                                        <td>
                                            <x-searchable-select :wire-model="'grnItems.'.$idx.'.product_id'"
                                                :options="$grnProductOpts" placeholder="-- Optional --" />
                                        </td>
                                        <td><input class="ih-input" type="text" wire:model="grnItems.{{ $idx }}.description">
                                        </td>
                                        <td><input class="ih-input ih-input--num" type="number" wire:model="grnItems.{{ $idx }}.qty_expected" min="0" step="any" readonly></td>
                                        <td><input class="ih-input ih-input--num" type="number" wire:model="grnItems.{{ $idx }}.qty_received" min="0" step="any">
                                        </td>
                                        <td><input class="ih-input ih-input--num" type="number" wire:model="grnItems.{{ $idx }}.qty_rejected" min="0" step="any">
                                        </td>
                                        <td>
                                            <select class="ih-input" wire:model="grnItems.{{ $idx }}.condition">
                                                <option value="good">Good</option>
                                                <option value="damaged">Damaged</option>
                                                <option value="defective">Defective</option>
                                            </select>
                                        </td>
                                        <td>@if(count($grnItems) > 1)<button type="button"
                                            wire:click="removeGRNItem({{ $idx }})"
                                        style="background:none;border:none;cursor:pointer;color:#ef4444;font-size:16px">✕</button>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showGRNModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitGRN">{!! $iInbox !!} Receive Goods</span>
                            <span wire:loading wire:target="submitGRN">Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ STOCK TRANSFER MODAL ═══════════════ --}}
    @if($showTransferModal ?? false)
        <div class="ih-overlay" role="dialog" aria-modal="true">
            <div class="ih-dialog" style="max-width:1100px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
                    <div>
                        <h3 class="ih-dialog__title">{!! $iArrows !!} Stock Transfer</h3>
                        <div style="font-size:12px;color:var(--ih-text-faint);margin-top:2px">Move products between warehouses</div>
                    </div>
                    <button class="ih-close" wire:click="$set('showTransferModal', false)" type="button" aria-label="Close">&times;</button>
                </div>

                <form wire:submit="submitTransfer">
                    <div class="ih-grid-3">
                        <div>
                            <label class="ih-label">From
                                Warehouse *</label>
                            <div style="display:flex;gap:6px">
                                <div style="flex:1"><x-searchable-select :wire-model="'transferHeader.from_warehouse_id'"
                                        :options="$this->getWarehouseOptions()" placeholder="-- Select --"
                                        :required="true" /></div>
                                <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickWarehouse" title="Add Warehouse">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">To
                                Warehouse *</label>
                            <div style="display:flex;gap:6px">
                                <div style="flex:1"><x-searchable-select :wire-model="'transferHeader.to_warehouse_id'"
                                        :options="$this->getWarehouseOptions()" placeholder="-- Select --"
                                        :required="true" /></div>
                                <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickWarehouse" title="Add Warehouse">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Priority</label>
                            <select class="ih-input" wire:model="transferHeader.priority">
                                @foreach(\App\Models\StockTransfer::$priorities as $k => $v) <option value="{{ $k }}">
                                    {{ $v }}
                                </option> @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="ih-label">Reason</label>
                            <input class="ih-input" type="text" wire:model="transferHeader.reason" placeholder="Project requirement, restock...">
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Notes</label>
                            <input class="ih-input" type="text" wire:model="transferHeader.notes" placeholder="Optional...">
                        </div>
                    </div>

                    <div style="margin-bottom:16px">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                            <label class="ih-label">{!! $iCube !!} Transfer Items</label>
                            <button type="button" wire:click="addTransferItem"
                                style="display:inline-flex;align-items:center;gap:4px;padding:6px 14px;font-size:12px;font-weight:600;border-radius:6px;border:1px dashed #7c3aed;background:#f5f3ff;color:#7c3aed;cursor:pointer">+
                                Add Product</button>
                        </div>
                        <table class="ih-table">
                            <thead>
                                <tr>
                                    <th style="width:30px">#
                                    </th>
                                    <th>Product</th>
                                    <th style="text-align:right;width:120px">
                                        Quantity</th>
                                    <th style="width:40px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($transferItems as $idx => $item)
                                    <tr>
                                        <td style="font-weight:600">{{ $idx + 1 }}</td>
                                        <td>
                                            <x-searchable-select :wire-model="'transferItems.'.$idx.'.product_id'"
                                                :options="$this->getProductOptions()" placeholder="-- Select --"
                                                :required="true" />
                                        </td>
                                        <td><input class="ih-input ih-input--num" type="number" wire:model="transferItems.{{ $idx }}.quantity" min="1" step="any">
                                        </td>
                                        <td>@if(count($transferItems) > 1)<button type="button"
                                            wire:click="removeTransferItem({{ $idx }})"
                                        style="background:none;border:none;cursor:pointer;color:#ef4444;font-size:16px">✕</button>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showTransferModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitTransfer">{!! $iArrows !!} Send transfer</span>
                            <span wire:loading wire:target="submitTransfer">Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ STOCK ADJUSTMENT MODAL ═══════════════ --}}
    @if($showAdjustmentModal ?? false)
        <div class="ih-overlay" role="dialog" aria-modal="true">
            <div class="ih-dialog" style="max-width:560px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
                    <div>
                        <h3 class="ih-dialog__title">{!! $iScale !!} Stock Adjustment</h3>
                        <div style="font-size:12px;color:var(--ih-text-faint);margin-top:2px">Record physical count, damage, or
                            correction</div>
                    </div>
                    <button class="ih-close" wire:click="$set('showAdjustmentModal', false)" type="button" aria-label="Close">&times;</button>
                </div>

                <form wire:submit="submitAdjustment">
                    <div class="ih-grid-2">
                        <div>
                            <label class="ih-label">Warehouse
                                *</label>
                            <div style="display:flex;gap:6px">
                                <div style="flex:1"><x-searchable-select :wire-model="'adjustmentForm.warehouse_id'"
                                        :options="$this->getWarehouseOptions()" placeholder="-- Select --"
                                        :required="true" /></div>
                                <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickWarehouse" title="Add Warehouse">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Product
                                *</label>
                            <div style="display:flex;gap:6px">
                                <div style="flex:1"><x-searchable-select :wire-model="'adjustmentForm.product_id'"
                                        :options="$this->getProductOptions()" placeholder="-- Select Product --"
                                        :required="true" /></div>
                                <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickProduct" title="Add Product">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Type
                                *</label>
                            <select class="ih-input" wire:model="adjustmentForm.type" required>
                                @foreach(\App\Models\StockAdjustment::$types as $k => $v) <option value="{{ $k }}">{{ $v }}
                                </option> @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="ih-label">New
                                Quantity *</label>
                            <input class="ih-input" type="number" wire:model="adjustmentForm.new_quantity" min="0" step="any" required>
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Reason
                                *</label>
                            <input class="ih-input" type="text" wire:model="adjustmentForm.reason" required placeholder="Reason for adjustment...">
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Notes</label>
                            <input class="ih-input" type="text" wire:model="adjustmentForm.notes" placeholder="Additional details...">
                        </div>
                    </div>

                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showAdjustmentModal', false)">Cancel</button>
                        <button class="ih-btn ih-btn--danger" type="submit">
                            <span wire:loading.remove wire:target="submitAdjustment">{!! $iScale !!} Apply Adjustment</span>
                            <span wire:loading wire:target="submitAdjustment">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ PO BUILDER MODAL (Invoice-Style) ═══════════════ --}}
    @if($showPOModal ?? false)
        <div class="ih-overlay" role="dialog" aria-modal="true">
            <div class="ih-dialog" style="max-width:1100px">

                {{-- Title --}}
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
                    <div>
                        <h3 class="ih-dialog__title">{!! $iCart !!}
                            {{ $editingPOId ? 'Edit' : 'New' }} Purchase
                            Order
                        </h3>
                        <div style="font-size:12px;color:var(--ih-text-faint);margin-top:2px">Saved as a draft. Submit it for approval when it is ready.</div>
                    </div>
                    <button class="ih-close" wire:click="$set('showPOModal', false)" type="button" aria-label="Close">&times;</button>
                </div>

                <form wire:submit="submitPO">
                    {{-- Header Fields --}}
                    <div class="ih-grid-3">
                        <div>
                            <label class="ih-label">PO
                                Number *</label>
                            <input class="ih-input" type="text" wire:model="poHeader.po_number" required>
                        </div>
                        <div>
                            <label class="ih-label">Supplier</label>
                            <div style="display:flex;gap:6px">
                                <div style="flex:1"><x-searchable-select :wire-model="'poHeader.supplier_id'"
                                        :options="$this->getSupplierOptions()" placeholder="-- Select Supplier --" /></div>
                                <button class="ih-btn ih-btn--ghost" type="button" wire:click="openQuickSupplier" title="Add Supplier">+</button>
                            </div>
                        </div>
                                                <div>
                            <label class="ih-label">Order
                                Date</label>
                            <input class="ih-input" type="date" wire:model="poHeader.order_date">
                        </div>
                        <div>
                            <label class="ih-label">Expected
                                Delivery</label>
                            <input class="ih-input" type="date" wire:model="poHeader.expected_date">
                        </div>
                        <div>
                            <label class="ih-label">Notes</label>
                            <input class="ih-input" type="text" wire:model="poHeader.notes" placeholder="Optional notes...">
                        </div>
                    </div>

                    {{-- Line Items Table --}}
                    <div style="margin-bottom:16px">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                            <label class="ih-label">{!! $iCube !!} Line Items</label>
                            <button type="button" wire:click="addPOItem"
                                style="display:inline-flex;align-items:center;gap:4px;padding:6px 14px;font-size:12px;font-weight:600;border-radius:6px;border:1px dashed #6366f1;background:#eef2ff;color:#4f46e5;cursor:pointer">
                                + Add Line
                            </button>
                        </div>

                        <table class="ih-table">
                            <thead>
                                <tr>
                                    <th style="width:30px">#
                                    </th>
                                    <th>Product</th>
                                    <th>Description
                                    </th>
                                    <th style="text-align:right;width:80px">
                                        Qty</th>
                                    <th style="text-align:right;width:110px">
                                        Unit Price</th>
                                    <th style="text-align:right;width:100px">
                                        Total</th>
                                    <th style="width:40px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($poItems as $idx => $item)
                                    <tr>
                                        <td style="font-weight:600">{{ $idx + 1 }}</td>
                                        <td>
                                            <x-searchable-select :wire-model="'poItems.'.$idx.'.product_id'"
                                                :options="$this->getProductOptions()" placeholder="-- Optional --" />
                                        </td>
                                        <td>
                                            <input class="ih-input" type="text" wire:model="poItems.{{ $idx }}.description" placeholder="Description...">
                                        </td>
                                        <td>
                                            <input class="ih-input ih-input--num" type="number" wire:model.live="poItems.{{ $idx }}.quantity" min="0" step="any">
                                        </td>
                                        <td>
                                            <input class="ih-input ih-input--num" type="number" wire:model.live="poItems.{{ $idx }}.unit_price" min="0" step="0.01">
                                        </td>
                                        <td style="padding:6px 10px;text-align:right;font-weight:700;font-family:monospace">
                                            {{ \App\Support\CurrencyHelper::format(((float) ($item['quantity'] ?? 0)) * ((float) ($item['unit_price'] ?? 0)), 2) }}
                                        </td>
                                        <td>
                                            @if(count($poItems) > 1)
                                                <button type="button" wire:click="removePOItem({{ $idx }})"
                                                    style="background:none;border:none;cursor:pointer;color:#ef4444;font-size:16px"
                                                    title="Remove">✕</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Totals --}}
                    <div class="ih-bar">
                        <div class="ih-card" style="padding:14ox">
                            <div style="padding:14px">
                                @php
                                    $subtotal = $this->getPOSubtotal();
                                    $total = $this->getPOTotal();
                                @endphp
                                <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:13px">
                                    <span class="ih-muted inv-label">Subtotal</span>
                                    <span
                                        style="font-weight:600;font-family:monospace">{{ \App\Support\CurrencyHelper::format($subtotal, 2) }}</span>
                                </div>
                                <div
                                    style="display:flex;justify-content:space-between;padding:4px 0;font-size:13px;align-items:center">
                                    <span class="ih-muted inv-label">Tax</span>
                                    <input type="number" wire:model.live="poHeader.tax_amount" step="0.01" min="0"
                                        style="width:100px;padding:4px 8px;border:1px solid var(--ih-line);border-radius:6px;font-size:13px;text-align:right;background:transparent">
                                </div>
                                <div
                                    style="display:flex;justify-content:space-between;padding:4px 0;font-size:13px;align-items:center">
                                    <span class="ih-muted inv-label">Shipping</span>
                                    <input type="number" wire:model.live="poHeader.shipping_cost" step="0.01" min="0"
                                        style="width:100px;padding:4px 8px;border:1px solid var(--ih-line);border-radius:6px;font-size:13px;text-align:right;background:transparent">
                                </div>
                                <div
                                    style="display:flex;justify-content:space-between;padding:8px 0 0;margin-top:6px;border-top:2px solid #4f46e5;font-size:16px;font-weight:800">
                                    <span>Total</span>
                                    <span
                                        style="color:#4f46e5;font-family:monospace">{{ \App\Support\CurrencyHelper::format($total, 2) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Actions --}}
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showPOModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove
                                wire:target="submitPO">{!! $editingPOId ? $iSave . ' Update PO' : $iCart . ' Create PO' !!}</span>
                            <span wire:loading wire:target="submitPO">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ─── Requisition Builder Builder ──────────────────── --}}
    @if($showRequisitionModal ?? false)
        <div class="ih-overlay" role="dialog" aria-modal="true">
            <div style="background:var(--ih-surface);width:100%;max-width:900px;border-radius:16px;box-shadow:0 10px 25px rgba(0,0,0,0.15);overflow:hidden;display:flex;flex-direction:column;max-height:90vh;">
                <!-- Header -->
                <div style="padding:24px 32px;border-bottom:1px solid var(--ih-line);display:flex;justify-content:space-between;align-items:center;background:var(--ih-subtle);">
                    <div style="display:flex;align-items:center;gap:12px;">
                        <div style="width:40px;height:40px;border-radius:10px;background:#4f46e5;color:white;display:flex;align-items:center;justify-content:center;">
                            {!! $iCart !!}
                        </div>
                        <div>
                            <h2 style="margin:0;font-size:18px;font-weight:800;color:var(--ih-text);letter-spacing:-.01em;">
                                Create Material Requisition
                            </h2>
                            <div style="font-size:13px;color:var(--ih-text-faint);margin-top:2px;font-weight:500;">
                                Internal issue request for site or team.
                            </div>
                        </div>
                    </div>
                    <button class="ih-btn ih-btn--ghost" wire:click="$set('showRequisitionModal', false)" type="button">
                        <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit.prevent="submitRequisition" style="display:flex;flex-direction:column;min-height:0;flex:1;">
                    <!-- Scrollable Body -->
                    <div style="padding:32px;overflow-y:auto;flex:1;background:#fcfcfd;">
                        @if($errors->any())
                            <div style="margin-bottom:24px;background:#fee2e2;color:#ef4444;padding:12px;border-radius:8px;font-size:13px;">
                                <ul style="margin:0;padding-left:16px;">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="ih-grid-3">
                            <div class="inv-field">
                                <label class="ih-label">Warehouse/Store (Optional)</label>
                                <select class="ih-input" wire:model.defer="reqHeader.warehouse_id">
                                    <option value="">Any available</option>
                                    @foreach(\App\Models\Warehouse::where('company_id', $this->cid())->get() as $wh)
                                        <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="inv-field">
                                <label class="ih-label">Priority <span style="color:#ef4444">*</span></label>
                                <select class="ih-input" wire:model.defer="reqHeader.priority" required>
                                    <option value="low">Low</option>
                                    <option value="normal">Normal</option>
                                    <option value="high">High</option>
                                    <option value="urgent">Urgent</option>
                                </select>
                            </div>
                            <div class="inv-field">
                                <label class="ih-label">Date Required <span style="color:#ef4444">*</span></label>
                                <input class="ih-input" type="date" wire:model.defer="reqHeader.required_date" required>
                            </div>
                        </div>

                        <div class="inv-field" style="margin-bottom:32px;">
                            <label class="ih-label">Purpose <span style="color:#ef4444">*</span></label>
                            <input class="ih-input" type="text" wire:model.defer="reqHeader.purpose" required placeholder="e.g. For Phase 1 plumbing works">
                        </div>

                        <!-- Requisition Lines -->
                        <div style="background:var(--ih-surface);border:1px solid var(--ih-line);border-radius:12px;overflow:hidden;box-shadow:0 1px 2px rgba(0,0,0,0.02);">
                            <div style="background:var(--ih-subtle);padding:12px 20px;border-bottom:1px solid var(--ih-line);display:flex;justify-content:space-between;align-items:center;">
                                <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--ih-text-soft);">Requested Items</h3>
                            </div>

                            <table class="ih-table">
                                <thead style="background:var(--ih-subtle);border-bottom:1px solid var(--ih-line);">
                                    <tr>
                                        <th style="width:40%">Product / Item</th>
                                        <th style="width:15%">Quantity</th>
                                        <th>Description / Notes</th>
                                        <th style="width:50px"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($reqItems as $index => $item)
                                        <tr>
                                            <td>
                                                <select class="ih-input" wire:model="reqItems.{{ $index }}.product_id" required>
                                                    <option value="">Select Product...</option>
                                                    @foreach($this->getProductOptions() as $val => $label)
                                                        <option value="{{ $val }}">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                @error("reqItems.{$index}.product_id") <span style="color:red;font-size:11px;">Required</span> @enderror
                                            </td>
                                            <td>
                                                <input class="ih-input" type="number" wire:model="reqItems.{{ $index }}.quantity_requested" required min="1" step="1">
                                            </td>
                                            <td>
                                                <input class="ih-input" type="text" wire:model.defer="reqItems.{{ $index }}.notes" placeholder="Optional notes">
                                            </td>
                                            <td style="text-align:center">
                                                @if(count($reqItems) > 1)
                                                    <button class="ih-btn ih-btn--ghost ih-btn--sm" type="button" wire:click="removeReqItem({{ $index }})" title="Remove Line">
                                                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                        </svg>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>

                            <div style="padding:12px 20px;background:var(--ih-subtle);border-top:1px solid var(--ih-line);">
                                <button class="ih-btn ih-btn--ghost ih-btn--sm" type="button" wire:click="addReqItem">
                                    + Add Item Line
                                </button>
                            </div>
                        </div>

                    </div>

                    <!-- Footer -->
                    <div class="ih-dialog__foot" style="margin:0;bottom:0">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showRequisitionModal', false)">
                            Cancel
                        </button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitRequisition">Submit Requisition</span>
                            <span wire:loading wire:target="submitRequisition">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ QUICK CREATE WAREHOUSE MODAL ═══════════════ --}}
    @if($showQuickWarehouseModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showQuickWarehouseModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showQuickWarehouseModal', false)">
            <div class="ih-dialog" style="max-width:440px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iStore !!} New Warehouse</h3>
                    <button class="ih-close" wire:click="$set('showQuickWarehouseModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitQuickWarehouse">
                    <div class="ih-grid-2">
                        <div style="grid-column:span 2">
                            <label class="ih-label">Name
                                *</label>
                            <input class="ih-input" type="text" wire:model="quickWarehouseForm.name" required placeholder="Main Warehouse">
                        </div>
                        <div>
                            <label class="ih-label">Code</label>
                            <input class="ih-input" type="text" wire:model="quickWarehouseForm.code" placeholder="WH-01">
                        </div>
                        <div>
                            <label class="ih-label">City</label>
                            <input class="ih-input" type="text" wire:model="quickWarehouseForm.city" placeholder="Kampala">
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Address</label>
                            <input class="ih-input" type="text" wire:model="quickWarehouseForm.address" placeholder="Optional address...">
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showQuickWarehouseModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitQuickWarehouse">{!! $iStore !!} Create</span>
                            <span wire:loading wire:target="submitQuickWarehouse">Creating...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ QUICK CREATE SUPPLIER MODAL ═══════════════ --}}
    @if($showQuickSupplierModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showQuickSupplierModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showQuickSupplierModal', false)">
            <div class="ih-dialog" style="max-width:480px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">
                        {!! $ico('M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z', 18) !!}
                        New Supplier
                    </h3>
                    <button class="ih-close" wire:click="$set('showQuickSupplierModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitQuickSupplier">
                    <div class="ih-grid-2">
                        <div style="grid-column:span 2">
                            <label class="ih-label">Supplier
                                Name *</label>
                            <input class="ih-input" type="text" wire:model="quickSupplierForm.name" required placeholder="ABC Supplies Ltd">
                        </div>
                        <div>
                            <label class="ih-label">Contact
                                Person</label>
                            <input class="ih-input" type="text" wire:model="quickSupplierForm.contact_person" placeholder="John Doe">
                        </div>
                        <div>
                            <label class="ih-label">Phone</label>
                            <input class="ih-input" type="text" wire:model="quickSupplierForm.phone" placeholder="+256 700 000000">
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Email</label>
                            <input class="ih-input" type="email" wire:model="quickSupplierForm.email" placeholder="supplier@example.com">
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showQuickSupplierModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitQuickSupplier">{!! $iPlus !!} Create</span>
                            <span wire:loading wire:target="submitQuickSupplier">Creating...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════ QUICK-ADD PRODUCT MODAL ═══════════ --}}
    @if($showQuickProductModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showQuickProductModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showQuickProductModal', false)">
            <div class="ih-dialog" style="max-width:480px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">
                        {!! $ico('M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z', 18) !!}
                        New Product
                    </h3>
                    <button class="ih-close" wire:click="$set('showQuickProductModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitQuickProduct">
                    <div class="ih-grid-2">
                        <div style="grid-column:span 2">
                            <label class="ih-label">Product
                                Name *</label>
                            <input class="ih-input" type="text" wire:model="quickProductForm.name" required placeholder="Portland Cement 50kg">
                        </div>
                        <div>
                            <label class="ih-label">SKU</label>
                            <input class="ih-input" type="text" wire:model="quickProductForm.sku" placeholder="CEM-50KG">
                        </div>
                        <div>
                            <label class="ih-label">Unit</label>
                            <select class="ih-input" wire:model="quickProductForm.unit_of_measure">
                                @foreach(\App\Models\Product::$units as $k => $v)
                                    <option value="{{ $k }}">{{ $v }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Cost
                                Price</label>
                            <input class="ih-input" type="number" wire:model="quickProductForm.cost_price" step="0.01" min="0">
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showQuickProductModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitQuickProduct">{!! $iPlus !!} Create</span>
                            <span wire:loading wire:target="submitQuickProduct">Creating...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════ ASSET DETAIL / TIMELINE MODAL ═══════════ --}}
    @if($showAssetDetailModal && $assetDetail)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showAssetDetailModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showAssetDetailModal', false)">
            <div class="ih-dialog" style="max-width:700px">
                {{-- Header --}}
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px">
                    <div>
                        <h3 class="ih-dialog__title">{{ $assetDetail['_display_name'] }}</h3>
                        <div style="font-size:12px;color:var(--ih-text-faint);font-family:monospace;margin-top:2px">
                            {{ $assetDetail['asset_tag'] ?? '' }}
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:10px">
                        <img src="{{ $assetDetail['_qr_url'] }}" alt="QR"
                            style="width:60px;height:60px;border-radius:6px;border:1px solid var(--ih-line)">
                        <button class="ih-close" wire:click="$set('showAssetDetailModal', false)" type="button" aria-label="Close">&times;</button>
                    </div>
                </div>

                {{-- Info Grid --}}
                <div class="ih-grid-3">
                    @php
                        $sc = ['available' => ['#dcfce7', '#16a34a'], 'assigned' => ['#dbeafe', '#2563eb'], 'maintenance' => ['#fef3c7', '#d97706'], 'retired' => ['#f3f4f6', '#6b7280'], 'lost' => ['#fee2e2', '#ef4444'], 'disposed' => ['#fecaca', '#dc2626']];
                        $s = $sc[$assetDetail['status'] ?? ''] ?? ['#f3f4f6', '#6b7280'];
                    @endphp
                    <div style="background:var(--ih-subtle);border-radius:10px;padding:12px">
                        <div
                            style="font-size:10px;text-transform:uppercase;color:var(--ih-text-faint);letter-spacing:.5px;font-weight:700;margin-bottom:4px">
                            Status</div>
                        <span
                            style="padding:3px 10px;border-radius:6px;font-size:12px;font-weight:600;background:{{ $s[0] }};color:{{ $s[1] }}">{{ $assetDetail['_status_label'] }}</span>
                    </div>
                    <div style="background:var(--ih-subtle);border-radius:10px;padding:12px">
                        <div
                            style="font-size:10px;text-transform:uppercase;color:var(--ih-text-faint);letter-spacing:.5px;font-weight:700;margin-bottom:4px">
                            Condition</div>
                        <div style="font-weight:600;font-size:14px">{{ $assetDetail['_condition_label'] }}</div>
                    </div>
                    <div style="background:var(--ih-subtle);border-radius:10px;padding:12px">
                        <div
                            style="font-size:10px;text-transform:uppercase;color:var(--ih-text-faint);letter-spacing:.5px;font-weight:700;margin-bottom:4px">
                            Book Value</div>
                        <div style="font-weight:700;font-size:16px;font-family:monospace">
                            {{ \App\Support\CurrencyHelper::format($assetDetail['_book_value'], 0) }}
                        </div>
                    </div>
                    <div style="background:var(--ih-subtle);border-radius:10px;padding:12px">
                        <div
                            style="font-size:10px;text-transform:uppercase;color:var(--ih-text-faint);letter-spacing:.5px;font-weight:700;margin-bottom:4px">
                            Holder</div>
                        <div style="font-weight:600;font-size:13px">{{ $assetDetail['_holder_name'] ?? '—' }}</div>
                    </div>
                    <div style="background:var(--ih-subtle);border-radius:10px;padding:12px">
                        <div
                            style="font-size:10px;text-transform:uppercase;color:var(--ih-text-faint);letter-spacing:.5px;font-weight:700;margin-bottom:4px">
                            Location</div>
                        <div style="font-weight:600;font-size:13px">
                            {{ $assetDetail['current_location'] ?? $assetDetail['_warehouse_name'] ?? '—' }}
                        </div>
                    </div>
                    <div style="background:var(--ih-subtle);border-radius:10px;padding:12px">
                        <div
                            style="font-size:10px;text-transform:uppercase;color:var(--ih-text-faint);letter-spacing:.5px;font-weight:700;margin-bottom:4px">
                            Product</div>
                        <div style="font-weight:600;font-size:13px">{{ $assetDetail['_product_name'] ?? '—' }}</div>
                    </div>
                </div>

                {{-- Purchase / Depreciation --}}
                <div
                    style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:8px;font-size:12px;margin-bottom:20px;padding:12px;background:var(--ih-subtle);border-radius:10px">
                    <div><span class="ih-muted">Purchase:</span>
                        <strong>{{ \App\Support\CurrencyHelper::format($assetDetail['purchase_cost'] ?? 0, 0) }}</strong>
                    </div>
                    <div><span class="ih-muted">Date:</span>
                        <strong>{{ $assetDetail['purchase_date'] ? \Carbon\Carbon::parse($assetDetail['purchase_date'])->format('M d, Y') : '—' }}</strong>
                    </div>
                    <div><span class="ih-muted">Useful Life:</span>
                        <strong>{{ $assetDetail['useful_life_years'] ?? '—' }} yrs</strong>
                    </div>
                    <div><span class="ih-muted">Salvage:</span>
                        <strong>{{ \App\Support\CurrencyHelper::format($assetDetail['salvage_value'] ?? 0, 0) }}</strong>
                    </div>
                </div>

                {{-- Activity Timeline --}}
                <div style="margin-bottom:12px">
                    <h4 style="font-size:14px;font-weight:700;margin:0 0 12px 0;display:flex;align-items:center;gap:6px">
                        {!! $iClock !!}
                        Activity Timeline <span
                            style="font-size:11px;font-weight:500;color:var(--ih-text-faint)">({{ count($assetTimeline) }} events)</span>
                    </h4>
                    <div style="max-height:300px;overflow-y:auto;border:1px solid var(--ih-line);border-radius:10px">
                        @forelse($assetTimeline as $event)
                            <div style="padding:10px 14px;border-bottom:1px solid #f9fafb;display:flex;gap:10px;align-items:flex-start;font-size:12px"
                                onmouseenter="this.style.background='#f9fafb'" onmouseleave="this.style.background=''">
                                @php
                                    $eventIcons = ['checkout' => $iCheckout, 'checkin' => $iCheckin, 'transfer' => $iTransfer, 'maintenance' => $iWrench, 'retire' => $iPause, 'lost' => $iWarn, 'dispose' => $iTrash];
                                @endphp
                                <span
                                    style="flex-shrink:0;color:var(--ih-text-faint)">{!! $eventIcons[$event['icon']] ?? $iClipboard !!}</span>
                                <div style="flex:1;min-width:0">
                                    <div style="font-weight:600;color:var(--ih-text)">{{ $event['action'] }}
                                        @if($event['to']) <span style="color:var(--ih-text-faint);font-weight:400">→
                                        {{ $event['to'] }}</span> @endif
                                    </div>
                                    @if($event['location'])
                                    <div class="ih-muted">{!! $iMapPin !!} {{ $event['location'] }}</div> @endif
                                    @if($event['notes'])
                                    <div style="color:var(--ih-text-faint);margin-top:2px">{{ Str::limit($event['notes'], 80) }}</div> @endif
                                    @if(isset($event['cost']) && $event['cost'] > 0)
                                        <span
                                            style="color:#d97706;font-weight:600">{{ \App\Support\CurrencyHelper::format($event['cost'], 0) }}</span>
                                    @endif
                                </div>
                                <div style="text-align:right;flex-shrink:0;white-space:nowrap">
                                    <div style="color:var(--ih-text-faint);font-weight:600">{{ $event['date'] ?? '—' }}</div>
                                    <div style="color:var(--ih-text-faint);font-size:11px">{{ $event['by'] }}</div>
                                </div>
                            </div>
                        @empty
                            <div style="padding:24px;text-align:center;color:var(--ih-text-faint)">No activity recorded yet</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ═══════════ TRANSFER ASSET MODAL ═══════════ --}}
    @if($showTransferAssetModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showTransferAssetModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showTransferAssetModal', false)">
            <div class="ih-dialog" style="max-width:440px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iTransfer !!} Transfer Asset</h3>
                    <button class="ih-close" wire:click="$set('showTransferAssetModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitTransferAsset">
                    <div style="display:grid;gap:12px;margin-bottom:16px">
                        <div>
                            <label class="ih-label">Warehouse</label>
                            <x-searchable-select :wire-model="'transferAssetForm.warehouse_id'"
                                :options="$this->getWarehouseOptions()" placeholder="-- Select Warehouse --" />
                        </div>
                        <div>
                            <label class="ih-label">Location
                                / Area</label>
                            <input class="ih-input" type="text" wire:model="transferAssetForm.location" placeholder="e.g. Building A, Floor 3">
                        </div>
                        <div>
                            <label class="ih-label">Notes</label>
                            <textarea class="ih-input" wire:model="transferAssetForm.notes" rows="2" placeholder="Reason for transfer..."></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showTransferAssetModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitTransferAsset">{!! $iTransfer !!} Transfer</span>
                            <span wire:loading wire:target="submitTransferAsset">Transferring...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════ DISPOSE / RETIRE / LOST MODAL ═══════════ --}}
    @if($showDisposeAssetModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showDisposeAssetModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showDisposeAssetModal', false)">
            @php
                $dColors = ['retire' => ['#d97706', '#fef3c7', $ico('M14.25 9v6m-4.5 0V9M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 14), 'Retire Asset'], 'dispose' => ['#dc2626', '#fee2e2', $ico('M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0', 14), 'Dispose Asset'], 'lost' => ['#ef4444', '#fee2e2', $ico('M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z', 14), 'Report Lost']];
                $dc = $dColors[$disposeAssetForm['action'] ?? 'retire'] ?? $dColors['retire'];
            @endphp
            <div class="ih-dialog" style="max-width:440px">
                <div class="ih-dialog__head">
                    <h3
                        style="font-size:18px;font-weight:800;margin:0;color:{{ $dc[0] }};display:flex;align-items:center;gap:6px">
                        {!! $dc[2] !!} {{ $dc[3] }}
                    </h3>
                    <button class="ih-close" wire:click="$set('showDisposeAssetModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <div
                    style="background:{{ $dc[1] }};border-radius:8px;padding:10px 14px;font-size:12px;color:{{ $dc[0] }};margin-bottom:16px;font-weight:500">
                    {!! $iWarn !!} This action will change the asset status. This is recorded in the audit trail.
                </div>
                <form wire:submit="submitDisposeAsset">
                    <div style="display:grid;gap:12px;margin-bottom:16px">
                        <div>
                            <label class="ih-label">Reason
                                *</label>
                            <textarea class="ih-input" wire:model="disposeAssetForm.reason" rows="2" required placeholder="Explain why this asset is being {{ $disposeAssetForm['action'] ?? 'retired' }}..."></textarea>
                        </div>
                        @if(($disposeAssetForm['action'] ?? '') === 'dispose')
                            <div>
                                <label class="ih-label">Disposal
                                    Method</label>
                                <select class="ih-input" wire:model="disposeAssetForm.disposal_method">
                                    <option value="">-- Select --</option>
                                    @foreach(\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\InventoryPage::$disposalMethods as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <label class="ih-label">Additional
                                Notes</label>
                            <textarea class="ih-input" wire:model="disposeAssetForm.notes" rows="2" placeholder="Any additional details..."></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showDisposeAssetModal', false)">Cancel</button>
                        <button type="submit"
                            style="padding:8px 20px;border-radius:8px;border:none;background:{{ $dc[0] }};color:white;font-size:13px;font-weight:700;cursor:pointer">
                            <span wire:loading.remove wire:target="submitDisposeAsset">{!! $dc[2] !!} Confirm</span>
                            <span wire:loading wire:target="submitDisposeAsset">Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════ UPDATE CONDITION MODAL ═══════════ --}}
    @if($showConditionModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showConditionModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showConditionModal', false)">
            <div class="ih-dialog" style="max-width:400px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iClipboard !!} Update Condition</h3>
                    <button class="ih-close" wire:click="$set('showConditionModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitConditionUpdate">
                    <div style="display:grid;gap:12px;margin-bottom:16px">
                        <div>
                            <label class="ih-label">Condition
                                *</label>
                            <div style="display:flex;flex-wrap:wrap;gap:6px">
                                @foreach(\App\Models\Asset::$conditions as $k => $v)
                                    <label
                                        style="display:flex;align-items:center;gap:6px;padding:8px 14px;border:2px solid {{ ($conditionForm['condition'] ?? '') === $k ? '#4f46e5' : 'var(--ih-line)' }};border-radius:8px;cursor:pointer;font-size:13px;font-weight:{{ ($conditionForm['condition'] ?? '') === $k ? '700' : '500' }};background:{{ ($conditionForm['condition'] ?? '') === $k ? '#eef2ff' : 'white' }};transition:all .15s">
                                        <input type="radio" wire:model.live="conditionForm.condition" value="{{ $k }}"
                                            style="display:none">
                                        {{ $v }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Meter
                                / Hour Reading</label>
                            <input class="ih-input" type="number" wire:model="conditionForm.meter_reading" step="0.1" min="0" placeholder="Current reading">
                        </div>
                        <div>
                            <label class="ih-label">Notes</label>
                            <textarea class="ih-input" wire:model="conditionForm.notes" rows="2" placeholder="Inspection notes..."></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showConditionModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitConditionUpdate">Update</span>
                            <span wire:loading wire:target="submitConditionUpdate">Updating...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════ EDIT ASSET MODAL ═══════════ --}}
    @if($showEditAssetModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showEditAssetModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showEditAssetModal', false)">
            <div class="ih-dialog" style="max-width:520px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">{!! $iPencil !!} Edit Asset</h3>
                    <button class="ih-close" wire:click="$set('showEditAssetModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <form wire:submit="submitEditAsset">
                    <div class="ih-grid-2">
                        <div style="grid-column:span 2">
                            <label class="ih-label">Asset
                                Name</label>
                            <input class="ih-input" type="text" wire:model="editAssetForm.name" placeholder="e.g. CAT 320 Excavator">
                        </div>
                        <div>
                            <label class="ih-label">Serial
                                Number</label>
                            <input class="ih-input" type="text" wire:model="editAssetForm.serial_number">
                        </div>
                        <div>
                            <label class="ih-label">Purchase
                                Cost ($)</label>
                            <input class="ih-input" type="number" wire:model="editAssetForm.purchase_cost" step="0.01" min="0">
                        </div>
                        <div>
                            <label class="ih-label">Purchase
                                Date</label>
                            <input class="ih-input" type="date" wire:model="editAssetForm.purchase_date">
                        </div>
                        <div>
                            <label class="ih-label">Warranty
                                Expiry</label>
                            <input class="ih-input" type="date" wire:model="editAssetForm.warranty_expiry">
                        </div>
                        <div>
                            <label class="ih-label">Useful
                                Life (Years)</label>
                            <input class="ih-input" type="number" wire:model="editAssetForm.useful_life_years" min="1">
                        </div>
                        <div>
                            <label class="ih-label">Salvage
                                Value ($)</label>
                            <input class="ih-input" type="number" wire:model="editAssetForm.salvage_value" step="0.01" min="0">
                        </div>
                        <div>
                            <label class="ih-label">Meter
                                Reading</label>
                            <input class="ih-input" type="number" wire:model="editAssetForm.meter_reading" step="0.1" min="0">
                        </div>
                        <div>
                            <label class="ih-label">Meter
                                Unit</label>
                            <select class="ih-input" wire:model="editAssetForm.meter_unit">
                                <option value="">-- None --</option>
                                @foreach(\App\Models\Asset::$meterUnits as $k => $v) <option value="{{ $k }}">{{ $v }}
                                </option> @endforeach
                            </select>
                        </div>
                        <div style="grid-column:span 2">
                            <label class="ih-label">Notes</label>
                            <textarea class="ih-input" wire:model="editAssetForm.notes" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showEditAssetModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitEditAsset">{!! $iSave !!} Save Changes</span>
                            <span wire:loading wire:target="submitEditAsset">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════ REPLACE ASSET MODAL ═══════════ --}}
    @if($showReplaceAssetModal ?? false)
        <div class="ih-overlay ih-overlay--top" wire:click.self="$set('showReplaceAssetModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showReplaceAssetModal', false)">
            <div class="ih-dialog" style="max-width:520px">
                <div class="ih-dialog__head">
                    <h3 class="ih-dialog__title">
                        {!! $iTransfer !!} Replace Asset
                    </h3>
                    <button class="ih-close" wire:click="$set('showReplaceAssetModal', false)" type="button" aria-label="Close">&times;</button>
                </div>
                <div
                    style="background:#dbeafe;border-radius:8px;padding:10px 14px;font-size:12px;color:#1e40af;margin-bottom:16px;font-weight:500">
                    {!! $iEye !!} This will retire the current asset and create a new replacement asset linked to it.
                </div>
                <form wire:submit="submitReplaceAsset">
                    <div style="display:grid;gap:12px;margin-bottom:16px">
                        {{-- Reason --}}
                        <div>
                            <label class="ih-label">Reason
                                for Replacement *</label>
                            <textarea class="ih-input" wire:model="replaceAssetForm.reason" rows="2" required placeholder="Why is this asset being replaced?"></textarea>
                        </div>
                        <div style="border-top:1px solid var(--ih-line);padding-top:12px">
                            <div style="font-size:12px;font-weight:700;color:var(--ih-text-soft);margin-bottom:8px">New Replacement
                                Asset</div>
                        </div>
                        {{-- Name + Serial --}}
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Asset
                                    Name *</label>
                                <input class="ih-input" type="text" wire:model="replaceAssetForm.new_asset_name" required>
                            </div>
                            <div>
                                <label class="ih-label">Serial
                                    Number</label>
                                <input class="ih-input" type="text" wire:model="replaceAssetForm.new_serial_number">
                            </div>
                        </div>
                        {{-- Cost + Date --}}
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Purchase
                                    Cost ($)</label>
                                <input class="ih-input" type="number" wire:model="replaceAssetForm.new_purchase_cost" step="0.01" min="0">
                            </div>
                            <div>
                                <label class="ih-label">Purchase
                                    Date</label>
                                <input class="ih-input" type="date" wire:model="replaceAssetForm.new_purchase_date">
                            </div>
                        </div>
                        {{-- Warranty + Condition --}}
                        <div class="ih-grid-2">
                            <div>
                                <label class="ih-label">Warranty
                                    Expiry</label>
                                <input class="ih-input" type="date" wire:model="replaceAssetForm.new_warranty_expiry">
                            </div>
                            <div>
                                <label class="ih-label">Condition</label>
                                <select class="ih-input" wire:model="replaceAssetForm.new_condition">
                                    @foreach(\App\Models\Asset::$conditions as $k => $v) <option value="{{ $k }}">{{ $v }}
                                    </option> @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="ih-label">Additional
                                Notes</label>
                            <textarea class="ih-input" wire:model="replaceAssetForm.notes" rows="2" placeholder="Any additional details..."></textarea>
                        </div>
                    </div>
                    <div class="ih-dialog__foot">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showReplaceAssetModal', false)">Cancel</button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitReplaceAsset">{!! $iTransfer !!} Replace & Create
                                New</span>
                            <span wire:loading wire:target="submitReplaceAsset">Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ═══════════════ DELIVERY NOTES TAB ═══════════════ --}}
    @if($activeInventoryTab === 'delivery_notes')
        <div class="ih-bar">
@if($canManage)
            <button class="ih-btn" wire:click="initNewDN">
                {!! $iPlus !!} New Delivery Note
            </button>
@endif
        </div>

        <table class="ih-table">
            <thead>
                <tr>
                    <th>DN #</th>
                    <th>Destination</th>
                    <th>Vehicle</th>
                    <th>Driver</th>
                    <th style="text-align:center">Items</th>
                    <th>Status</th>
                    <th>Dispatch</th>
                    <th>Milestone</th>
                    <th style="text-align:center">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->getDeliveryNotes() as $dn)
                    @php
                        $statusColors = ['draft' => '#6b7280', 'dispatched' => '#f59e0b', 'in_transit' => '#3b82f6', 'delivered' => '#10b981', 'partial' => '#d97706'];
                    @endphp
                    <tr>
                        <td style="font-weight:600">{{ $dn->dn_number }}</td>
                        <td>
                            <div style="font-weight:600">{{ $dn->destination ?? '—' }}</div>
                            @if($dn->destination_contact)<div style="font-size:11px;color:var(--ih-text-faint)">{{ $dn->destination_contact }}</div>@endif
                        </td>
                        <td>{{ $dn->vehicle_number ?? '—' }}</td>
                        <td>{{ $dn->driver_name ?? '—' }}</td>
                        <td style="text-align:center">
                            <span style="background:#eef2ff;color:#4f46e5;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:700;">{{ $dn->items->count() }}</span>
                        </td>
                        <td>
                            <span style="padding:3px 10px;border-radius:99px;font-size:10px;font-weight:700;color:white;background:{{ $statusColors[$dn->status] ?? '#6b7280' }}">
                                {{ \App\Models\DeliveryNote::$statuses[$dn->status] ?? $dn->status }}
                            </span>
                        </td>
                        <td>{{ $dn->dispatch_date?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $dn->milestone?->name ?? '—' }}</td>
                        <td style="text-align:center">
                            @if($dn->status !== 'delivered')
@if($canManage)
                                <button class="ih-btn ih-btn--sm" wire:click="markDNDelivered({{ $dn->id }})" wire:confirm="Mark this delivery note as delivered?">
                                    ✓ Delivered
                                </button>
@endif
                            @else
                                <span style="font-size:11px;color:#10b981;font-weight:600">✓ Completed</span>
                            @endif
                        </td>
                    </tr>
                    @if($dn->items->count())
                        <tr>
                            <td colspan="9" style="padding:0 12px 10px 40px;">
                                <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                    @foreach($dn->items as $di)
                                        <span style="background:var(--ih-subtle);padding:3px 10px;border-radius:6px;font-size:11px;">
                                            {{ $di->product?->name ?? $di->description }} × {{ number_format($di->quantity_dispatched) }} {{ $di->unit }}
                                            @if($dn->status === 'delivered' && $di->condition !== 'good')
                                                <span style="color:#ef4444;font-weight:600;">⚠ {{ $di->condition }}</span>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="9" style="text-align:center;padding:40px;color:var(--ih-text-faint);">
                            <div style="margin-bottom:8px">{!! $iTruck !!}</div>
                            <div style="font-weight:600;">No Delivery Notes</div>
                            <div style="font-size:12px;">Create delivery notes to track dispatches to site.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    {{-- ═══════════════ STOCK MONITOR TAB ═══════════════ --}}
    @if($activeInventoryTab === 'stock_monitor')
        @php $storesSummary = $this->getAllStoresStockSummary(); @endphp

        {{-- Store-level summary cards --}}
        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap:16px; margin-bottom:24px;">
            @forelse($storesSummary as $ws)
                <div style="background:var(--ih-surface);border:1px solid var(--ih-line);border-radius:12px;padding:16px;cursor:pointer;transition:all .2s;"
                     wire:click="openStockMonitor({{ $ws['id'] }})"
                     onmouseover="this.style.borderColor='#4f46e5';this.style.boxShadow='0 4px 12px rgba(79,70,229,0.1)'"
                     onmouseout="this.style.borderColor='#e5e7eb';this.style.boxShadow='none'">
                    <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                        <div style="width:42px;height:42px;border-radius:10px;background:linear-gradient(135deg,#dbeafe,#e0e7ff);display:flex;align-items:center;justify-content:center;">
                            {!! $ico('M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35', 24) !!}
                        </div>
                        <div>
                            <div style="font-weight:700;font-size:15px">{{ $ws['name'] }}</div>
                            <div style="font-size:11px;color:var(--ih-text-faint)">{{ $ws['code'] ?? '—' }}</div>
                        </div>
                    </div>

                    <div class="ih-grid-2">
                        <div><span class="ih-muted">Products:</span> <strong>{{ number_format($ws['total_products']) }}</strong></div>
                        <div><span class="ih-muted">Total Qty:</span> <strong>{{ number_format($ws['total_quantity']) }}</strong></div>
                        <div><span class="ih-muted">Value:</span> <strong>{{ \App\Support\CurrencyHelper::formatCompact($ws['total_value']) }}</strong></div>
                        <div>
                            @if($ws['low_stock'] > 0)
                                <span style="color:#f59e0b;font-weight:700">⚠ {{ $ws['low_stock'] }} low</span>
                            @elseif($ws['out_of_stock'] > 0)
                                <span style="color:#ef4444;font-weight:700">✕ {{ $ws['out_of_stock'] }} out</span>
                            @else
                                <span style="color:#10b981;font-weight:600">✓ Healthy</span>
                            @endif
                        </div>
                    </div>

                    <div style="text-align:center;margin-top:12px;padding-top:10px;border-top:1px solid var(--ih-line);">
                        <span style="font-size:11px;color:#4f46e5;font-weight:600;">Click to view full stock details →</span>
                    </div>
                </div>
            @empty
                <div style="grid-column:1/-1;text-align:center;padding:40px;color:var(--ih-text-faint);">
                    <div style="margin-bottom:8px">{!! $iSignal !!}</div>
                    <div style="font-weight:600;">No Stores to Monitor</div>
                    <div style="font-size:12px;">Add stores in the Stores tab first.</div>
                </div>
            @endforelse
        </div>

    @endif

    {{-- ═══════════════ PRODUCT TRACKING TAB ═══════════════ --}}
    @if($activeInventoryTab === 'tracking')
        @php $trackingSummary = $this->getProductTrackingSummary(); @endphp

        <div style="margin-bottom:16px;">
            <div style="font-size:13px;color:var(--ih-text-faint);margin-bottom:12px;">Track products through their lifecycle: Ordered → Received → Stored → Issued → In Transit → Delivered → Installed</div>

            {{-- Stage legend --}}
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:20px;">
                @foreach(\App\Models\ProductTracking::$stages as $sk => $sl)
                    <span style="display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:99px;font-size:11px;font-weight:600;background:{{ \App\Models\ProductTracking::$stageColors[$sk] }}20;color:{{ \App\Models\ProductTracking::$stageColors[$sk] }};">
                        <span style="width:8px;height:8px;border-radius:50%;background:{{ \App\Models\ProductTracking::$stageColors[$sk] }}"></span>
                        {{ $sl }}
                    </span>
                @endforeach
            </div>
        </div>

        <table class="ih-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th style="text-align:center">Current Stage</th>
                    <th>Location</th>
                    <th style="text-align:center">Events</th>
                    <th>Last Updated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($trackingSummary as $tp)
                    <tr>
                        <td style="font-weight:600">{{ $tp['name'] }}</td>
                        <td>{{ $tp['sku'] ?? '—' }}</td>
                        <td style="text-align:center">
                            <span style="padding:3px 12px;border-radius:99px;font-size:11px;font-weight:700;color:white;background:{{ $tp['latest_stage_color'] }}">
                                {{ $tp['latest_stage_label'] }}
                            </span>
                        </td>
                        <td>{{ $tp['latest_location'] }}</td>
                        <td style="text-align:center">
                            <span style="background:var(--ih-subtle);padding:2px 8px;border-radius:99px;font-size:11px;font-weight:600;">{{ $tp['total_events'] }}</span>
                        </td>
                        <td>{{ $tp['latest_date'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center;padding:40px;color:var(--ih-text-faint);">
                            <div style="margin-bottom:8px">{!! $iRoute !!}</div>
                            <div style="font-weight:600;">No Product Tracking Data</div>
                            <div style="font-size:12px;">Product movements will appear here as POs are received, goods are issued, and delivery notes dispatched.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    {{-- ═══════════════ DELIVERY NOTE MODAL ═══════════════ --}}
    @if($showDNModal)
        <div class="ih-overlay" wire:click.self="$set('showDNModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showDNModal', false)">
            <div style="background:var(--ih-surface);border-radius:16px;width:100%;max-width:900px;max-height:90vh;overflow-y:auto;padding:24px;" wire:click.stop>
                <h3 class="ih-dialog__title">🚚 New Delivery Note</h3>

                <form wire:submit.prevent="submitDN">
                    {{-- Header fields --}}
                    <div class="ih-grid-3">
                        <div>
                            <label class="ih-label">Destination / Site</label>
                            <input class="ih-input" type="text" wire:model="dnHeader.destination" placeholder="e.g. Karuma Dam Site A">
                        </div>
                        <div>
                            <label class="ih-label">Contact Person</label>
                            <input class="ih-input" type="text" wire:model="dnHeader.destination_contact" placeholder="Receiver name">
                        </div>
                        <div>
                            <label class="ih-label">Contact Phone</label>
                            <input class="ih-input" type="text" wire:model="dnHeader.destination_phone">
                        </div>
                    </div>

                    <div class="ih-grid-3">
                        <div>
                            <label class="ih-label">Vehicle Number</label>
                            <input class="ih-input" type="text" wire:model="dnHeader.vehicle_number" placeholder="e.g. UAA 123B">
                        </div>
                        <div>
                            <label class="ih-label">Driver Name</label>
                            <input class="ih-input" type="text" wire:model="dnHeader.driver_name">
                        </div>
                        <div>
                            <label class="ih-label">Driver Phone</label>
                            <input class="ih-input" type="text" wire:model="dnHeader.driver_phone">
                        </div>
                    </div>

                    <div class="ih-grid-3">
                        <div>
                            <label class="ih-label">From Warehouse</label>
                            <select class="ih-input" wire:model="dnHeader.warehouse_id">
                                <option value="">— Select —</option>
                                @foreach($this->getWarehouseOptions() as $wid => $wname)
                                    <option value="{{ $wid }}">{{ $wname }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="ih-label">Linked Milestone</label>
                            <select class="ih-input" wire:model="dnHeader.milestone_id">
                                <option value="">— None —</option>
                                @foreach($this->getMilestoneOptions() as $mid => $mname)
                                    <option value="{{ $mid }}">{{ $mname }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="ih-label">Dispatch Date</label>
                            <input class="ih-input" type="date" wire:model="dnHeader.dispatch_date">
                        </div>
                    </div>

                    {{-- Line items --}}
                    <div style="margin-bottom:16px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <label class="ih-label">Items to Deliver</label>
                            <button class="ih-btn ih-btn--ghost ih-btn--sm" type="button" wire:click="addDNItem">
                                {!! $iPlus !!} Add Item
                            </button>
                        </div>
                        <table class="ih-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Description</th>
                                    <th style="text-align:center;width:80px">Qty</th>
                                    <th style="text-align:center;width:90px">Unit</th>
                                    <th style="width:40px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dnItems as $idx => $di)
                                    <tr>
                                        <td>
                                            <select class="ih-input" wire:model="dnItems.{{ $idx }}.product_id">
                                                <option value="">— Select —</option>
                                                @foreach($this->getProductOptions() as $pid => $pname)
                                                    <option value="{{ $pid }}">{{ $pname }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <input class="ih-input" type="text" wire:model="dnItems.{{ $idx }}.description" placeholder="Description">
                                        </td>
                                        <td>
                                            <input class="ih-input" type="number" wire:model="dnItems.{{ $idx }}.quantity_dispatched" min="1">
                                        </td>
                                        <td>
                                            <select class="ih-input" wire:model="dnItems.{{ $idx }}.unit">
                                                @foreach(\App\Models\Product::$units as $uk => $ul)
                                                    <option value="{{ $uk }}">{{ $ul }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            @if(count($dnItems) > 1)
                                                <button type="button" wire:click="removeDNItem({{ $idx }})"
                                                    style="background:none;border:none;cursor:pointer;color:#ef4444;font-size:16px">✕</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Notes --}}
                    <div style="margin-bottom:16px;">
                        <label class="ih-label">Notes</label>
                        <textarea class="ih-input" wire:model="dnHeader.notes" rows="2"></textarea>
                    </div>

                    <div class="ih-bar">
                        <button class="ih-btn ih-btn--ghost" type="button" wire:click="$set('showDNModal', false)">
                            Cancel
                        </button>
                        <button class="ih-btn" type="submit">
                            <span wire:loading.remove wire:target="submitDN">Create & Dispatch</span>
                            <span wire:loading wire:target="submitDN">Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Stock Monitor Modal (full store detail) - Can be triggered from Stores or Stock Monitor Tab --}}
    @if($showStockMonitorModal)
        @php $smd = $this->getStockMonitorData(); @endphp
        <div class="ih-overlay" wire:click.self="$set('showStockMonitorModal', false)" role="dialog" aria-modal="true" x-on:keydown.escape.window="$wire.$set('showStockMonitorModal', false)">
            <div style="background:var(--ih-surface);width:100%;height:100vh;overflow-y:auto;padding:32px 48px;" wire:click.stop>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
                    <h3 class="ih-dialog__title">📊 Stock Monitor — {{ $smd['warehouse']->name ?? '' }}</h3>
                    <button class="ih-close" wire:click="$set('showStockMonitorModal', false)" aria-label="Close">✕</button>
                </div>

                @if(!empty($smd['summary']))
                    {{-- Summary cards --}}
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:12px;margin-bottom:20px;">
                        @foreach([
                                ['label' => 'Products', 'value' => $smd['summary']['total_items'], 'color' => '#4f46e5'],
                                ['label' => 'On Hand', 'value' => number_format($smd['summary']['total_on_hand']), 'color' => '#3b82f6'],
                                ['label' => 'Reserved', 'value' => number_format($smd['summary']['total_reserved']), 'color' => '#f59e0b'],
                                ['label' => 'Available', 'value' => number_format($smd['summary']['total_available']), 'color' => '#10b981'],
                                ['label' => 'Total Value', 'value' => \App\Support\CurrencyHelper::formatCompact($smd['summary']['total_value']), 'color' => '#7c3aed'],
                                ['label' => 'Low Stock', 'value' => $smd['summary']['low_stock_count'], 'color' => $smd['summary']['low_stock_count'] > 0 ? '#f59e0b' : '#10b981'],
                                ['label' => 'Out of Stock', 'value' => $smd['summary']['out_of_stock_count'], 'color' => $smd['summary']['out_of_stock_count'] > 0 ? '#ef4444' : '#10b981'],
                            ] as $card)
                                                                                    <div style="background:var(--ih-subtle);border-radius:10px;padding:12px;text-align:center;border:1px solid var(--ih-line);">
                                                                                        <div style="font-size:10px;text-transform:uppercase;font-weight:700;color:var(--ih-text-faint);letter-spacing:.05em">{{ $card['label'] }}</div>
                                                                                        <div style="font-size:20px;font-weight:800;color:{{ $card['color'] }};margin-top:4px;">{{ $card['value'] }}</div>
                                                                                    </div>
                        @endforeach
                    </div>

                    {{-- Item-by-item table --}}
                    <table class="ih-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th style="text-align:center">On Hand</th>
                                <th style="text-align:center">Reserved</th>
                                <th style="text-align:center">Available</th>
                                <th style="text-align:center">Reorder</th>
                                <th style="text-align:right">Value</th>
                                <th>Bin</th>
                                <th style="text-align:center">Status</th>
                                <th style="text-align:center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($smd['items'] as $si)
                                <tr style="border-bottom:1px solid var(--ih-line); {{ $si['is_out'] ? 'background:#fef2f2;' : ($si['is_low'] ? 'background:#fffbeb;' : '') }}">
                                    <td style="font-weight:600">{{ $si['product_name'] }}</td>
                                    <td>{{ $si['sku'] }}</td>
                                    <td style="text-align:center;font-weight:600">{{ number_format($si['on_hand']) }}</td>
                                    <td style="text-align:center">{{ number_format($si['reserved']) }}</td>
                                    <td style="text-align:center;font-weight:600">{{ number_format($si['available']) }}</td>
                                    <td style="text-align:center">{{ number_format($si['reorder_level']) }}</td>
                                    <td style="text-align:right;font-weight:600">{{ \App\Support\CurrencyHelper::format($si['stock_value'], 0) }}</td>
                                    <td>{{ $si['bin_location'] }}</td>
                                    <td style="text-align:center">
                                        @if($si['is_out'])
                                            <span style="padding:2px 8px;border-radius:99px;font-size:10px;font-weight:700;background:#fee2e2;color:#ef4444;">Out</span>
                                        @elseif($si['is_low'])
                                            <span style="padding:2px 8px;border-radius:99px;font-size:10px;font-weight:700;background:#fef3c7;color:#d97706;">Low</span>
                                        @else
                                            <span style="padding:2px 8px;border-radius:99px;font-size:10px;font-weight:700;background:#dcfce7;color:#16a34a;">OK</span>
                                        @endif
                                    </td>
                                    <td style="text-align:center">
                                        @if(!$si['is_out'])
@if($canRequest)
                                            <button class="ih-btn ih-btn--sm" wire:click="initNewRequisition({{ $si['product_id'] }})">Request</button>
@endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" style="text-align:center;padding:20px;color:var(--ih-text-faint);">No stock items in this store.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    @if(count($smd['low_stock']) > 0)
                        <div style="margin-top:16px;padding:12px;background:#fffbeb;border:1px solid #fef3c7;border-radius:10px;">
                            <div style="font-weight:700;font-size:13px;color:#d97706;margin-bottom:8px;">⚠ Low Stock Alerts</div>
                            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                @foreach($smd['low_stock'] as $ls)
                                    <span style="background:var(--ih-surface);border:1px solid #fcd34d;padding:4px 12px;border-radius:8px;font-size:12px;">
                                        <strong>{{ $ls['product_name'] }}</strong>: {{ $ls['on_hand'] }}/{{ $ls['reorder_level'] }} (need {{ $ls['deficit'] }} more)
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    @endif

    {{-- ═══════════════ INVENTORY REPORTS TAB ═══════════════ --}}
    @if($activeInventoryTab === 'inv_reports')
        @php
            $invReport  = $this->getStockValuationReport();
            $slowReport = $this->getSlowMovingReport(90);
            $expiryRep  = $this->getExpiryReport();
            $procReport = $this->getProcurementReport();
        @endphp

        {{-- Header --}}
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
            <div>
                <h2 style="font-size:20px;font-weight:800;margin:0;color:var(--ih-text);">📊 Inventory Intelligence Reports</h2>
                <p style="margin:4px 0 0;font-size:13px;color:var(--ih-text-faint);">URA-compliant stock valuation, expiry tracking &amp; procurement analysis</p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a class="ih-btn ih-btn--ghost" wire:click="exportReport('stock_valuation')">
                    {!! $ico('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12M12 16.5V3', 14) !!} Stock Value CSV
                </a>
                <a class="ih-btn ih-btn--ghost" wire:click="exportReport('slow_moving')">
                    {!! $ico('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12M12 16.5V3', 14) !!} Slow-Moving CSV
                </a>
                <a class="ih-btn ih-btn--ghost" wire:click="exportReport('expiry')">
                    {!! $ico('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12M12 16.5V3', 14) !!} Expiry CSV
                </a>
                <a class="ih-btn ih-btn--ghost" wire:click="exportReport('procurement')">
                    {!! $ico('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12M12 16.5V3', 14) !!} Procurement CSV
                </a>
            </div>
        </div>

        {{-- ── Stock Valuation Summary Cards ── --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px;margin-bottom:20px;">
            @php
                $valCards = [
                    ['label' => 'Total Inventory Value', 'value' => 'UGX ' . number_format($invReport['summary']['total_value'], 0), 'color' => '#4f46e5', 'bg' => '#eef2ff', 'icon' => 'M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['label' => 'Products Tracked', 'value' => number_format($invReport['summary']['total_products']), 'color' => '#059669', 'bg' => '#f0fdf4', 'icon' => 'M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9'],
                    ['label' => 'Below Minimum Level', 'value' => number_format($invReport['summary']['low_stock']), 'color' => '#dc2626', 'bg' => '#fef2f2', 'icon' => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z'],
                    ['label' => 'Slow-Moving Items', 'value' => number_format($slowReport['slow_moving_count']), 'color' => '#d97706', 'bg' => '#fffbeb', 'icon' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['label' => 'Expiry Alerts', 'value' => number_format($expiryRep['summary']['expired_count'] + $expiryRep['summary']['expiring_soon_count']), 'color' => '#be185d', 'bg' => '#fdf2f8', 'icon' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 9v7.5'],
                    ['label' => 'POs This Period', 'value' => number_format($procReport['po_summary']['total_pos']), 'color' => '#2563eb', 'bg' => '#eff6ff', 'icon' => 'M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z'],
                ];
            @endphp
            @foreach($valCards as $vc)
                <div style="background:{{ $vc['bg'] }};border:1px solid transparent;border-radius:12px;padding:14px;">
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                        <div style="width:34px;height:34px;border-radius:8px;background:{{ $vc['color'] }};display:flex;align-items:center;justify-content:center;">
                            {!! $ico($vc['icon'], 18) !!}
                        </div>
                        <span style="font-size:11px;font-weight:600;color:var(--ih-text-faint);text-transform:uppercase;letter-spacing:.5px;">{{ $vc['label'] }}</span>
                    </div>
                    <div style="font-size:22px;font-weight:800;color:{{ $vc['color'] }};">{{ $vc['value'] }}</div>
                </div>
            @endforeach
        </div>

        {{-- ── Section 1: Stock Valuation Table ── --}}
        <div class="ih-card" style="margin-bottom:20px">
            <div style="padding:14px 16px;border-bottom:1px solid var(--ih-line);display:flex;align-items:center;justify-content:space-between;">
                <div style="font-size:15px;font-weight:700;">📦 Stock Valuation by Product</div>
                <div style="font-size:12px;color:var(--ih-text-faint);">Total: <strong style="color:#4f46e5;">UGX {{ number_format($invReport['summary']['total_value'], 0) }}</strong></div>
            </div>
            <div style="overflow-x:auto;">
                <table class="ih-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th style="text-align:right">Unit Cost</th>
                            <th style="text-align:right">Qty On Hand</th>
                            <th style="text-align:right">Total Value</th>
                            <th style="text-align:center">Min/Max</th>
                            <th style="text-align:center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invReport['by_product'] as $item)
                            <tr onmouseenter="this.style.background='#f9fafb'" onmouseleave="this.style.background=''">
                                <td>
                                    <div style="font-weight:600;">{{ $item['product_name'] }}</div>
                                    <div style="font-size:11px;color:var(--ih-text-faint);">SKU: {{ $item['sku'] }} · {{ $item['unit'] }}</div>
                                </td>
                                <td>{{ $item['category'] }}</td>
                                <td style="padding:10px 14px;text-align:right;font-family:monospace;">UGX {{ number_format($item['unit_cost'], 0) }}</td>
                                <td style="text-align:right;font-weight:600">{{ number_format($item['total_units'], 0) }}</td>
                                <td style="padding:10px 14px;text-align:right;font-weight:700;font-family:monospace;color:#4f46e5;">UGX {{ number_format($item['total_value'], 0) }}</td>
                                <td style="text-align:center">
                                    <span style="color:#059669;">{{ $item['reorder_level'] }}</span> /
                                    @if($item['max_level'] > 0)
                                        <span style="color:#2563eb;">{{ $item['max_level'] }}</span>
                                    @else
                                        <span style="color:#d1d5db;">∞</span>
                                    @endif
                                </td>
                                <td style="text-align:center">
                                    @if($item['is_low'])
                                        <span style="padding:3px 10px;border-radius:99px;font-size:10px;font-weight:700;background:#fee2e2;color:#dc2626;">⚠ LOW</span>
                                    @elseif($item['is_over'])
                                        <span style="padding:3px 10px;border-radius:99px;font-size:10px;font-weight:700;background:#dbeafe;color:#2563eb;">↑ OVER</span>
                                    @else
                                        <span style="padding:3px 10px;border-radius:99px;font-size:10px;font-weight:700;background:#dcfce7;color:#16a34a;">✓ OK</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" style="text-align:center;padding:32px;color:var(--ih-text-faint);">No products with stock levels found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ── Section 2: Slow-Moving Items + Expiry Side by Side ── --}}
        <div class="ih-grid-2">

            {{-- Slow-Moving --}}
            <div class="ih-card">
                <div style="padding:14px 16px;border-bottom:1px solid var(--ih-line);display:flex;align-items:center;justify-content:space-between;">
                    <div style="font-size:14px;font-weight:700;">🕐 Slow-Moving Items <span style="font-size:11px;font-weight:500;color:var(--ih-text-faint);">(90+ days no movement)</span></div>
                    <span style="padding:3px 10px;border-radius:99px;font-size:11px;font-weight:700;background:#fef3c7;color:#d97706;">{{ $slowReport['slow_moving_count'] }} items</span>
                </div>
                <div style="padding:4px 0;max-height:280px;overflow-y:auto;">
                    @forelse($slowReport['items'] as $slow)
                        <div style="padding:10px 14px;border-bottom:1px solid #f9fafb;display:flex;justify-content:space-between;align-items:center;">
                            <div>
                                <div style="font-size:13px;font-weight:600;">{{ $slow['name'] }}</div>
                                <div style="font-size:11px;color:var(--ih-text-faint);">
                                    Last: {{ $slow['last_movement'] }}
                                    @if($slow['days_static']) · <span style="color:#d97706;font-weight:600;">{{ $slow['days_static'] }} days static</span>@endif
                                </div>
                            </div>
                            <div style="text-align:right;">
                                <div style="font-size:12px;font-weight:700;color:var(--ih-text);">{{ number_format($slow['stock']) }} units</div>
                                <div style="font-size:11px;color:var(--ih-text-faint);">UGX {{ number_format($slow['stock_value'], 0) }}</div>
                            </div>
                        </div>
                    @empty
                        <div style="text-align:center;padding:32px;color:var(--ih-text-faint);font-size:13px;">✓ All items have recent movement</div>
                    @endforelse
                </div>
                @if($slowReport['locked_value'] > 0)
                    <div style="padding:10px 14px;background:#fffbeb;border-top:1px solid #fef3c7;font-size:12px;font-weight:700;color:#d97706;">
                        Locked Value: UGX {{ number_format($slowReport['locked_value'], 0) }}
                    </div>
                @endif
            </div>

            {{-- Expiry Tracking --}}
            <div class="ih-card">
                <div style="padding:14px 16px;border-bottom:1px solid var(--ih-line);display:flex;align-items:center;justify-content:space-between;">
                    <div style="font-size:14px;font-weight:700;">📅 Expiry Tracking</div>
                    <div style="display:flex;gap:6px;">
                        @if($expiryRep['summary']['expired_count'] > 0)
                            <span style="padding:3px 8px;border-radius:99px;font-size:10px;font-weight:700;background:#fee2e2;color:#dc2626;">{{ $expiryRep['summary']['expired_count'] }} Expired</span>
                        @endif
                        @if($expiryRep['summary']['expiring_soon_count'] > 0)
                            <span style="padding:3px 8px;border-radius:99px;font-size:10px;font-weight:700;background:#fef3c7;color:#d97706;">{{ $expiryRep['summary']['expiring_soon_count'] }} Soon</span>
                        @endif
                    </div>
                </div>
                <div style="padding:4px 0;max-height:280px;overflow-y:auto;">
                    @php $allExpiry = array_merge(
                        array_map(fn($e) => array_merge($e, ['status' => 'expired']), $expiryRep['expired']),
                        array_map(fn($e) => array_merge($e, ['status' => 'expiring_soon']), $expiryRep['expiring_soon']),
                        array_map(fn($e) => array_merge($e, ['status' => 'safe']), array_slice($expiryRep['safe'], 0, 5))
                    ); @endphp
                    @forelse($allExpiry as $item)
                        @php
                            $borderColor = $item['status'] === 'expired' ? '#dc2626' : ($item['status'] === 'expiring_soon' ? '#d97706' : '#16a34a');
                            $tagBg = $item['status'] === 'expired' ? '#fee2e2' : ($item['status'] === 'expiring_soon' ? '#fef3c7' : '#dcfce7');
                            $tagText = $item['status'] === 'expired' ? 'Expired' : ($item['status'] === 'expiring_soon' ? 'Soon' : 'Safe');
                        @endphp
                        <div style="padding:10px 14px;border-bottom:1px solid #f9fafb;display:flex;justify-content:space-between;align-items:center;border-left:3px solid {{ $borderColor }};">
                            <div>
                                <div style="font-size:13px;font-weight:600;">{{ $item['name'] }}</div>
                                <div style="font-size:11px;color:var(--ih-text-faint);">Expires: {{ $item['expiry_date'] }}</div>
                            </div>
                            <div style="text-align:right;">
                                <span style="padding:2px 8px;border-radius:99px;font-size:10px;font-weight:700;background:{{ $tagBg }};color:{{ $borderColor }};">{{ $tagText }}</span>
                                <div style="font-size:11px;color:var(--ih-text-faint);margin-top:2px;">{{ number_format($item['stock']) }} units</div>
                            </div>
                        </div>
                    @empty
                        <div style="text-align:center;padding:32px;color:var(--ih-text-faint);font-size:13px;">No products with expiry tracking enabled</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- ── Section 3: Procurement Analysis ── --}}
        <div class="ih-card">
            <div style="padding:14px 16px;border-bottom:1px solid var(--ih-line);">
                <div style="font-size:15px;font-weight:700;">🛒 Procurement Analysis</div>
                <div style="font-size:12px;color:var(--ih-text-faint);margin-top:2px;">
                    {{ $procReport['po_summary']['total_pos'] }} POs totalling
                    <strong>UGX {{ number_format($procReport['po_summary']['total_value'], 0) }}</strong>
                    in selected period
                </div>
            </div>
            <div class="ih-grid-2">
                {{-- Top Suppliers --}}
                <div style="padding:14px 16px;border-right:1px solid var(--ih-line);">
                    <div style="font-size:13px;font-weight:700;margin-bottom:10px;">Top Suppliers</div>
                    @forelse($procReport['by_supplier']->take(5) as $sup)
                        @php $maxVal = $procReport['by_supplier']->max('value') ?: 1; @endphp
                        <div style="margin-bottom:10px;">
                            <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:3px;">
                                <span style="font-weight:600;">{{ $sup['name'] }}</span>
                                <span class="ih-muted">{{ $sup['count'] }} PO{{ $sup['count'] > 1 ? 's' : '' }} · UGX {{ number_format($sup['value'], 0) }}</span>
                            </div>
                            <div style="height:6px;background:#e5e7eb;border-radius:3px;overflow:hidden;">
                                <div style="height:100%;border-radius:3px;background:#4f46e5;width:{{ round(($sup['value'] / $maxVal) * 100) }}%;"></div>
                            </div>
                        </div>
                    @empty
                        <p style="color:var(--ih-text-faint);font-size:13px;">No supplier data available</p>
                    @endforelse
                </div>

                {{-- Quarterly Distribution --}}
                <div style="padding:14px 16px;">
                    <div style="font-size:13px;font-weight:700;margin-bottom:10px;">Quarterly Procurement Trend</div>
                    @php $maxQVal = collect($procReport['quarterly'])->max('value') ?: 1; @endphp
                    @foreach($procReport['quarterly'] as $q)
                        <div style="margin-bottom:10px;">
                            <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:3px;">
                                <span style="font-weight:600;">{{ $q['quarter'] }}</span>
                                <span class="ih-muted">{{ $q['count'] }} POs · UGX {{ number_format($q['value'], 0) }}</span>
                            </div>
                            <div style="height:6px;background:#e5e7eb;border-radius:3px;overflow:hidden;">
                                <div style="height:100%;border-radius:3px;background:#059669;width:{{ $maxQVal > 0 ? round(($q['value'] / $maxQVal) * 100) : 0 }}%;"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Issuance Summary --}}
            @if($procReport['issuance_summary']['total_issuances'] > 0)
                <div style="padding:14px 16px;border-top:1px solid var(--ih-line);background:var(--ih-subtle);">
                    <div style="font-size:13px;font-weight:700;margin-bottom:8px;">Material Issuance Summary</div>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;">
                        @foreach($procReport['issuance_summary']['by_person'] as $person => $count)
                            <span style="padding:4px 12px;font-size:12px;font-weight:600;border-radius:8px;background:var(--ih-surface);border:1px solid var(--ih-line);color:var(--ih-text-soft);">
                                {{ $person }}: {{ $count }} issuance{{ $count > 1 ? 's' : '' }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- ═══════════════ AUDIT TRAIL TAB ═══════════════ --}}
    @if($activeInventoryTab === 'audit_trail')
        @php $auditData = $this->getInventoryAuditTrail(200); @endphp

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:10px;">
            <div>
                <h2 style="font-size:20px;font-weight:800;margin:0;color:var(--ih-text);">🔒 Inventory Audit Trail</h2>
                <p style="margin:4px 0 0;font-size:13px;color:var(--ih-text-faint);">
                    Complete immutable log of stock movements for URA compliance.
                    Showing {{ $auditData['total_events'] }} events.
                    Total transacted value: <strong>UGX {{ number_format($auditData['total_value'], 0) }}</strong>
                </p>
            </div>
            <button class="ih-btn" wire:click="exportReport('inventory_audit')">
                {!! $ico('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12M12 16.5V3', 14) !!}
                Export Full Audit (CSV)
            </button>
        </div>

        {{-- Event type breakdown --}}
        @if(!empty($auditData['by_event_type']))
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
                @foreach($auditData['by_event_type'] as $evType => $cnt)
                    <span style="padding:4px 12px;border-radius:99px;font-size:12px;font-weight:700;background:var(--ih-subtle);color:var(--ih-text-soft);border:1px solid var(--ih-line);">
                        {{ \App\Models\InventoryAuditLog::$eventTypes[$evType] ?? $evType }}: {{ $cnt }}
                    </span>
                @endforeach
            </div>
        @endif

        <div class="ih-card">
            <div style="overflow-x:auto;">
                <table class="ih-table">
                    <thead>
                        <tr>
                            <th>Date / Time</th>
                            <th>Event Type</th>
                            <th>Reference</th>
                            <th>Product</th>
                            <th>Location</th>
                            <th style="text-align:right">Qty Δ</th>
                            <th style="text-align:right">Value (UGX)</th>
                            <th>Performed By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($auditData['events'] as $evt)
                            <tr onmouseenter="this.style.background='#f9fafb'" onmouseleave="this.style.background=''">
                                <td style="padding:8px 12px;white-space:nowrap;font-family:monospace;font-size:11px;color:var(--ih-text-faint);">{{ $evt['date'] }}</td>
                                <td>
                                    <span style="padding:2px 8px;border-radius:4px;font-size:10px;font-weight:700;background:#eef2ff;color:#4f46e5;">{{ $evt['event_type'] }}</span>
                                </td>
                                <td style="padding:8px 12px;font-family:monospace;font-weight:600;color:var(--ih-text-soft);">{{ $evt['reference'] }}</td>
                                <td style="font-weight:600">{{ $evt['product'] }}</td>
                                <td>{{ $evt['warehouse'] }}</td>
                                <td style="padding:8px 12px;text-align:right;font-weight:700;font-family:monospace;color:{{ ($evt['qty_change'] ?? 0) >= 0 ? '#059669' : '#dc2626' }};">
                                    @if($evt['qty_change'] !== null)
                                        {{ $evt['qty_change'] >= 0 ? '+' : '' }}{{ number_format($evt['qty_change'], 2) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td style="padding:8px 12px;text-align:right;font-family:monospace;">
                                    @if($evt['total_value']) UGX {{ number_format($evt['total_value'], 0) }} @else — @endif
                                </td>
                                <td>{{ $evt['performed_by'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align:center;padding:48px;color:var(--ih-text-faint);">
                                    <div style="font-size:32px;margin-bottom:8px;">🔒</div>
                                    <div style="font-weight:700;">No audit events in selected period</div>
                                    <div style="font-size:12px;margin-top:4px;">Audit logs are created automatically as inventory transactions occur.</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Dialogs must also open on tabs that show no table --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
