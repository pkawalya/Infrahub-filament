<x-filament-panels::page>

    {{-- Styles live in resources/css/filament/app/modules/ (cached with the theme). --}}


    {{-- ══════════════════════════════════════════════════════════════════════
         3. CDE 3-COLUMN EXPLORER
         ══════════════════════════════════════════════════════════════════════ --}}
    @php
        $counts = $this->getQuickFilterCounts();
        $folders = $this->getFolderTree();
        $docs = $this->getDocuments();
    @endphp

    <div class="cde-explorer">

        {{-- ── COLUMN 1: FOLDER TREE PANEL (~320px) ────────────────────── --}}
        <div class="cde-tree-panel {{ $this->isTreeCollapsed ? 'is-collapsed' : '' }}">
            {{-- Search Folders Input --}}
            <div class="cde-tree-search">
                <div class="cde-search-input-wrap">
                    <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor">
                        <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd" />
                    </svg>
                    <input type="text"
                           wire:model.live.debounce.250ms="folderSearch"
                           placeholder="Search Folders"
                           aria-label="Search folders"
                           class="cde-search-input" />
                </div>
            </div>

            {{-- Tree Quick Actions Toolbar --}}
            <div class="cde-tree-toolbar">
                <span style="font-weight:700;">Folders</span>
                <div style="display:flex;gap:4px;">
@if($this->canOnProject('upload_document'))
                    <button type="button" wire:click="openNewFolderModal(null)" class="cde-tree-btn" title="Add Root Folder">+ New</button>
@endif
                    <button type="button" wire:click="expandAllFolders" class="cde-tree-btn" title="Expand All">Expand</button>
                    <button type="button" wire:click="collapseAllFolders" class="cde-tree-btn" title="Collapse All">Collapse</button>
                </div>
            </div>

            {{-- Tree Hierarchy Body --}}
            <div class="cde-tree-body">
                {{-- Project Repository Root Node --}}
                <div class="cde-folder-row {{ $this->currentFolderId === null ? 'is-selected' : '' }}"
                     style="padding-left: 8px;"
                     wire:click="selectFolder(null)">
                    <span class="cde-folder-icon" title="Project Repository Root">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="#0ea5e9">
                            <path d="M19.5 21a3 3 0 003-3v-4.5a3 3 0 00-3-3h-15a3 3 0 00-3 3V18a3 3 0 003 3h15zM1.5 10.146V6a3 3 0 013-3h5.379a2.25 2.25 0 011.59.659l2.122 2.121c.14.141.331.22.53.22H19.5a3 3 0 013 3v1.146A4.483 4.483 0 0019.5 9h-15a4.483 4.483 0 00-3 1.146z" />
                        </svg>
                    </span>
                    <span class="cde-folder-name" style="font-weight:700;">
                        {{ $this->record->name }}
                        @if($this->record->code)
                            <span style="font-size:10.5px;font-weight:600;color:var(--cde-text-muted);margin-left:4px;">[{{ $this->record->code }}]</span>
                        @endif
                    </span>
                    @php $totalRootDocs = $this->record->documents()->count(); @endphp
                    @if($totalRootDocs > 0)
                        <span class="cde-folder-count" title="{{ $totalRootDocs }} total document(s)">{{ $totalRootDocs }}</span>
                    @endif
                </div>

                {{-- Render Top-Level Folders & Recursive Children --}}
                @forelse($folders as $folder)
                    @include('filament.app.pages.modules.partials.cde-folder-node', [
                        'node' => $folder,
                        'depth' => 1,
                        'expandedFolderIds' => $this->expandedFolderIds,
                        'currentFolderId' => $this->currentFolderId
                    ])
                @empty
                    <div style="padding: 20px 12px; text-align: center; color: var(--cde-text-muted); font-size: 11px;">
                        No folders found.
                        <div style="margin-top: 8px;">
@if($this->canOnProject('upload_document'))
                            <button type="button" wire:click="initializeFolderTemplate('infrastructure', true)" class="cde-btn-primary" style="font-size:11px;padding:4px 10px;">
                                Setup Directory Template
                            </button>
@endif
                        </div>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- ── SPLITTER HANDLE ────────────────────────────────────────── --}}
        <div class="cde-splitter" wire:click="toggleTreeCollapse" title="{{ $this->isTreeCollapsed ? 'Expand Folders' : 'Collapse Folders' }}">
            <span class="cde-splitter-toggle">
                {{ $this->isTreeCollapsed ? '▶' : '◀' }}
            </span>
        </div>

        {{-- ── COLUMN 3: RIGHT FILES & DOCUMENTS AREA ──────────────────── --}}
        <div class="cde-content-pane">

            {{-- 1. Subtabs Header (Files | Distribution | Comments | Pipeline) --}}
            <div class="cde-subtabs-bar">
                <button type="button"
                        wire:click="$set('activeDocTab', 'files')"
                        class="cde-subtab-btn {{ $this->activeDocTab === 'files' ? 'is-active' : '' }}">
                    Files
                </button>
                <button type="button"
                        wire:click="$set('activeDocTab', 'distribution')"
                        class="cde-subtab-btn {{ $this->activeDocTab === 'distribution' ? 'is-active' : '' }}">
                    Distribution
                    @php $trCount = $this->getTransmittalCount(); @endphp
                    @if($trCount > 0)
                        <span class="cde-badge cde-badge-rev" style="margin-left:4px;">{{ $trCount }}</span>
                    @endif
                </button>
                <button type="button"
                        wire:click="$set('activeDocTab', 'comments')"
                        class="cde-subtab-btn {{ $this->activeDocTab === 'comments' ? 'is-active' : '' }}">
                    Comments
                    @php
                        $openCommTotal = \App\Models\CdeDocumentComment::where(function($q) {
                            $q->whereHas('document', fn($d) => $d->where('cde_project_id', $this->record->id))
                              ->orWhereHas('folder', fn($f) => $f->where('cde_project_id', $this->record->id));
                        })->where('is_resolved', false)->whereNull('parent_id')->count();
                    @endphp
                    @if($openCommTotal > 0)
                        <span class="cde-badge cde-badge-s3" style="margin-left:4px;" title="{{ $openCommTotal }} open discussion(s)">{{ $openCommTotal }}</span>
                    @endif
                </button>
                <button type="button"
                        wire:click="$set('activeDocTab', 'pipeline')"
                        class="cde-subtab-btn {{ $this->activeDocTab === 'pipeline' ? 'is-active' : '' }}">
                    ISO 19650 Pipeline
                </button>
            </div>

            @if($this->activeDocTab === 'files')
                {{-- 2. Action Toolbar --}}
                <div class="cde-toolbar">
                    <div class="cde-toolbar-left">
                        {{-- Search Input --}}
                        <div class="cde-doc-search">
                            <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor">
                                <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd" />
                            </svg>
                            <input type="text"
                                   wire:model.live.debounce.300ms="searchDoc"
                                   placeholder="Search titles and inside files" aria-label="Search documents" />
                        </div>

                        {{-- Filters Dropdown --}}
                        <div x-data="{ openFilters: false }" style="position:relative;">
                            @php $activeFilterCount = $this->getActiveFilterCount(); @endphp
                            <button type="button"
                                    @click="openFilters = !openFilters"
                                    class="cde-btn-secondary">
                                Filters
                                @if($activeFilterCount > 0)
                                    <span class="cde-badge cde-badge-rev" style="margin-left:4px;">{{ $activeFilterCount }}</span>
                                @endif
                                <svg viewBox="0 0 20 20" width="12" height="12" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            </button>

                            <div x-show="openFilters"
                                  @click.outside="openFilters = false"
                                  x-cloak
                                  style="position:absolute;left:0;top:100%;margin-top:4px;width:280px;background:var(--cde-bg);border:1px solid var(--cde-border);border-radius:6px;box-shadow:0 10px 25px rgba(0,0,0,0.15);padding:14px;z-index:99;">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                                    <div style="font-weight:700;font-size:12px;">Filter Documents</div>
                                    @if($activeFilterCount > 0)
                                        <button type="button" wire:click="clearAllFilters" style="background:none;border:none;color:#ef4444;font-size:11px;font-weight:600;cursor:pointer;padding:0;">Clear all</button>
                                    @endif
                                </div>

                                <div style="margin-bottom:10px;">
                                    <label style="display:block;font-size:11px;font-weight:600;color:var(--cde-text-muted);margin-bottom:4px;">Discipline</label>
                                    <select wire:model.live="filterDiscipline" style="width:100%;font-size:12px;padding:5px;border-radius:4px;border:1px solid var(--cde-border);">
                                        <option value="">All Disciplines</option>
                                        <option value="civil">Civil</option>
                                        <option value="structural">Structural</option>
                                        <option value="architecture">Architecture</option>
                                        <option value="mechanical">Mechanical</option>
                                        <option value="electrical">Electrical</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>

                                <div style="margin-bottom:10px;">
                                    <label style="display:block;font-size:11px;font-weight:600;color:var(--cde-text-muted);margin-bottom:4px;">Status</label>
                                    <select wire:model.live="filterStatus" style="width:100%;font-size:12px;padding:5px;border-radius:4px;border:1px solid var(--cde-border);">
                                        <option value="">All Statuses</option>
                                        @foreach(\App\Models\CdeDocument::$statuses as $code => $label)
                                            <option value="{{ $code }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div style="margin-bottom:12px;">
                                    <label style="display:block;font-size:11px;font-weight:600;color:var(--cde-text-muted);margin-bottom:4px;">File Format</label>
                                    <select wire:model.live="filterFileType" style="width:100%;font-size:12px;padding:5px;border-radius:4px;border:1px solid var(--cde-border);">
                                        <option value="">All Formats</option>
                                        <option value="pdf">PDF Documents</option>
                                        <option value="docx">Word (.docx)</option>
                                        <option value="xlsx">Excel (.xlsx)</option>
                                        <option value="zip">ZIP / Archives</option>
                                        <option value="dwg">CAD (.dwg)</option>
                                    </select>
                                </div>

                                <div style="display:flex;justify-content:space-between;">
                                    <button type="button"
                                            wire:click="clearAllFilters"
                                            style="font-size:11px;color:var(--cde-text-muted);background:none;border:none;cursor:pointer;">
                                        Reset
                                    </button>
                                    <button type="button" @click="openFilters = false" class="cde-btn-primary" style="padding:4px 10px;font-size:11px;">
                                        Apply
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cde-toolbar-right">
                        {{-- Upload Button (calls Filament upload document action) --}}
@if($this->canOnProject('upload_document'))
                        <button type="button"
                                wire:click="mountAction('uploadDocument')"
                                class="cde-btn-primary">
                            <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zM6.293 6.707a1 1 0 010-1.414l3-3a1 1 0 011.414 0l3 3a1 1 0 01-1.414 1.414L11 5.414V13a1 1 0 11-2 0V5.414L7.707 6.707a1 1 0 01-1.414 0z" clip-rule="evenodd" /></svg>
                            Upload
                            <svg viewBox="0 0 20 20" width="11" height="11" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </button>
@endif

                        {{-- Download Button (Batch / Folder download) --}}
                        <button type="button"
                                wire:click="batchDownload"
                                class="cde-btn-secondary"
                                title="Download Selected or Folder Documents">
                            <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            Download
                        </button>

                        {{-- Drawer / Info icon --}}
                        <button type="button"
                                wire:click="$set('activeDocTab', 'pipeline')"
                                class="cde-btn-secondary"
                                style="padding:6px 8px;"
                                title="Pipeline & Health">
                            !
                        </button>
                    </div>
                </div>

                {{-- 3. Breadcrumb Path Bar --}}
                @if(trim($this->searchDoc) !== '')
                <div class="cde-breadcrumb-bar">
                    <span class="cde-breadcrumb-current">Search results from the whole project</span>
                    <span style="flex:1;"></span>
                    <button type="button" class="cde-breadcrumb-item" wire:click="$set('searchDoc', '')">Clear search</button>
                </div>
                @else
                <nav class="cde-breadcrumb-bar" aria-label="Breadcrumb">
                    <button type="button" class="cde-breadcrumb-item" wire:click="selectFolder(null)">Root</button>
                    @if($this->currentFolderId)
                        @foreach($this->folderBreadcrumb()['ancestors'] as $bc)
                            <span style="color:var(--cde-text-subtle);" aria-hidden="true">›</span>
                            @if($loop->last)
                                <span class="cde-breadcrumb-current" aria-current="page">{{ $bc['name'] }}</span>
                            @else
                                <button type="button" class="cde-breadcrumb-item" wire:click="selectFolder({{ $bc['id'] }})">{{ $bc['name'] }}</button>
                            @endif
                        @endforeach
                    @endif
                    <span style="flex:1;"></span>
                </nav>
                @endif

                {{-- Folder Comments & Purpose Guidelines Banner (Clean Design) --}}
                @if($this->currentFolderId && trim($this->searchDoc) === '')
                    @php
                        $currFolder = $this->getCurrentFolder();
                        $folderCommentTotal = $currFolder ? $currFolder->comments()->whereNull('parent_id')->count() : 0;
                    @endphp
                    @if($currFolder)
                        <div class="cde-folder-summary">
                            <div class="cde-folder-guidelines">
                                <span style="display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:4px;background:#fef3c7;color:#d97706;flex-shrink:0;">
                                    <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor">
                                        <path fill-rule="evenodd" d="M18 10c0 3.866-3.582 7-8 7a8.841 8.841 0 01-4.083-.98L2 17l1.338-3.123C2.493 12.767 2 11.434 2 10c0-3.866 3.582-7 8-7s8 3.134 8 7zM7 9H5v2h2V9zm8 0h-2v2h2V9zm-5 0h-2v2h2V9z" clip-rule="evenodd" />
                                    </svg>
                                </span>
                                <div>
                                    @if(!empty($currFolder->description))
                                        <span style="font-weight:600;color:var(--cde-text);">Folder Guidelines / Purpose:</span>
                                        <span style="color:var(--cde-text-muted);margin-left:4px;">{{ $currFolder->description }}</span>
                                    @else
                                        <span style="color:var(--cde-text-muted);font-style:italic;">No guidelines or purpose notes added to this folder yet.</span>
                                    @endif
                                </div>
                            </div>

                            <div style="display:flex;align-items:center;gap:8px;">
                                @if($folderCommentTotal > 0)
                                    <button type="button"
                                            wire:click="$set('activeDocTab', 'comments'); $set('commentSearch', '{{ addslashes($currFolder->name) }}')"
                                            class="cde-comment-count-badge"
                                            title="View discussions for this folder">
                                        <svg viewBox="0 0 20 20" width="12" height="12" fill="currentColor">
                                            <path fill-rule="evenodd" d="M18 10c0 3.866-3.582 7-8 7a8.841 8.841 0 01-4.083-.98L2 17l1.338-3.123C2.493 12.767 2 11.434 2 10c0-3.866 3.582-7 8-7s8 3.134 8 7zM7 9H5v2h2V9zm8 0h-2v2h2V9zm-5 0h-2v2h2V9z" clip-rule="evenodd" />
                                        </svg>
                                        <span>{{ $folderCommentTotal }} discussion(s)</span>
                                    </button>
                                @endif

@if($this->canOnProject('upload_document'))
                                <button type="button"
                                        wire:click="openRenameFolderModal({{ $currFolder->id }})"
                                        class="cde-btn-secondary"
                                        style="padding:3px 8px;font-size:11px;"
                                        title="Edit folder name and guidelines">
                                    <svg viewBox="0 0 20 20" width="11" height="11" fill="currentColor">
                                        <path d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z" />
                                    </svg>
                                    <span>Edit Guidelines</span>
                                </button>
@endif
                            </div>
                        </div>
                    @endif
                @endif

                {{-- Batch Action Notification Bar (if items selected) --}}
                @if(count($this->selectedDocIds) > 0)
                    <div style="background:#eff6ff;border-bottom:1px solid #bfdbfe;padding:8px 16px;display:flex;align-items:center;gap:12px;font-size:12px;color:#1e40af;">
                        <span style="font-weight:700;">{{ count($this->selectedDocIds) }} item(s) selected</span>
                        <button type="button" wire:click="batchDownload" class="cde-btn-primary" style="padding:4px 10px;font-size:11px;">
                            Download ZIP
                        </button>
                        <button type="button" wire:click="batchFlag" class="cde-btn-secondary" style="padding:4px 10px;font-size:11px;">
                            Toggle Flag
                        </button>
                        <button type="button" wire:click="batchDelete" wire:confirm="Delete selected documents?" class="cde-btn-secondary" style="padding:4px 10px;font-size:11px;color:#dc2626;">
                            Delete
                        </button>
                        <button type="button" wire:click="$set('selectedDocIds', []); $set('selectAll', false);" style="background:none;border:none;color:#64748b;cursor:pointer;font-size:11px;margin-left:auto;">
                            Clear selection
                        </button>
                    </div>
                @endif

                {{-- 4. CDE DOCUMENT REGISTRY TABLE --}}
                <div class="cde-table-wrap">
                    <table class="cde-table">
                        <thead>
                            <tr>
                                {{-- Checkbox --}}
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox"
                                           wire:click="toggleSelectAll"
                                           {{ $this->selectAll ? 'checked' : '' }}
                                           style="border-radius:3px;cursor:pointer;" />
                                </th>

                                {{-- P (Priority Flag) --}}
                                <th style="width: 34px; text-align: center; cursor: pointer;" wire:click="setSort('flag')" title="Sort by Flag / Priority">
                                    P
                                </th>

                                {{-- T (File Type Icon) --}}
                                <th style="width: 38px; text-align: center;" title="File Format">
                                    T
                                </th>

                                {{-- Doc Ref --}}
                                <th class="sortable" wire:click="setSort('doc_ref')">
                                    Doc Ref
                                    @if($this->sortBy === 'doc_ref')
                                        <span>{{ $this->sortDirection === 'asc' ? '▲' : '▼' }}</span>
                                    @endif
                                </th>

                                {{-- Date --}}
                                <th class="sortable" style="width: 140px;" wire:click="setSort('date')">
                                    Date
                                    @if($this->sortBy === 'date')
                                        <span>{{ $this->sortDirection === 'asc' ? '▲' : '▼' }}</span>
                                    @endif
                                </th>

                                {{-- Next step --}}
                                <th style="width: 140px;">
                                    Next step
                                </th>

                                {{-- Due --}}
                                <th style="width: 120px;">
                                    Due
                                </th>

                                {{-- Drawer trigger icon --}}
                                <th style="width: 36px; text-align: center;">
                                    <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor"><path fill-rule="evenodd" d="M3 4a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 4a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 4a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 4a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z" clip-rule="evenodd" /></svg>
                                </th>
                            </tr>
                        </thead>

                        @php $matches = $this->searchMatches($docs); @endphp
                        <tbody>
                            @forelse($docs as $doc)
                                @php
                                    $isSelectedRow = in_array($doc->id, $this->selectedDocIds, true);
                                    $suitabilityBadgeClass = match($doc->status) {
                                        'S4', 'approved' => 'cde-badge-s4',
                                        'S3', 'under_review' => 'cde-badge-s3',
                                        'S1', 'S2' => 'cde-badge-s2',
                                        default => 'cde-badge-s0',
                                    };
                                @endphp
                                <tr class="{{ $isSelectedRow ? 'is-selected' : '' }}">
                                    {{-- Checkbox --}}
                                    <td style="text-align: center;">
                                        <input type="checkbox"
                                               wire:click="toggleSelectDoc({{ $doc->id }})"
                                               aria-label="Select {{ $doc->document_number }}"
                                               {{ $isSelectedRow ? 'checked' : '' }}
                                               style="border-radius:3px;cursor:pointer;" />
                                    </td>

                                    {{-- Flag (P) --}}
                                    <td style="text-align: center;">
                                        <button type="button"
                                                wire:click="toggleFlag({{ $doc->id }})"
                                                class="cde-flag-btn {{ $doc->is_flagged ? 'is-flagged' : '' }}"
                                                title="{{ $doc->is_flagged ? 'Flagged Priority (Click to unflag)' : 'Click to flag' }}">
                                            @if($doc->is_flagged)
                                                <svg viewBox="0 0 20 20" width="15" height="15" fill="currentColor">
                                                    <path fill-rule="evenodd" d="M3 6a3 3 0 013-3h10a1 1 0 01.8 1.6L14.25 8l2.55 3.4A1 1 0 0116 13H6a1 1 0 00-1 1v3a1 1 0 11-2 0V6z" clip-rule="evenodd" />
                                                </svg>
                                            @else
                                                <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.6">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 6a3 3 0 013-3h10a1 1 0 01.8 1.6L14.25 8l2.55 3.4A1 1 0 0116 13H6a1 1 0 00-1 1v3a1 1 0 11-2 0V6z" />
                                                </svg>
                                            @endif
                                        </button>
                                    </td>

                                    {{-- File Type Icon (T) --}}
                                    <td style="text-align: center;">
                                        @include('filament.app.pages.modules.partials.cde-file-icon', ['type' => $doc->file_type])
                                    </td>

                                    {{-- Doc Ref (Bold Blue Link) --}}
                                    <td>
                                        <div>
                                            <button type="button" wire:click="openDrawer({{ $doc->id }})" class="cde-doc-link" title="{{ $doc->title }}">
                                                {{ $doc->document_number }}
                                            </button>
                                            <div class="cde-doc-title">
                                                <span class="cde-badge cde-badge-rev">{{ $doc->revision }}</span>
                                                <span class="cde-badge {{ $suitabilityBadgeClass }}" style="margin-left:2px;">{{ \App\Models\CdeDocument::statusLabel($doc->status) }}</span>
                                                @php $docCommentTotal = $doc->comments->count(); @endphp
                                                @if($docCommentTotal > 0)
                                                    <button type="button"
                                                            wire:click="openDrawer({{ $doc->id }}, 'comments')"
                                                            class="cde-comment-count-badge"
                                                            style="margin-left:3px;"
                                                            title="{{ $docCommentTotal }} discussion(s) - click to view">
                                                        <svg viewBox="0 0 20 20" width="11" height="11" fill="currentColor">
                                                            <path fill-rule="evenodd" d="M18 10c0 3.866-3.582 7-8 7a8.841 8.841 0 01-4.083-.98L2 17l1.338-3.123C2.493 12.767 2 11.434 2 10c0-3.866 3.582-7 8-7s8 3.134 8 7zM7 9H5v2h2V9zm8 0h-2v2h2V9zm-5 0h-2v2h2V9z" clip-rule="evenodd" />
                                                        </svg>
                                                        <span>{{ $docCommentTotal }}</span>
                                                    </button>
                                                @endif
                                                <span style="margin-left:4px;">{{ $doc->title }}</span>
                                            </div>
                                            @if($match = $matches[$doc->id] ?? null)
                                                <a href="{{ static::getUrl(['record' => $this->record, 'doc' => $doc->id, 'page' => $match['page']]) }}" class="cde-match">
                                                    <strong>Page {{ $match['page'] }}:</strong> {{ $match['excerpt'] }}
                                                </a>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Date --}}
                                    <td style="color:var(--cde-text);font-weight:500;">
                                        {{ $doc->created_at->format('d-M-Y') }}
                                    </td>

                                    {{-- Next step --}}
                                    <td>
                                        @if(in_array($doc->status, ['S3', 'under_review']))
                                            <span style="color:#d97706;font-weight:600;">For Review</span>
                                        @elseif(in_array($doc->status, ['S4', 'approved']))
                                            <span style="color:#16a34a;font-weight:600;">Approved</span>
                                        @elseif($doc->status === 'revision')
                                            <span style="color:#dc2626;font-weight:600;">Revise</span>
                                        @else
                                            <span style="color:var(--cde-text-subtle);">—</span>
                                        @endif
                                    </td>

                                    {{-- Due --}}
                                    <td>
                                        @if($doc->due_date)
                                            @if($doc->due_date->isPast())
                                                <span style="color:#dc2626;font-weight:600;">Overdue</span>
                                            @elseif($doc->due_date->isToday())
                                                <span style="color:#ea580c;font-weight:600;">Due Today</span>
                                            @else
                                                <span style="color:var(--cde-text-muted);">{{ $doc->due_date->diffForHumans(['parts' => 1]) }}</span>
                                            @endif
                                        @else
                                            <span style="color:var(--cde-text-subtle);">—</span>
                                        @endif
                                    </td>

                                    {{-- Drawer trigger button --}}
                                    <td style="text-align: center;">
                                        <button type="button"
                                                wire:click="openDrawer({{ $doc->id }})"
                                                class="cde-icon-btn"
                                                title="View details & comments">
                                            <svg viewBox="0 0 20 20" width="15" height="15" fill="currentColor">
                                                <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" style="padding: 40px; text-align: center; color: var(--cde-text-muted);">
                                        <div style="font-size: 14px; font-weight: 600; margin-bottom: 6px;">{{ trim($this->searchDoc) !== '' ? 'Nothing found in this project' : 'No documents in this folder' }}</div>
                                        <div style="font-size: 12px; margin-bottom: 14px;">@if(trim($this->searchDoc) !== '') Try fewer or other words, or check the filters. Scanned files can only be found by title or number. @else {{ $this->canOnProject('upload_document') ? 'Upload documents or switch' : 'Switch' }} folders using the folder tree on the left. @endif</div>
@if(trim($this->searchDoc) === '' && $this->canOnProject('upload_document'))
                                        <button type="button" wire:click="mountAction('uploadDocument')" class="cde-btn-primary">
                                            Upload Document
                                        </button>
@endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- 5. CDE TABLE FOOTER & PAGINATION --}}
                <div class="cde-footer">
                    <div class="cde-footer-left">
                        <span>Rows per Page</span>
                        <select wire:model.live="perPage"
                                style="font-size:12px;padding:3px 6px;border-radius:4px;border:1px solid var(--cde-border);background:var(--cde-bg);color:var(--cde-text);">
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                            <option value="250">250</option>
                        </select>
                    </div>

                    <div class="cde-footer-right">
                        <span>
                            Showing {{ $docs->firstItem() ?? 0 }} - {{ $docs->lastItem() ?? 0 }} of {{ $docs->total() }}
                        </span>

                        {{-- Pagination arrows --}}
                        <div class="cde-pagination">
                            <button type="button"
                                    wire:click="$set('currentPage', {{ max(1, $this->currentPage - 1) }})"
                                    class="cde-page-btn"
                                    {{ $this->currentPage <= 1 ? 'disabled style=opacity:0.4;cursor:default;' : '' }}>
                                ‹
                            </button>

                            <button type="button" class="cde-page-btn is-active">
                                {{ $this->currentPage }}
                            </button>

                            <button type="button"
                                    wire:click="$set('currentPage', {{ $this->currentPage + 1 }})"
                                    class="cde-page-btn"
                                    {{ $docs->hasMorePages() ? '' : 'disabled style=opacity:0.4;cursor:default;' }}>
                                ›
                            </button>
                        </div>

                    </div>
                </div>

            @elseif($this->activeDocTab === 'distribution')
                {{-- ── TAB 2: DISTRIBUTION / TRANSMITTALS ───────────────── --}}
                <div style="padding: 16px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
                        <div>
                            <h3 style="font-size:15px;font-weight:700;">Document Distribution & Transmittals</h3>
                            <p style="font-size:12px;color:var(--cde-text-muted);">Formal document distribution packages sent to contractors, clients, and consultants.</p>
                        </div>
                        <button type="button" wire:click="mountAction('createTransmittal')" class="cde-btn-primary">
                            + Create Transmittal
                        </button>
                    </div>

                    @php $transmittals = $this->getTransmittals(); $canAck = $this->acknowledgeableIds(); @endphp
                    @if($transmittals->isNotEmpty())
                        <div class="cde-table-wrap">
                            <table class="cde-table">
                                <thead>
                                    <tr>
                                        <th>Transmittal #</th>
                                        <th>Subject</th>
                                        <th>Recipient Organization</th>
                                        <th>Purpose</th>
                                        <th>Documents</th>
                                        <th>Status</th>
                                        <th>Reply by</th>
                                        <th>Date</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($transmittals as $tr)
                                        <tr>
                                            <td style="font-weight:700;color:#1a73e8;">{{ $tr->transmittal_number }}</td>
                                            <td style="font-weight:600;">{{ $tr->subject }}</td>
                                            <td>{{ $tr->to_organization }} @if($tr->to_contact) ({{ $tr->to_contact }}) @endif</td>
                                            <td><span class="cde-badge cde-badge-rev">{{ \App\Models\Transmittal::$purposes[$tr->purpose] ?? $tr->purpose }}</span></td>
                                            <td>{{ $tr->items_count }} item(s)</td>
                                            <td>
                                                <span class="cde-badge cde-badge-status">{{ \App\Models\Transmittal::$statuses[$tr->status] ?? $tr->status }}</span>
                                                @if($tr->acknowledged_at)
                                                    <div style="font-size:11px;color:var(--cde-text-muted);margin-top:2px;">{{ $tr->acknowledger?->name }} · {{ $tr->acknowledged_at->format('d M') }}</div>
                                                @endif
                                            </td>
                                            <td style="{{ $tr->status === 'sent' && $tr->response_due_date?->isPast() ? 'color:#b91c1c;font-weight:600;' : '' }}">{{ $tr->response_due_date?->format('d-M-Y') ?? '—' }}</td>
                                            <td>{{ $tr->created_at->format('d-M-Y') }}</td>
                                            <td>
                                                @if(in_array($tr->id, $canAck, true))
                                                    <button type="button" wire:click="acknowledgeTransmittal({{ $tr->id }})" class="cde-btn-primary" style="font-size:11px;padding:3px 10px;">Acknowledge</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if($this->hasMoreTransmittals)
                            <div style="text-align:center;padding:12px;">
                                <button type="button" wire:click="showMoreTransmittals" class="cde-btn-secondary" style="font-size:12px;">Show more</button>
                            </div>
                        @endif
                    @else
                        <div style="padding: 40px; text-align: center; color: var(--cde-text-muted); background: var(--cde-surface); border-radius: 8px;">
                            No transmittals issued yet.
                        </div>
                    @endif
                </div>

            @elseif($this->activeDocTab === 'comments')
                {{-- ── TAB 3: COMMENTS & DISCUSSIONS COLLABORATION HUB ─────── --}}
                <div style="padding: 16px 20px;">
                    @php
                        $currFolder = $this->getCurrentFolder();
                        $allComments = $this->getAllProjectComments();
                        // Only needed for the "new discussion" picker, so only loaded while it is open.
                        $projectDocs = $this->showNewCommentBox
                            ? \App\Models\CdeDocument::where('cde_project_id', $this->record->id)->orderBy('document_number')->get(['id', 'document_number', 'title'])
                            : collect();
                    @endphp

                    {{-- Header & Controls Bar --}}
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:16px;flex-wrap:wrap;">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <h3 style="font-size:16px;font-weight:700;color:var(--cde-text);margin:0;">Discussions & Review Comments</h3>
                                <span class="cde-badge cde-badge-rev">{{ $allComments->count() }}{{ $this->hasMoreComments ? '+' : '' }} thread(s)</span>
                            </div>
                            <p style="font-size:12px;color:var(--cde-text-muted);margin:4px 0 0 0;">
                                Unified collaboration threads across folders, drawings, and project deliverables.
                            </p>
                        </div>

                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            {{-- Filter Pills: All / Open / Resolved --}}
                            <div style="display:inline-flex;padding:2px;background:var(--cde-surface);border:1px solid var(--cde-border);border-radius:6px;gap:2px;">
                                <button type="button"
                                        wire:click="$set('commentFilterStatus', 'all')"
                                        style="font-size:11px;font-weight:600;padding:4px 10px;border-radius:4px;border:none;cursor:pointer;background:{{ $this->commentFilterStatus === 'all' ? 'var(--cde-blue)' : 'transparent' }};color:{{ $this->commentFilterStatus === 'all' ? '#ffffff' : 'var(--cde-text)' }};">
                                    All
                                </button>
                                <button type="button"
                                        wire:click="$set('commentFilterStatus', 'open')"
                                        style="font-size:11px;font-weight:600;padding:4px 10px;border-radius:4px;border:none;cursor:pointer;background:{{ $this->commentFilterStatus === 'open' ? '#d97706' : 'transparent' }};color:{{ $this->commentFilterStatus === 'open' ? '#ffffff' : 'var(--cde-text)' }};">
                                    ● Open
                                </button>
                                <button type="button"
                                        wire:click="$set('commentFilterStatus', 'resolved')"
                                        style="font-size:11px;font-weight:600;padding:4px 10px;border-radius:4px;border:none;cursor:pointer;background:{{ $this->commentFilterStatus === 'resolved' ? '#16a34a' : 'transparent' }};color:{{ $this->commentFilterStatus === 'resolved' ? '#ffffff' : 'var(--cde-text)' }};">
                                    ✓ Resolved
                                </button>
                            </div>

                            {{-- Search input --}}
                            <div class="cde-doc-search" style="width:200px;">
                                <svg viewBox="0 0 20 20" width="13" height="13" fill="currentColor">
                                    <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd" />
                                </svg>
                                <input type="text"
                                       wire:model.live.debounce.300ms="commentSearch"
                                       placeholder="Search comments..."
                                       style="width:100%;" />
                            </div>

                            {{-- + New Comment Button --}}
                            <button type="button"
                                    wire:click="$toggle('showNewCommentBox')"
                                    class="cde-btn-primary"
                                    style="padding:6px 12px;font-size:11.5px;">
                                <svg viewBox="0 0 20 20" width="12" height="12" fill="currentColor">
                                    <path fill-rule="evenodd" d="M10 5a1 1 0 011 1v3h3a1 1 0 110 2h-3v3a1 1 0 11-2 0v-3H6a1 1 0 110-2h3V6a1 1 0 011-1z" clip-rule="evenodd" />
                                </svg>
                                <span>New Discussion</span>
                            </button>
                        </div>
                    </div>

                    {{-- ── NEW COMMENT COMPOSER CARD ──────────────────────────── --}}
                    @if($this->showNewCommentBox)
                        <div style="background:var(--cde-surface);border:1px solid var(--cde-blue);border-radius:8px;padding:16px;margin-bottom:20px;box-shadow:0 8px 24px rgba(0,102,204,0.08);">
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                                <div style="font-size:13px;font-weight:700;color:var(--cde-text);">
                                    Create New Discussion / Comment Thread
                                </div>
                                <button type="button" wire:click="$set('showNewCommentBox', false)" class="cde-icon-btn" title="Close">
                                    <svg viewBox="0 0 20 20" width="13" height="13" fill="currentColor">
                                        <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>

                            <div style="display:grid;grid-template-columns:1fr;gap:12px;margin-bottom:12px;">
                                <div>
                                    <label class="cde-form-label">
                                        <span>Target Item (Folder or Document)</span>
                                    </label>
                                    <select wire:model="commentTargetDocId" class="cde-form-input">
                                        <option value="">📁 Current Folder: {{ $currFolder ? $currFolder->name : 'Project Root' }}</option>
                                        <optgroup label="Specific Project Document">
                                            @foreach($projectDocs as $pdoc)
                                                <option value="{{ $pdoc->id }}">📄 {{ $pdoc->document_number }} — {{ Str::limit($pdoc->title, 45) }}</option>
                                            @endforeach
                                        </optgroup>
                                    </select>
                                </div>
                            </div>

                            <div style="margin-bottom:12px;">
                                <label class="cde-form-label">
                                    <span>Comment / Instructions</span>
                                </label>
                                <textarea wire:model="newCommentText"
                                          placeholder="Type discussion thread, comment, or action item for the team..."
                                          rows="3"
                                          class="cde-form-input"
                                          autofocus></textarea>
                            </div>

                            <div style="display:flex;justify-content:flex-end;gap:8px;">
                                <button type="button" wire:click="$set('showNewCommentBox', false)" class="cde-btn-secondary" style="font-size:11px;">
                                    Cancel
                                </button>
                                <button type="button" wire:click="postProjectComment" class="cde-btn-primary" style="font-size:11px;">
                                    Post Discussion
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- ── COMMENTS THREAD LIST ──────────────────────────────── --}}
                    @forelse($allComments as $comm)
                        @php
                            $uName = $comm->user?->name ?? 'Team Member';
                            $parts = explode(' ', trim($uName));
                            $initials = strtoupper(substr($parts[0] ?? 'T', 0, 1) . substr($parts[1] ?? '', 0, 1));
                            if (strlen($initials) < 2 && strlen($parts[0]) >= 2) {
                                $initials = strtoupper(substr($parts[0], 0, 2));
                            }
                            $colors = ['#2563eb', '#7c3aed', '#059669', '#d97706', '#dc2626', '#0891b2', '#4f46e5', '#db2777'];
                            $avatarColor = $colors[abs(crc32($uName)) % count($colors)];
                        @endphp
                        <div class="cde-comment-card {{ $comm->is_resolved ? 'is-resolved' : '' }}">
                            {{-- Thread Top Row: Avatar, Author, Target, Status, Delete --}}
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:8px;">
                                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                    <div class="cde-avatar" style="background:{{ $avatarColor }};">
                                        {{ $initials }}
                                    </div>
                                    <div>
                                        <div style="font-size:12px;font-weight:700;color:var(--cde-text);">
                                            {{ $uName }}
                                        </div>
                                        <div style="font-size:10.5px;color:var(--cde-text-muted);">
                                            {{ $comm->created_at->diffForHumans() }}
                                        </div>
                                    </div>

                                    {{-- Target Badge: Doc or Folder --}}
                                    @if($comm->document)
                                        <span class="cde-comment-target"
                                              wire:click="openDrawer({{ $comm->cde_document_id }}, 'comments')"
                                              title="Document: {{ $comm->document->title }} (Click to inspect)">
                                            @include('filament.app.pages.modules.partials.cde-file-icon', ['type' => $comm->document->file_type])
                                            <span style="font-weight:700;">{{ $comm->document->document_number }}</span>
                                            <span style="color:var(--cde-text-muted);margin-left:2px;">{{ Str::limit($comm->document->title, 35) }}</span>
                                        </span>
                                    @elseif($comm->folder)
                                        <span class="cde-comment-target"
                                              wire:click="selectFolder({{ $comm->cde_folder_id }})"
                                              title="Folder: {{ $comm->folder->name }} (Click to open folder)">
                                            <svg viewBox="0 0 24 24" width="13" height="13" fill="#f59e0b">
                                                <path d="M19.5 21a3 3 0 003-3v-4.5a3 3 0 00-3-3h-15a3 3 0 00-3 3V18a3 3 0 003 3h15zM1.5 10.146V6a3 3 0 013-3h5.379a2.25 2.25 0 011.59.659l2.122 2.121c.14.141.331.22.53.22H19.5a3 3 0 013 3v1.146A4.483 4.483 0 0019.5 9h-15a4.483 4.483 0 00-3 1.146z" />
                                            </svg>
                                            <span style="font-weight:700;">{{ $comm->folder->name }}</span>
                                        </span>
                                    @endif
                                </div>

                                <div style="display:flex;align-items:center;gap:6px;">
                                    {{-- Status Pill --}}
                                    <button type="button"
                                            wire:click="toggleCommentResolved({{ $comm->id }})"
                                            class="cde-status-pill {{ $comm->is_resolved ? 'cde-status-resolved' : 'cde-status-open' }}"
                                            title="Click to toggle status">
                                        {{ $comm->is_resolved ? '✓ Resolved' : '● Action Required' }}
                                    </button>

                                    {{-- Delete Comment --}}
                                    <button type="button"
                                            wire:click="deleteComment({{ $comm->id }})"
                                            wire:confirm="Delete this comment thread?"
                                            class="cde-icon-btn cde-danger"
                                            title="Delete thread">
                                        <svg viewBox="0 0 20 20" width="12" height="12" fill="currentColor">
                                            <path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            {{-- Comment Body --}}
                            <div style="font-size:12.5px;color:var(--cde-text);line-height:1.55;background:var(--cde-bg);padding:10px 14px;border-radius:6px;border:1px solid var(--cde-border);margin-top:6px;word-break:break-word;">
                                {!! nl2br(e($comm->comment)) !!}
                            </div>

                            {{-- Thread Footer / Actions --}}
                            <div style="display:flex;align-items:center;justify-content:space-between;margin-top:8px;">
                                <button type="button"
                                        wire:click="$set('replyToCommentId', {{ $this->replyToCommentId === $comm->id ? 'null' : $comm->id }})"
                                        style="font-size:11px;font-weight:600;color:var(--cde-blue);background:none;border:none;cursor:pointer;display:inline-flex;align-items:center;gap:4px;">
                                    <svg viewBox="0 0 20 20" width="11" height="11" fill="currentColor">
                                        <path fill-rule="evenodd" d="M7.707 3.293a1 1 0 010 1.414L5.414 7H11a7 7 0 017 7v2a1 1 0 11-2 0v-2a5 5 0 00-5-5H5.414l2.293 2.293a1 1 0 11-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                    </svg>
                                    <span>{{ $this->replyToCommentId === $comm->id ? 'Cancel Reply' : 'Reply' }}</span>
                                </button>

                                @if($comm->replies->count() > 0)
                                    <span style="font-size:11px;color:var(--cde-text-muted);">
                                        {{ $comm->replies->count() }} {{ Str::plural('reply', $comm->replies->count()) }}
                                    </span>
                                @endif
                            </div>

                            {{-- ── THREADED REPLIES ──────────────────────────── --}}
                            @if($comm->replies->isNotEmpty() || $this->replyToCommentId === $comm->id)
                                <div class="cde-reply-connector">
                                    @foreach($comm->replies as $reply)
                                        @php
                                            $rName = $reply->user?->name ?? 'Team Member';
                                            $rParts = explode(' ', trim($rName));
                                            $rInitials = strtoupper(substr($rParts[0] ?? 'T', 0, 1) . substr($rParts[1] ?? '', 0, 1));
                                            $rAvatarColor = $colors[abs(crc32($rName)) % count($colors)];
                                        @endphp
                                        <div class="cde-reply-card">
                                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                                                <div style="display:flex;align-items:center;gap:6px;">
                                                    <div class="cde-avatar" style="width:22px;height:22px;font-size:9.5px;background:{{ $rAvatarColor }};">
                                                        {{ $rInitials }}
                                                    </div>
                                                    <span style="font-size:11px;font-weight:700;color:var(--cde-text);">{{ $rName }}</span>
                                                    <span style="font-size:10px;color:var(--cde-text-muted);">{{ $reply->created_at->diffForHumans() }}</span>
                                                </div>
                                                <button type="button"
                                                        wire:click="deleteComment({{ $reply->id }})"
                                                        wire:confirm="Delete this reply?"
                                                        class="cde-icon-btn cde-danger"
                                                        style="padding:2px;"
                                                        title="Delete reply">
                                                    <svg viewBox="0 0 20 20" width="10" height="10" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                            </div>
                                            <div style="font-size:11.5px;color:var(--cde-text);line-height:1.45;word-break:break-word;">
                                                {!! nl2br(e($reply->comment)) !!}
                                            </div>
                                        </div>
                                    @endforeach

                                    {{-- Inline Reply Composer --}}
                                    @if($this->replyToCommentId === $comm->id)
                                        <div style="padding:10px;background:var(--cde-surface);border:1px solid var(--cde-blue);border-radius:6px;">
                                            <div style="font-size:11px;font-weight:600;color:var(--cde-text);margin-bottom:4px;">
                                                Replying to {{ $uName }}
                                            </div>
                                            <textarea wire:model="replyCommentText"
                                                      placeholder="Write your reply..."
                                                      rows="2"
                                                      class="cde-form-input"
                                                      style="margin-bottom:6px;"
                                                      autofocus></textarea>
                                            <div style="display:flex;justify-content:flex-end;gap:6px;">
                                                <button type="button" wire:click="$set('replyToCommentId', null)" class="cde-btn-secondary" style="font-size:10.5px;padding:3px 8px;">
                                                    Cancel
                                                </button>
                                                <button type="button" wire:click="replyToComment({{ $comm->id }})" class="cde-btn-primary" style="font-size:10.5px;padding:3px 10px;">
                                                    Send Reply
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @empty
                        <div style="padding:48px 24px;text-align:center;background:var(--cde-surface);border-radius:10px;border:1px dashed var(--cde-border);">
                            <div style="width:48px;height:48px;border-radius:50%;background:#f1f5f9;display:inline-flex;align-items:center;justify-content:center;color:#64748b;margin-bottom:12px;">
                                <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor">
                                    <path fill-rule="evenodd" d="M4.848 2.771A49.144 49.144 0 0112 2.25c2.43 0 4.817.177 7.152.521 1.978.292 3.348 2.024 3.348 3.97v6.02c0 1.946-1.37 3.678-3.348 3.97a48.901 48.901 0 01-3.476.383.39.39 0 00-.297.17l-2.755 4.133a.75.75 0 01-1.256 0l-2.755-4.133a.39.39 0 00-.297-.17 48.9 48.9 0 01-3.476-.384c-1.978-.29-3.348-2.024-3.348-3.97V6.741c0-1.946 1.37-3.68 3.348-3.97zM6.75 8.25a.75.75 0 01.75-.75h9a.75.75 0 010 1.5h-9a.75.75 0 01-.75-.75zm.75 2.25a.75.75 0 000 1.5H12a.75.75 0 000-1.5H7.5z" clip-rule="evenodd" />
                                </svg>
                            </div>
                            <h4 style="font-size:14px;font-weight:700;color:var(--cde-text);margin:0 0 4px 0;">No comments found</h4>
                            <p style="font-size:12px;color:var(--cde-text-muted);margin:0 0 16px 0;max-width:360px;margin-left:auto;margin-right:auto;">
                                @if(!empty($this->commentSearch) || $this->commentFilterStatus !== 'all')
                                    No discussions match your current filter or search criteria.
                                @else
                                    Start a discussion thread or leave comments on drawings and folders to collaborate with your project team.
                                @endif
                            </p>
                            <button type="button" wire:click="$set('showNewCommentBox', true)" class="cde-btn-primary" style="font-size:11.5px;">
                                + Start a Discussion
                            </button>
                        </div>
                    @endforelse
                    @if($this->hasMoreComments)
                        <div style="text-align:center;padding:12px;">
                            <button type="button" wire:click="showMoreComments" class="cde-btn-secondary" style="font-size:12px;">Show older discussions</button>
                        </div>
                    @endif
                </div>

            @elseif($this->activeDocTab === 'pipeline')
                {{-- ── TAB 4: ISO 19650 PIPELINE & HEALTH ────────────────── --}}
                <div style="padding: 16px;">
                    <h3 style="font-size:15px;font-weight:700;margin-bottom:12px;">ISO 19650 Status Pipeline</h3>
                    @php $pipeline = $this->getStatusPipeline(); @endphp
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5 mb-5">
                        @foreach($pipeline as $stage)
                            <div style="background:{{ $stage['bg'] }};color:{{ $stage['color'] }};padding:14px;border-radius:6px;text-align:center;">
                                <div style="font-size:24px;font-weight:800;line-height:1;">{{ $stage['count'] }}</div>
                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;margin-top:4px;">{{ $stage['label'] }}</div>
                            </div>
                        @endforeach
                    </div>

                    @php $docHealth = $this->getDocumentHealth(); @endphp
                    <div class="flex flex-wrap gap-2.5 mb-5">
                        <div class="flex-1 min-w-[180px] p-3 rounded-md bg-red-50 border border-red-200 text-red-800 dark:bg-red-950/40 dark:border-red-800/50 dark:text-red-300 text-xs">
                            <strong>{{ $docHealth['needs_revision'] }}</strong> documents requiring revision
                        </div>
                        <div class="flex-1 min-w-[180px] p-3 rounded-md bg-amber-50 border border-amber-200 text-amber-800 dark:bg-amber-950/40 dark:border-amber-800/50 dark:text-amber-300 text-xs">
                            <strong>{{ $docHealth['review_backlog'] }}</strong> awaiting review
                        </div>
                        <div class="flex-1 min-w-[180px] p-3 rounded-md bg-slate-100 border border-slate-200 text-slate-600 dark:bg-white/5 dark:border-white/10 dark:text-slate-300 text-xs">
                            <strong>{{ $docHealth['stale'] }}</strong> stale (30+ days without update)
                        </div>
                    </div>

                    @php $sm = $this->getSubmissionMatrix(); @endphp
                    <h4 style="font-size:13px;font-weight:700;margin-bottom:8px;">Deliverable Matrix by Discipline</h4>
                    <div style="overflow-x:auto;">
                        <table style="width:100%;font-size:12px;border-collapse:collapse;">
                            <thead>
                                <tr style="border-bottom:2px solid #e2e8f0;">
                                    <th style="text-align:left;padding:8px;">Discipline</th>
                                    @foreach($sm['levels'] as $level)
                                        <th style="text-align:center;padding:8px;color:{{ $level['color'] }};">{{ $level['label'] }}</th>
                                    @endforeach
                                    <th style="text-align:center;padding:8px;">Completion</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($sm['matrix'] as $row)
                                    <tr style="border-bottom:1px solid #f1f5f9;">
                                        <td style="padding:8px;font-weight:600;">{{ $row['discipline'] }} ({{ $row['total'] }})</td>
                                        @foreach(array_keys($sm['levels']) as $status)
                                            <td style="text-align:center;padding:8px;">{{ $row[$status] > 0 ? $row[$status] : '—' }}</td>
                                        @endforeach
                                        <td style="text-align:center;padding:8px;font-weight:700;">{{ $row['completion_pct'] }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

        </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════════════
         4. CDE SLIDE-OVER DOCUMENT DETAIL DRAWER
         ══════════════════════════════════════════════════════════════════════ --}}
    @if($this->drawerOpen && $this->selectedDocId)
        @php $selectedDoc = $this->getSelectedDocument(); @endphp
        @if($selectedDoc)
            <div class="cde-drawer-overlay"
                 role="dialog"
                 aria-modal="true"
                 aria-label="Document details"
                 @keydown.escape.window="$wire.closeDrawer()"
                 wire:click.self="closeDrawer">
                <div class="cde-drawer-panel" style="{{ $this->drawerTab === 'preview' ? 'max-width:min(960px,100%);' : 'max-width:min(640px,100%);' }}">
                    {{-- Header --}}
                    <div class="cde-drawer-header">
                        <div>
                            <div class="cde-drawer-title">{{ $selectedDoc->document_number }}</div>
                            <div style="font-size:12px;color:var(--cde-text-muted);margin-top:2px;">{{ $selectedDoc->title }}</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:6px;">
                            @if($this->canOnProject('upload_document'))
                                <button type="button" wire:click="mountAction('uploadVersion', { doc: {{ $selectedDoc->id }} })" class="cde-btn-secondary" style="padding:4px 10px;font-size:11px;">
                                    New version
                                </button>
                            @endif
                            <button type="button" wire:click="downloadDocument({{ $selectedDoc->id }})" class="cde-btn-primary" style="padding:4px 10px;font-size:11px;">
                                Download
                            </button>
                            <button type="button" wire:click="closeDrawer" class="cde-icon-btn" style="padding:6px;" aria-label="Close drawer" title="Close">
                                ✕
                            </button>
                        </div>
                    </div>

                    {{-- Drawer Subtabs --}}
                    @php
                        $hasFile = \App\Services\DocumentStorage::exists($selectedDoc->file_path);
                        $viewable = isset(\App\Http\Controllers\CdeFileController::VIEWABLE[strtolower((string) $selectedDoc->file_type)]);
                        $seesVersions = \App\Http\Controllers\CdeFileController::seesVersions(auth()->user(), $selectedDoc);
                    @endphp
                    <div class="cde-drawer-tabs">
                        <button type="button" wire:click="$set('drawerTab', 'preview')" class="cde-drawer-tab-btn {{ $this->drawerTab === 'preview' ? 'is-active' : '' }}">
                            Preview
                        </button>
                        <button type="button" wire:click="$set('drawerTab', 'attributes')" class="cde-drawer-tab-btn {{ $this->drawerTab === 'attributes' ? 'is-active' : '' }}">
                            Details
                        </button>
                        <button type="button" wire:click="$set('drawerTab', 'ai')" class="cde-drawer-tab-btn {{ $this->drawerTab === 'ai' ? 'is-active' : '' }}">
                            Ask AI
                        </button>
                        <button type="button" wire:click="$set('drawerTab', 'versions')" class="cde-drawer-tab-btn {{ $this->drawerTab === 'versions' ? 'is-active' : '' }}">
                            Versions ({{ $selectedDoc->versions->count() + 1 }})
                        </button>
                        <button type="button" wire:click="$set('drawerTab', 'comments')" class="cde-drawer-tab-btn {{ $this->drawerTab === 'comments' ? 'is-active' : '' }}">
                            Comments ({{ $selectedDoc->comments->count() }})
                        </button>
                        <button type="button" wire:click="$set('drawerTab', 'audit')" class="cde-drawer-tab-btn {{ $this->drawerTab === 'audit' ? 'is-active' : '' }}">
                            Audit Trail
                        </button>
                    </div>

                    {{-- Drawer Body --}}
                    <div class="cde-drawer-body">
                        @if($this->drawerTab === 'preview')
                            @if(! $hasFile)
                                <p class="cde-empty">This document has no file yet.{{ $this->canOnProject('upload_document') ? ' Choose "New version" to add one.' : '' }}</p>
                            @elseif(! $viewable)
                                <p class="cde-empty">{{ strtoupper((string) $selectedDoc->file_type) }} files cannot be shown in the browser. Download it to open it.</p>
                            @elseif(in_array(strtolower($selectedDoc->file_type), ['pdf', 'txt'], true))
                                <iframe wire:key="preview-{{ $selectedDoc->id }}-{{ $selectedDoc->revision }}-{{ $this->previewPage }}" title="{{ $selectedDoc->title }}" class="cde-preview"
                                        src="{{ route('cde-files.show', $selectedDoc->id) }}#page={{ $this->previewPage }}"></iframe>
                            @else
                                <img src="{{ route('cde-files.show', $selectedDoc->id) }}" alt="{{ $selectedDoc->title }}" style="max-width:100%;border-radius:6px;" />
                            @endif

                        @elseif($this->drawerTab === 'ai')
                            @php $index = $this->documentIndex(); $insight = $index?->insight; @endphp
                            @if(! $this->aiReadsDocuments())
                                <p class="cde-empty">Your company has not allowed the AI to read documents. A company administrator can switch it on on the AI page.</p>
                            @elseif($index?->status !== 'ready')
                                <p class="cde-empty">{{ $index ? \App\Models\CdeDocumentIndex::LABELS[$index->status].'.' : ($hasFile ? 'The text of this file is still being read. Try again in a minute.' : 'This document has no file yet.') }}</p>
                            @else
                                <form wire:submit="askDocument" style="display:flex;gap:8px;margin-bottom:14px;">
                                    <input type="text" wire:model="documentQuestion" class="cde-form-input" maxlength="2000" aria-label="Question about this document" placeholder="Ask about this document…" />
                                    <button type="submit" class="cde-btn-primary" wire:loading.attr="disabled" wire:target="askDocument">Ask</button>
                                </form>
                                <p wire:loading wire:target="askDocument, summariseDocument" class="cde-form-hint">Reading the document…</p>
                                @if($this->documentAnswer !== '')
                                    <div class="ai-answer" style="margin-bottom:18px;">{{ \App\Services\Ai\AnswerFormatter::html($this->documentAnswer) }}</div>
                                @endif
                                @if($insight)
                                    <div class="ai-answer">
                                        <h4>Summary</h4>
                                        <ul>@foreach($insight['summary'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                                        @foreach(['dates' => 'Dates', 'obligations' => 'Who must do what', 'watch' => 'Worth checking'] as $key => $heading)
                                            @if(! empty($insight[$key]))
                                                <h4>{{ $heading }}</h4>
                                                <ul>
                                                    @foreach($insight[$key] as $row)
                                                        <li>
                                                            @if($lead = $row['date'] ?? $row['who'] ?? null)<strong>{{ $lead }}:</strong>@endif
                                                            {{ $row['what'] }}
                                                            @if($row['page'])<button type="button" class="ai-cite" wire:click="$set('previewPage', {{ $row['page'] }}); $set('drawerTab', 'preview')">p.{{ $row['page'] }}</button>@endif
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                        @endforeach
                                    </div>
                                    @if($insight['read_to_page'])<p class="cde-form-hint">Long document: summarised up to page {{ $insight['read_to_page'] }}.</p>@endif
                                    <p class="cde-form-hint">Written by AI. Check the page before you act on it.</p>
                                @else
                                    <button type="button" wire:click="summariseDocument" wire:loading.attr="disabled" wire:target="summariseDocument" class="cde-btn-secondary">Summarise, with dates and duties</button>
                                @endif
                            @endif

                        @elseif($this->drawerTab === 'attributes')
                            <div class="cde-meta-grid">
                                <span class="cde-meta-label">Doc Reference:</span>
                                <span class="cde-meta-val" style="font-weight:700;color:#1a73e8;">{{ $selectedDoc->document_number }}</span>

                                <span class="cde-meta-label">Title:</span>
                                <span class="cde-meta-val">{{ $selectedDoc->title }}</span>

                                <span class="cde-meta-label">Revision:</span>
                                <span class="cde-meta-val"><span class="cde-badge cde-badge-rev">{{ $selectedDoc->revision }}</span></span>

                                <span class="cde-meta-label">Status:</span>
                                <span class="cde-meta-val" style="display:flex;align-items:center;gap:8px;">
                                    <span class="cde-badge cde-badge-status">{{ \App\Models\CdeDocument::statusLabel($selectedDoc->status) }}</span>
                                    @php $normStatus = \App\Models\CdeDocument::normalizeStatus($selectedDoc->status); @endphp
                                    <select wire:change="updateDocumentStatus({{ $selectedDoc->id }}, $event.target.value)"
                                            style="font-size:11px;padding:2px 6px;border-radius:4px;border:1px solid var(--cde-border);background:var(--cde-surface);color:var(--cde-text);cursor:pointer;">
                                        <option value="" disabled>Change status...</option>
                                        @foreach($this->documentStatusChoices($selectedDoc->status) as $stKey => $stLabel)
                                            <option value="{{ $stKey }}" {{ $normStatus === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                        @endforeach
                                    </select>
                                </span>

                                <span class="cde-meta-label">Discipline:</span>
                                <span class="cde-meta-val">{{ ucfirst($selectedDoc->discipline ?? 'Other') }}</span>

                                <span class="cde-meta-label">File Type:</span>
                                <span class="cde-meta-val" style="text-transform:uppercase;">{{ $selectedDoc->file_type }}</span>

                                <span class="cde-meta-label">File Size:</span>
                                <span class="cde-meta-val">{{ $selectedDoc->formattedSize() }}</span>

                                <span class="cde-meta-label">Folder:</span>
                                <span class="cde-meta-val">{{ $selectedDoc->folder?->name ?? 'Root' }}</span>

                                <span class="cde-meta-label">Uploaded By:</span>
                                <span class="cde-meta-val">{{ $selectedDoc->uploadedBy?->name ?? 'System' }}</span>

                                <span class="cde-meta-label">Upload Date:</span>
                                <span class="cde-meta-val">{{ $selectedDoc->created_at->format('d-M-Y H:i') }}</span>

                                <span class="cde-meta-label">Task Due Date:</span>
                                <span class="cde-meta-val">{{ $selectedDoc->due_date ? $selectedDoc->due_date->format('d-M-Y') : 'None' }}</span>
                            </div>

                            @if($selectedDoc->description)
                                <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--cde-border);">
                                    <div style="font-size:12px;font-weight:700;margin-bottom:6px;">Description / Purpose</div>
                                    <div style="font-size:12px;color:var(--cde-text-muted);line-height:1.5;">{{ $selectedDoc->description }}</div>
                                </div>
                            @endif

                        @elseif($this->drawerTab === 'versions')
                            <div style="margin-bottom:14px;">
                                <div style="font-weight:700;font-size:13px;margin-bottom:4px;">Current Version: {{ $selectedDoc->revision }}</div>
                                <div style="font-size:11px;color:var(--cde-text-muted);">Uploaded {{ $selectedDoc->created_at->format('d-M-Y') }} by {{ $selectedDoc->uploadedBy?->name ?? 'User' }}</div>
                            </div>

                            @if($selectedDoc->versions->isNotEmpty())
                                <div style="border-top:1px solid var(--cde-border);padding-top:12px;">
                                    <div style="font-size:12px;font-weight:700;margin-bottom:10px;">Previous Revisions</div>
                                    @foreach($selectedDoc->versions as $v)
                                        <div style="padding:10px;border-radius:5px;border:1px solid var(--cde-border);background:var(--cde-surface);margin-bottom:8px;">
                                            <div style="display:flex;justify-content:space-between;align-items:center;">
                                                <span style="font-weight:700;font-size:12px;">Rev {{ $v->version_number }}</span>
                                                <span style="font-size:11px;color:var(--cde-text-muted);">{{ $v->created_at->format('d-M-Y') }}</span>
                                            </div>
                                            @if($seesVersions && \App\Services\DocumentStorage::exists($v->file_path))
                                                <a href="{{ route('cde-files.show', [$selectedDoc->id, $v->id]) }}" target="_blank" rel="noopener" class="cde-doc-link" style="font-size:11px;">Open this version</a>
                                            @endif
                                            @if($v->change_description)
                                                <div style="font-size:11px;color:var(--cde-text-muted);margin-top:4px;">{{ $v->change_description }}</div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                        @elseif($this->drawerTab === 'comments')
                            <div style="margin-bottom:16px;">
                                <div style="font-size:12px;font-weight:700;margin-bottom:6px;color:var(--cde-text);">
                                    Add Review Note / Comment
                                </div>
                                <textarea wire:model="newCommentText"
                                          placeholder="Type a comment or instruction for this document..."
                                          rows="3"
                                          class="cde-form-input"></textarea>
                                <div style="display:flex;justify-content:flex-end;margin-top:8px;">
                                    <button type="button" wire:click="postComment" class="cde-btn-primary" style="padding:5px 14px;font-size:11px;">
                                        Post Note
                                    </button>
                                </div>
                            </div>

                            <div style="border-top:1px solid var(--cde-border);padding-top:14px;">
                                <div style="font-size:12px;font-weight:700;margin-bottom:10px;color:var(--cde-text);">
                                    Discussion History ({{ $selectedDoc->comments->count() }})
                                </div>
                                @forelse($selectedDoc->comments as $c)
                                    @php
                                        $cName = $c->user?->name ?? 'User';
                                        $cParts = explode(' ', trim($cName));
                                        $cInitials = strtoupper(substr($cParts[0] ?? 'U', 0, 1) . substr($cParts[1] ?? '', 0, 1));
                                        if (strlen($cInitials) < 2 && strlen($cParts[0]) >= 2) {
                                            $cInitials = strtoupper(substr($cParts[0], 0, 2));
                                        }
                                        $colors = ['#2563eb', '#7c3aed', '#059669', '#d97706', '#dc2626', '#0891b2', '#4f46e5', '#db2777'];
                                        $cColor = $colors[abs(crc32($cName)) % count($colors)];
                                    @endphp
                                    <div class="cde-comment-card {{ $c->is_resolved ? 'is-resolved' : '' }}" style="padding:10px 12px;margin-bottom:8px;">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                                            <div style="display:flex;align-items:center;gap:6px;">
                                                <div class="cde-avatar" style="width:22px;height:22px;font-size:9.5px;background:{{ $cColor }};">
                                                    {{ $cInitials }}
                                                </div>
                                                <span style="font-weight:700;font-size:11.5px;color:var(--cde-text);">{{ $cName }}</span>
                                                <span style="font-size:10px;color:var(--cde-text-muted);">{{ $c->created_at->diffForHumans() }}</span>
                                            </div>
                                            <button type="button"
                                                    wire:click="toggleCommentResolved({{ $c->id }})"
                                                    class="cde-status-pill {{ $c->is_resolved ? 'cde-status-resolved' : 'cde-status-open' }}"
                                                    style="font-size:9.5px;padding:2px 7px;">
                                                {{ $c->is_resolved ? '✓ Resolved' : '● Open' }}
                                            </button>
                                        </div>
                                        <div style="font-size:12px;color:var(--cde-text);line-height:1.45;word-break:break-word;">
                                            {!! nl2br(e($c->comment)) !!}
                                        </div>
                                    </div>
                                @empty
                                    <div style="text-align:center;color:var(--cde-text-muted);font-size:11px;padding:20px;background:var(--cde-surface);border-radius:6px;">
                                        No comments on this document yet. Type above to leave the first note.
                                    </div>
                                @endforelse
                            </div>

                        @elseif($this->drawerTab === 'audit')
                            <div style="font-size:12px;font-weight:700;margin-bottom:12px;color:var(--cde-text);">
                                Activity Logs & Audit History
                            </div>
                            @php
                                $auditLogs = $selectedDoc->activityLogs()->with('user')->take(30)->get();
                            @endphp
                            @if($auditLogs->isNotEmpty())
                                <div style="display:flex;flex-direction:column;gap:8px;">
                                    @foreach($auditLogs as $log)
                                        <div style="padding:10px;border-radius:6px;border:1px solid var(--cde-border);background:var(--cde-surface);">
                                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                                                <span class="cde-badge cde-badge-rev" style="text-transform:uppercase;font-size:9.5px;">{{ $log->action }}</span>
                                                <span style="font-size:10px;color:var(--cde-text-muted);">{{ $log->created_at->format('d-M-Y H:i') }}</span>
                                            </div>
                                            <div style="font-size:11.5px;color:var(--cde-text);line-height:1.4;">
                                                {{ $log->description ?: 'Activity recorded' }}
                                            </div>
                                            <div style="font-size:10px;color:var(--cde-text-muted);margin-top:4px;">
                                                By: {{ $log->user?->name ?? 'System' }}
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div style="text-align:center;color:var(--cde-text-muted);font-size:11px;padding:20px;background:var(--cde-surface);border-radius:6px;">
                                    No audit history recorded for this document yet.
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        @endif
    @endif

    {{-- ══════════════════════════════════════════════════════════════════════
         5. FOLDER MODALS: NEW FOLDER & RENAME (CLEAN DESIGN - NO ISO)
         ══════════════════════════════════════════════════════════════════════ --}}
    @if($this->showNewFolderModal)
        @php
            $parentFolder = $this->newFolderParentId
                ? \App\Models\CdeFolder::where('cde_project_id', $this->record->id)->find($this->newFolderParentId)
                : null;
        @endphp
        <div class="cde-modal-backdrop"
             role="dialog"
             aria-modal="true"
             aria-label="Create New Folder"
             @keydown.escape.window="$wire.set('showNewFolderModal', false)"
             wire:click.self="$set('showNewFolderModal', false)">
            <div class="cde-modal-card">
                {{-- Header --}}
                <div class="cde-modal-header">
                    <div class="cde-modal-title">
                        <span style="display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:6px;background:#fef3c7;color:#d97706;flex-shrink:0;">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
                                <path d="M19.5 21a3 3 0 003-3v-4.5a3 3 0 00-3-3h-15a3 3 0 00-3 3V18a3 3 0 003 3h15zM1.5 10.146V6a3 3 0 013-3h5.379a2.25 2.25 0 011.59.659l2.122 2.121c.14.141.331.22.53.22H19.5a3 3 0 013 3v1.146A4.483 4.483 0 0019.5 9h-15a4.483 4.483 0 00-3 1.146z" />
                            </svg>
                        </span>
                        <div>
                            <div>Create New Folder</div>
                            <div style="font-size:11px;font-weight:400;color:var(--cde-text-muted);">
                                Location: <span style="font-weight:600;color:var(--cde-text);">{{ $parentFolder ? $parentFolder->name : 'Project Root' }}</span>
                            </div>
                        </div>
                    </div>
                    <button type="button" wire:click="$set('showNewFolderModal', false)" class="cde-icon-btn" title="Close">
                        <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor">
                            <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="cde-modal-body">
                    <div style="margin-bottom:16px;">
                        <label class="cde-form-label">
                            <span>Folder Name <span style="color:#ef4444;">*</span></span>
                        </label>
                        <input type="text"
                               wire:model="newFolderName"
                               wire:keydown.enter="submitNewFolder"
                               placeholder="e.g. 01.1.6 Environmental Management Plan"
                               class="cde-form-input"
                               autofocus />
                    </div>

                    <div>
                        <label class="cde-form-label">
                            <span>Comments & Purpose</span>
                            <span style="font-weight:400;color:var(--cde-text-muted);font-size:10.5px;">Optional</span>
                        </label>
                        <textarea wire:model="newFolderDescription"
                                  placeholder="Add notes, purpose, or guidelines for files and deliverables in this folder..."
                                  rows="3"
                                  class="cde-form-input"></textarea>
                        <p class="cde-form-hint">
                            Comments added here will be saved as the folder's guidelines and visible to all project collaborators.
                        </p>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="cde-modal-footer">
                    <button type="button" wire:click="$set('showNewFolderModal', false)" class="cde-btn-secondary">
                        Cancel
                    </button>
                    <button type="button" wire:click="submitNewFolder" class="cde-btn-primary">
                        <svg viewBox="0 0 20 20" width="13" height="13" fill="currentColor">
                            <path fill-rule="evenodd" d="M10 5a1 1 0 011 1v3h3a1 1 0 110 2h-3v3a1 1 0 11-2 0v-3H6a1 1 0 110-2h3V6a1 1 0 011-1z" clip-rule="evenodd" />
                        </svg>
                        <span>Create Folder</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($this->showRenameFolderModal)
        <div class="cde-modal-backdrop"
             role="dialog"
             aria-modal="true"
             aria-label="Edit Folder & Guidelines"
             @keydown.escape.window="$wire.set('showRenameFolderModal', false)"
             wire:click.self="$set('showRenameFolderModal', false)">
            <div class="cde-modal-card">
                {{-- Header --}}
                <div class="cde-modal-header">
                    <div class="cde-modal-title">
                        <span style="display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:6px;background:#e0f2fe;color:#0369a1;flex-shrink:0;">
                            <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor">
                                <path d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z" />
                            </svg>
                        </span>
                        <div>
                            <div>Edit Folder & Guidelines</div>
                            <div style="font-size:11px;font-weight:400;color:var(--cde-text-muted);">
                                Update name, notes, or purpose guidelines
                            </div>
                        </div>
                    </div>
                    <button type="button" wire:click="$set('showRenameFolderModal', false)" class="cde-icon-btn" title="Close">
                        <svg viewBox="0 0 20 20" width="14" height="14" fill="currentColor">
                            <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="cde-modal-body">
                    <div style="margin-bottom:16px;">
                        <label class="cde-form-label">
                            <span>Folder Name <span style="color:#ef4444;">*</span></span>
                        </label>
                        <input type="text"
                               wire:model="renameFolderName"
                               wire:keydown.enter="submitRenameFolder"
                               class="cde-form-input" />
                    </div>

                    <div>
                        <label class="cde-form-label">
                            <span>Comments & Purpose Guidelines</span>
                        </label>
                        <textarea wire:model="renameFolderDescription"
                                  placeholder="Update notes, purpose, or instructions for this folder..."
                                  rows="3"
                                  class="cde-form-input"></textarea>
                        <p class="cde-form-hint">
                            Update instructions or guidelines for files kept in this folder.
                        </p>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="cde-modal-footer">
                    <button type="button" wire:click="$set('showRenameFolderModal', false)" class="cde-btn-secondary">
                        Cancel
                    </button>
                    <button type="button" wire:click="submitRenameFolder" class="cde-btn-primary">
                        Save Changes
                    </button>
                </div>
            </div>
        </div>
    @endif

    <x-filament-actions::modals />

</x-filament-panels::page>