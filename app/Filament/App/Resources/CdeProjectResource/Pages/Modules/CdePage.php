<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages\Modules;

use App\Filament\App\Concerns\ExportsTableCsv;
use App\Filament\App\Resources\CdeProjectResource\Pages\BaseModulePage;
use App\Filament\App\Support\GovernanceUiHelper;
use App\Filament\App\Support\ReviewActions;
use App\Models\CdeActivityLog;
use App\Models\CdeDocument;
use App\Models\CdeDocumentComment;
use App\Models\CdeDocumentIndex;
use App\Models\CdeDocumentVersion;
use App\Models\CdeFolder;
use App\Models\DocumentShare;
use App\Models\DocumentSubmission;
use App\Models\Rfi;
use App\Models\Transmittal;
use App\Models\TransmittalItem;
use App\Models\User;
use App\Services\Ai\AiUnavailable;
use App\Services\Ai\DocumentInsight;
use App\Services\Ai\ProjectAssistant;
use App\Services\CdeFolderTemplateService;
use App\Services\Documents\DocumentSearch;
use App\Services\DocumentStorage;
use App\Support\StoragePath;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use ZipArchive;

class CdePage extends BaseModulePage implements HasForms, HasTable
{
    use ExportsTableCsv;
    use InteractsWithForms;
    use InteractsWithTable;

    protected static string $moduleCode = 'cde';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-folder-open';

    protected static ?string $navigationLabel = 'Documents';

    protected static ?string $title = 'Document Management';

    protected string $view = 'filament.app.pages.modules.cde';

    // ── Folder & Navigation State ─────────────────────────────────────
    public ?int $currentFolderId = null;

    public string $folderPath = 'Root';

    public bool $showShareModal = false;

    public ?int $sharingDocumentId = null;

    #[\Livewire\Attributes\Url(as: 'tab')]
    public string $activeDocTab = 'files'; // 'files', 'distribution', 'comments', 'pipeline'

    // ── CDE Explorer & Tree Navigation ──────────────────────────────
    public string $folderSearch = '';

    public array $expandedFolderIds = [];

    public bool $isTreeCollapsed = false;

    // ── CDE Quick Filter & Status Strip ─────────────────────────────────
    // 'all', 'incomplete', 'overdue', 'due_today', 'unread_comments'
    public string $quickFilter = 'all';

    // ── CDE Table Search, Filter & Sort ─────────────────────────────
    public string $searchDoc = '';

    public string $filterDiscipline = '';

    public string $filterStatus = '';

    public string $filterFileType = '';

    public string $sortBy = 'date'; // 'date', 'doc_ref', 'title'

    public string $sortDirection = 'desc';

    public int $perPage = 50;

    public int $currentPage = 1;

    /** @var array<string, mixed>|null Memoized folder breadcrumb for the current request (single query). */
    protected ?array $folderBreadcrumb = null;

    // ── Multi-select / Batch operations ───────────────────────────────
    public array $selectedDocIds = [];

    public bool $selectAll = false;

    // ── CDE Slide-over Document Detail Drawer ───────────────────────
    public bool $drawerOpen = false;

    public ?int $selectedDocId = null;

    public string $drawerTab = 'attributes'; // 'preview', 'attributes', 'ai', 'versions', 'comments', 'audit'

    public int $previewPage = 1;

    public string $documentQuestion = '';

    public string $documentAnswer = '';

    public string $newCommentText = '';

    // ── Modals: New Folder & Rename Folder (Clean Design, No ISO) ──────
    public bool $showNewFolderModal = false;

    public ?int $newFolderParentId = null;

    public string $newFolderName = '';

    public string $newFolderDescription = ''; // Comments & purpose for this folder

    public bool $showRenameFolderModal = false;

    public ?int $renameFolderId = null;

    public string $renameFolderName = '';

    public string $renameFolderDescription = '';

    // ── Comments Hub & Collaboration State ────────────────────────────
    public string $commentFilterStatus = 'all'; // 'all', 'open', 'resolved'

    public string $commentSearch = '';

    /** Discussions and transmittals show the newest first, this many at a time ("Show more" adds more). */
    public int $commentLimit = 50;

    public int $transmittalLimit = 50;

    public ?int $commentTargetDocId = null;

    public ?int $replyToCommentId = null;

    public string $replyCommentText = '';

    public bool $showNewCommentBox = false;

    public string $newFolderCommentText = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->currentFolderId = request()->query('folder') ? (int) request()->query('folder') : null;

        // Auto-initialize standard infrastructure project structure if project has 0 folders
        if ($this->record->folders()->count() === 0) {
            // Folders only: a real project must not start with documents that do not exist.
            CdeFolderTemplateService::initialize($this->record, 'infrastructure', false);
        }

        // If no folder specified in query, pick folder with documents or first folder
        if ($this->currentFolderId === null) {
            $folderWithDocs = CdeFolder::where('cde_project_id', $this->record->id)
                ->whereHas('documents')
                ->first()
                ?? CdeFolder::where('cde_project_id', $this->record->id)->first();

            if ($folderWithDocs) {
                $this->currentFolderId = $folderWithDocs->id;
            }
        }

        // A link to one document (from the assistant, an email…) opens it at that page.
        if ($document = $this->projectDocumentQuery()->find((int) request()->query('doc'))) {
            $this->currentFolderId = $document->cde_folder_id;
            $this->openDrawer($document->id, request()->query('page') ? 'preview' : 'attributes');
            $this->previewPage = max(1, (int) request()->query('page', 1));
        }

        $this->updateFolderPath();
        $this->expandAncestorsOfCurrentFolder();
    }

    /**
     * Folder breadcrumb for the currently selected folder, computed with
     * a SINGLE query regardless of folder depth (the old implementation
     * ran one query per ancestor in a loop — classic N+1).
     *
     * Returns: ['ancestors' => [['id' => int, 'name' => string], ...] (root → parent), 'path' => 'Root / A / B']
     * Memoized for the duration of the current Livewire request.
     */
    public function folderBreadcrumb(): array
    {
        if ($this->folderBreadcrumb !== null) {
            return $this->folderBreadcrumb;
        }

        $ancestors = [];
        $path = 'Root';

        if ($this->currentFolderId !== null) {
            // Load only the breadcrumb columns for every folder of the
            // project in one query, then walk the parent chain in memory.
            $foldersById = CdeFolder::where('cde_project_id', $this->record->id)
                ->get(['id', 'parent_id', 'name'])
                ->getDictionary();

            $chain = [];
            $folder = $foldersById[$this->currentFolderId] ?? null;
            $guard = 0;

            while ($folder !== null && $guard++ < 100) {
                array_unshift($chain, ['id' => (int) $folder->id, 'name' => $folder->name]);
                $folder = $folder->parent_id !== null
                    ? ($foldersById[$folder->parent_id] ?? null)
                    : null;
            }

            if ($chain !== []) {
                $ancestors = $chain;
                $path = implode(' / ', array_column($chain, 'name'));
            }
        }

        return $this->folderBreadcrumb = ['ancestors' => $ancestors, 'path' => $path];
    }

    protected function expandAncestorsOfCurrentFolder(): void
    {
        foreach ($this->folderBreadcrumb()['ancestors'] as $ancestor) {
            if (! in_array($ancestor['id'], $this->expandedFolderIds, true)) {
                $this->expandedFolderIds[] = $ancestor['id'];
            }
        }
    }

    protected function updateFolderPath(): void
    {
        // Invalidate the memoized breadcrumb — folder context changed.
        $this->folderBreadcrumb = null;

        if ($this->currentFolderId === null) {
            $this->folderPath = 'Root';

            return;
        }

        $this->folderPath = $this->folderBreadcrumb()['path'];
    }

    // ── Header Actions ────────────────────────────────────────────────
    protected function capabilityFor(string $action, ?\Illuminate\Database\Eloquent\Model $record): ?string
    {
        return 'upload_document';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('uploadDocument')
                ->label('Upload Document')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->size('xs')
                ->modalWidth('2xl')
                ->schema([
                    Forms\Components\FileUpload::make('file')
                        ->label('Files')
                        ->multiple()
                        ->maxFiles(20)
                        ->storeFileNamesIn('file_names')
                        ->helperText('Choose one file, or up to 20 at once.')
                        ->disk(DocumentStorage::DISK)
                        ->directory(StoragePath::documents($this->record))
                        ->maxSize(102400) // 100MB
                        ->required()
                        ->validationAttribute('file')
                        ->validationMessages([
                            'required' => 'Please select a file to upload.',
                            'max' => 'The file is too large. Maximum size is 100MB.',
                        ]),
                    Forms\Components\TextInput::make('document_number')
                        ->label('Document number')
                        ->maxLength(255)
                        ->placeholder(fn () => $this->nextDocumentNumber())
                        ->helperText('Leave empty to number automatically. With several files the number and title are always automatic.')
                        // The same document again is a new version, not a second document.
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (CdeDocument::withoutGlobalScope('visibility')->where('cde_project_id', $this->record->id)->where('document_number', trim((string) $value))->exists()) {
                                $fail('This number is already used on the project. To replace that file, open the document and choose "New version".');
                            }
                        }),
                    Forms\Components\TextInput::make('title')
                        ->maxLength(255)
                        ->placeholder('Leave empty to use the file name'),
                    Forms\Components\Select::make('cde_folder_id')
                        ->label('Target Folder')
                        ->options(fn () => CdeFolder::where('cde_project_id', $this->record->id)
                            ->orderBy('name')
                            ->pluck('name', 'id'))
                        ->default(fn () => $this->currentFolderId)
                        ->searchable()
                        ->nullable(),
                    Forms\Components\Select::make('discipline')->options([
                        'architecture' => 'Architecture',
                        'structural' => 'Structural',
                        'mechanical' => 'Mechanical',
                        'electrical' => 'Electrical',
                        'plumbing' => 'Plumbing',
                        'civil' => 'Civil',
                        'landscape' => 'Landscape',
                        'other' => 'Other',
                    ])->default('civil'),
                    Forms\Components\Select::make('revision')->options([
                        'P01' => 'P01',
                        'P02' => 'P02',
                        'P03' => 'P03',
                        'P04' => 'P04',
                        'P05' => 'P05',
                        'P06' => 'P06',
                        'C01' => 'C01',
                        'C02' => 'C02',
                        'C03' => 'C03',
                        'A' => 'Rev A',
                        'B' => 'Rev B',
                        'C' => 'Rev C',
                    ])->default('P01')->label('Revision'),
                    Forms\Components\Select::make('status')
                        ->options(fn () => $this->documentStatusChoices())
                        ->default('wip')
                        ->label('Status'),
                    Forms\Components\DatePicker::make('due_date')
                        ->label('Task Review Due Date')
                        ->nullable(),
                    Forms\Components\Textarea::make('description')->rows(2)->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    $files = array_map($this->justUploaded(...), array_values((array) $data['file']));
                    $single = count($files) === 1;

                    \Illuminate\Support\Facades\DB::transaction(function () use ($data, $files, $single): void {
                        $status = app(\App\Services\Documents\DocumentReview::class)->startingStatus($this->record, $data['discipline'] ?? 'other', $data['status'] ?? 'wip', auth()->user());
                        foreach ($files as $path) {
                            $name = pathinfo((string) ($data['file_names'][$path] ?? ''), PATHINFO_FILENAME);
                            $doc = CdeDocument::create([
                                'company_id' => $this->record->company_id,
                                'cde_project_id' => $this->record->id,
                                'cde_folder_id' => $data['cde_folder_id'] ?? $this->currentFolderId,
                                'title' => ($single ? trim((string) ($data['title'] ?? '')) : '') ?: mb_substr(trim(str_replace('_', ' ', $name)), 0, 255) ?: 'Untitled document',
                                'document_number' => ($single ? trim((string) ($data['document_number'] ?? '')) : '') ?: $this->nextDocumentNumber(),
                                'discipline' => $data['discipline'] ?? 'other',
                                'revision' => $data['revision'] ?? 'P01',
                                'status' => $status === 'under_review' ? 'draft' : $status,
                                'due_date' => $data['due_date'] ?? null,
                                'description' => $data['description'] ?? null,
                                'file_path' => $path,
                                'file_size' => DocumentStorage::size($path) ?? 0,
                                'file_type' => strtolower(pathinfo($path, PATHINFO_EXTENSION)),
                                'uploaded_by' => auth()->id(),
                            ]);
                            if ($status === 'under_review') {
                                app(\App\Services\Documents\DocumentReview::class)->submit($doc, auth()->user());
                            }
                        }
                    });

                    Notification::make()->title($single ? 'Document uploaded' : count($files).' documents uploaded')->success()->send();
                }),

            Action::make('createFolder')
                ->label('New Folder')
                ->icon('heroicon-o-folder-plus')
                ->color('gray')
                ->size('xs')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Folder Name')
                        ->placeholder('e.g. 01.2 Site Surveys & Photos')
                        ->required()->maxLength(255),
                    Forms\Components\Select::make('parent_id')
                        ->label('Parent Folder')
                        ->options(fn () => collect([null => '📁 Root Level'])->merge(
                            CdeFolder::where('cde_project_id', $this->record->id)->orderBy('name')->pluck('name', 'id')
                        ))
                        ->default(fn () => $this->currentFolderId)
                        ->searchable(),
                    Forms\Components\Textarea::make('description')
                        ->label('Comments & Purpose')
                        ->placeholder('Add comments, notes, or guidelines for files in this folder...')
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    $folder = CdeFolder::create([
                        'cde_project_id' => $this->record->id,
                        'company_id' => $this->record->company_id,
                        'parent_id' => $data['parent_id'] ?? $this->currentFolderId,
                        'name' => $data['name'],
                        'description' => $data['description'] ?? null,
                        'created_by' => auth()->id(),
                    ]);

                    if (! empty($data['description'])) {
                        CdeDocumentComment::create([
                            'cde_folder_id' => $folder->id,
                            'user_id' => auth()->id() ?? User::memberOf($this->record->company_id)->value('id') ?? 1,
                            'comment' => $data['description'],
                            'is_resolved' => false,
                        ]);
                    }

                    if ($folder->parent_id && ! in_array($folder->parent_id, $this->expandedFolderIds, true)) {
                        $this->expandedFolderIds[] = $folder->parent_id;
                    }

                    $this->currentFolderId = $folder->id;
                    $this->updateFolderPath();
                    Notification::make()->title('Folder created successfully')->success()->send();
                }),

            Action::make('applyDirectoryTemplate')
                ->label('Directory Templates')
                ->icon('heroicon-o-folder-plus')
                ->color('info')
                ->size('xs')
                ->modalHeading('Apply Project Directory Template')
                ->modalDescription('Select a standardized industry structure to initialize or expand your project repository.')
                ->schema([
                    Forms\Components\Select::make('template')
                        ->label('Structure Template')
                        ->options([
                            'infrastructure' => 'Infrastructure & EPC Lifecycle (Governance, Design, Commercial, Controls, Operations, QHSE, Handover)',
                            'iso19650' => 'ISO 19650 Information Containers (00 WIP, 01 Shared, 02 Published, 03 Archived)',
                            'basic' => 'Core Project Repository (General, Technical Drawings, Commercial)',
                        ])
                        ->default('infrastructure')
                        ->required(),
                    Forms\Components\Toggle::make('seed_sample_docs')
                        ->label('Include baseline starter documents & guidance manuals')
                        ->default(true),
                ])
                ->action(function (array $data) {
                    $this->initializeFolderTemplate($data['template'] ?? 'infrastructure', (bool) ($data['seed_sample_docs'] ?? true));
                }),

            Action::make('distribute')
                ->label('Distribute')
                ->icon('heroicon-o-share')
                ->color('primary')
                ->size('xs')
                ->modalWidth('3xl')
                ->visible(fn () => \App\Filament\App\Support\GovernanceUiHelper::canOnProject($this->record, 'upload_document'))
                ->modalDescription('Choose why you are issuing the documents. The distribution rules decide which parties receive them: one transmittal per party, emailed with a one-click "acknowledge" link.')
                ->schema([
                    Forms\Components\Select::make('purpose')->options(Transmittal::$purposes)->required()->default('for_review')->live()
                        ->afterStateUpdated(fn ($state, $set) => $set('parties', $this->distributionParties($state, true))),
                    Forms\Components\Select::make('document_ids')->label('Documents')->multiple()->required()
                        ->searchable()
                        ->default(fn () => array_map('intval', $this->selectedDocIds))
                        ->getSearchResultsUsing(fn (string $search) => CdeDocument::where('cde_project_id', $this->record->id)
                            ->where(fn ($q) => $q->where('document_number', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%"))
                            ->orderBy('document_number')->limit(50)->get(['id', 'document_number', 'title', 'revision'])
                            ->mapWithKeys(fn ($d) => [$d->id => "{$d->document_number} — {$d->title} (Rev {$d->revision})"])->all())
                        ->getOptionLabelsUsing(fn (array $values) => CdeDocument::where('cde_project_id', $this->record->id)->whereIn('id', $values)
                            ->get(['id', 'document_number', 'title', 'revision'])
                            ->mapWithKeys(fn ($d) => [$d->id => "{$d->document_number} — {$d->title} (Rev {$d->revision})"])->all())
                        ->helperText('Type a document number or title. Documents ticked in the list are pre-selected.'),
                    Forms\Components\CheckboxList::make('parties')->label('Receiving parties')
                        ->options(fn () => $this->distributionParties(null))
                        ->default(fn () => $this->distributionParties('for_review', true))
                        ->helperText('Pre-ticked from the distribution rules for this purpose. Untick or add parties for this issue only.')
                        ->columns(2)->required(),
                    Forms\Components\Textarea::make('note')->label('Cover note')->rows(3),
                ])
                ->action(function (array $data): void {
                    try {
                        $sent = app(\App\Services\Collaboration\DistributionService::class)->distribute(
                            $this->record, $data['document_ids'], $data['purpose'], auth()->user(), $data['note'] ?? null,
                            array_map('intval', $data['parties'] ?? []),
                        );
                        Notification::make()->title('Sent to '.$sent->count().' part'.($sent->count() === 1 ? 'y' : 'ies'))
                            ->body($sent->map(fn ($t) => "{$t->transmittal_number} → {$t->to_organization}")->join(', '))->success()->send();
                    } catch (\DomainException $e) {
                        Notification::make()->title($e->getMessage())->warning()->send();
                    }
                }),

            Action::make('createTransmittal')
                ->label('Create Transmittal')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->size('xs')
                ->modalWidth('3xl')
                ->schema([
                    Section::make('Transmittal Details')->schema([
                        Forms\Components\TextInput::make('transmittal_number')->label('Transmittal #')
                            ->default(fn () => \App\Support\RecordNumber::next(Transmittal::class, 'transmittal_number', 'TR-', (int) $this->record->company_id, $this->record->id, 4))
                            ->required()->maxLength(50),
                        Forms\Components\TextInput::make('subject')->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\TextInput::make('to_organization')->label('To Organization')->required()->maxLength(255),
                        Forms\Components\TextInput::make('to_contact')->label('Contact Person')->maxLength(255),
                        Forms\Components\Select::make('purpose')->options(Transmittal::$purposes)->required()->default('for_information'),
                        Forms\Components\Textarea::make('description')->label('Cover Note')->rows(3)->columnSpanFull(),
                    ])->columns(2),
                    Section::make('Attached Documents')->schema([
                        Forms\Components\CheckboxList::make('document_ids')
                            ->label('Select Documents to Transmit')
                            ->options(
                                fn () => CdeDocument::where('cde_project_id', $this->record->id)
                                    ->orderByDesc('created_at')
                                    ->get()
                                    ->mapWithKeys(fn ($doc) => [$doc->id => "{$doc->document_number} — {$doc->title} (Rev {$doc->revision})"])
                                    ->toArray()
                            )
                            ->searchable()
                            ->columns(1)
                            ->columnSpanFull(),
                    ]),
                ])
                ->action(function (array $data): void {
                    $transmittal = Transmittal::create([
                        'company_id' => $this->record->company_id,
                        'cde_project_id' => $this->record->id,
                        'transmittal_number' => $data['transmittal_number'],
                        'subject' => $data['subject'],
                        'description' => $data['description'] ?? null,
                        'to_organization' => $data['to_organization'],
                        'to_contact' => $data['to_contact'] ?? null,
                        'purpose' => $data['purpose'],
                        'from_user_id' => auth()->id(),
                        'status' => 'draft',
                    ]);

                    if (! empty($data['document_ids'])) {
                        foreach ($data['document_ids'] as $docId) {
                            TransmittalItem::create([
                                'transmittal_id' => $transmittal->id,
                                'cde_document_id' => $docId,
                                'copies' => 1,
                            ]);
                        }
                    }

                    Notification::make()->title('Transmittal created with '.count($data['document_ids'] ?? []).' document(s)')->success()->send();
                }),

            Action::make('createRfi')
                ->label('New RFI')
                ->icon('heroicon-o-question-mark-circle')
                ->color('warning')
                ->size('xs')
                ->modalWidth('2xl')
                ->schema([
                    Section::make('Request For Information')->schema([
                        Forms\Components\TextInput::make('rfi_number')->label('RFI #')
                            ->default(fn () => \App\Support\RecordNumber::next(Rfi::class, 'rfi_number', 'RFI-', (int) $this->record->company_id, $this->record->id, 4))
                            ->required()->maxLength(50),
                        Forms\Components\Select::make('priority')->options(Rfi::$priorities)->default('medium')->required(),
                        Forms\Components\TextInput::make('subject')->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\Textarea::make('question')->required()->rows(4)->columnSpanFull(),
                        Forms\Components\Select::make('assigned_to')->label('Assign To')
                            ->options(fn () => $this->peopleOptions())
                            ->searchable()->nullable(),
                        Forms\Components\DatePicker::make('due_date')->label('Due Date')->nullable(),
                        Forms\Components\Select::make('cde_document_id')->label('Related Document')
                            ->options(fn () => CdeDocument::where('cde_project_id', $this->record->id)
                                ->orderBy('document_number')
                                ->get()
                                ->mapWithKeys(fn ($doc) => [$doc->id => "{$doc->document_number} — {$doc->title}"])
                                ->toArray())
                            ->searchable()->nullable()->placeholder('Select a document (optional)'),
                    ])->columns(2),
                ])
                ->action(function (array $data): void {
                    Rfi::create([
                        'company_id' => $this->record->company_id,
                        'cde_project_id' => $this->record->id,
                        'cde_document_id' => $data['cde_document_id'] ?? null,
                        'rfi_number' => $data['rfi_number'],
                        'subject' => $data['subject'],
                        'question' => $data['question'],
                        'priority' => $data['priority'],
                        'assigned_to' => $data['assigned_to'] ?? null,
                        'due_date' => $data['due_date'] ?? null,
                        'raised_by' => auth()->id(),
                        'status' => 'open',
                    ]);
                    Notification::make()->title('RFI created successfully.')->success()->send();
                }),
        ];
    }

    // ── CDE Folder Tree Operations ──────────────────────────────────
    public function selectFolder(?int $folderId): void
    {
        $this->currentFolderId = $folderId;
        $this->selectedDocIds = [];
        $this->selectAll = false;
        $this->currentPage = 1;
        $this->updateFolderPath();
        $this->expandAncestorsOfCurrentFolder();
    }

    public function toggleFolderExpand(int $folderId): void
    {
        if (in_array($folderId, $this->expandedFolderIds, true)) {
            $this->expandedFolderIds = array_values(array_diff($this->expandedFolderIds, [$folderId]));
        } else {
            $this->expandedFolderIds[] = $folderId;
        }
    }

    public function expandAllFolders(): void
    {
        $this->expandedFolderIds = CdeFolder::where('cde_project_id', $this->record->id)->pluck('id')->toArray();
    }

    public function collapseAllFolders(): void
    {
        $this->expandedFolderIds = [];
    }

    public function toggleTreeCollapse(): void
    {
        $this->isTreeCollapsed = ! $this->isTreeCollapsed;
    }

    public function setQuickFilter(string $filter): void
    {
        $this->quickFilter = $filter;
        $this->currentPage = 1;
    }

    public function toggleFlag(int $docId): void
    {
        if ($this->denied('upload_document')) {
            return;
        }

        $doc = CdeDocument::where('cde_project_id', $this->record->id)->find($docId);
        if ($doc) {
            $doc->update(['is_flagged' => ! $doc->is_flagged]);
        }
    }

    public function toggleSelectDoc(int $docId): void
    {
        if (in_array($docId, $this->selectedDocIds, true)) {
            $this->selectedDocIds = array_values(array_diff($this->selectedDocIds, [$docId]));
        } else {
            $this->selectedDocIds[] = $docId;
        }
        // Cheap COUNT on the filtered query — no model hydration.
        $total = $this->filteredDocumentsQuery()->toBase()->count();
        $this->selectAll = count($this->selectedDocIds) > 0 && count($this->selectedDocIds) >= $total;
    }

    public function toggleSelectAll(): void
    {
        if ($this->selectAll) {
            $this->selectedDocIds = [];
            $this->selectAll = false;
        } else {
            // Pluck raw ids from the filtered query — previously this
            // hydrated a full page of document models with relations.
            $this->selectedDocIds = $this->filteredDocumentsQuery()
                ->toBase()
                ->pluck('cde_documents.id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $this->selectAll = true;
        }
    }

    public function setSort(string $field): void
    {
        if ($this->sortBy === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $field;
            $this->sortDirection = 'desc';
        }
    }

    // ── Project-scoped lookups (defense-in-depth tenancy) ──────────────
    // Every wire:click action must resolve the target record THROUGH the
    // current project, so a forged cross-project (or cross-company) id can
    // never reach data this page does not own.

    /** Documents belonging to THIS project only. */
    protected function projectDocumentQuery()
    {
        return CdeDocument::where('cde_project_id', $this->record->id);
    }

    /** Folders belonging to THIS project only. */
    protected function projectFolderQuery()
    {
        return CdeFolder::where('cde_project_id', $this->record->id);
    }

    /**
     * Comments attached to documents or folders of THIS project only.
     * (CdeDocumentComment carries no company_id column, so the scope is
     * expressed through its parent relations.)
     */
    protected function projectCommentQuery()
    {
        return CdeDocumentComment::where(function ($q) {
            $q->whereHas('document', fn ($d) => $d->where('cde_project_id', $this->record->id))
                ->orWhereHas('folder', fn ($f) => $f->where('cde_project_id', $this->record->id));
        });
    }

    /** True when the document id belongs to this project. */
    protected function documentBelongsToProject(int $docId): bool
    {
        return $this->projectDocumentQuery()->whereKey($docId)->exists();
    }

    /** True when the folder id belongs to this project. */
    protected function folderBelongsToProject(int $folderId): bool
    {
        return $this->projectFolderQuery()->whereKey($folderId)->exists();
    }

    public function openDrawer(int $docId, string $tab = 'attributes'): void
    {
        // Only open documents that belong to THIS project.
        if (! $this->documentBelongsToProject($docId)) {
            Notification::make()->title('Document not found')->danger()->send();

            return;
        }

        $this->selectedDocId = $docId;
        $this->drawerTab = $tab;
        $this->previewPage = 1;
        $this->documentQuestion = $this->documentAnswer = '';
        $this->drawerOpen = true;
    }

    public function closeDrawer(): void
    {
        $this->drawerOpen = false;
    }

    /** Approved (locked) documents: only parties allowed to revise locked records may change them. */
    protected function canChangeLocked(): bool
    {
        if (app(\App\Services\ProjectResponsibilityMatrix::class)->can(auth()->user(), $this->record, 'revise_locked')) {
            return true;
        }

        Notification::make()->danger()->title('Not allowed')
            ->body('Your party cannot change approved documents on this project.')->send();

        return false;
    }

    /** Statuses this person may give a document (its present one included). */
    public function documentStatusChoices(?string $current = null): array
    {
        $current = $current === null ? null : CdeDocument::normalizeStatus($current);

        return array_filter(CdeDocument::$statuses, fn ($status) => $status === $current
            || $this->canOnProject(CdeDocument::needsReviewer($current ?? 'wip', $status) ? 'approve_document' : 'upload_document'), ARRAY_FILTER_USE_KEY);
    }

    public function updateDocumentStatus(int $docId, string $newStatus): void
    {
        $doc = CdeDocument::where('cde_project_id', $this->record->id)->findOrFail($docId);
        $oldStatus = $doc->status;

        if (! array_key_exists($newStatus, CdeDocument::$statuses)) {
            return;
        }

        // Reviews have one process, whoever starts them and wherever from (see DocumentReview).
        $review = app(\App\Services\Documents\DocumentReview::class);
        $from = CdeDocument::normalizeStatus($oldStatus);
        if ($newStatus === 'under_review' && in_array($from, ['wip', 'draft', 'revision'], true)) {
            ReviewActions::submit($doc);

            return;
        }
        if ($newStatus === 'approved' && $from === 'under_review') {
            ReviewActions::approve($doc);

            return;
        }
        // With a workflow the only move made here among these is publishing what was approved. Being archived proves
        // nothing: a draft can be archived too.
        if ($doc->openReview()->exists() || ($newStatus !== $from && in_array($newStatus, ['under_review', 'approved', 'published', 'revision'], true)
            && [$from, $newStatus] !== ['approved', 'published'] && $review->workflowFor($doc))) {
            Notification::make()->warning()->title('This document follows an approval workflow')
                ->body('Submit it for review; each step is approved or returned from the document itself.')->send();

            return;
        }

        // Approving, publishing and returning are for reviewers; uploading is not enough.
        if ($this->denied(CdeDocument::needsReviewer($oldStatus, $newStatus) ? 'approve_document' : 'upload_document')) {
            return;
        }

        if ($oldStatus === $newStatus) {
            return;
        }

        if ($doc->isLocked()) {
            // Approved documents move forward (publish / archive) without reopening;
            // anything else needs a new revision so the approved state is kept.
            $forward = ['approved' => ['published', 'archived'], 'published' => ['archived']];
            if (! $this->canChangeLocked()) {
                return;
            }
            if (! in_array($newStatus, $forward[$oldStatus] ?? [], true)) {
                Notification::make()->warning()->title('Document is locked')
                    ->body("{$doc->document_number} is {$oldStatus} and locked. Add a new revision (with a reason) to change it.")
                    ->send();

                return;
            }
            // Only the status changes; nothing else on the approved record.
            CdeDocument::withoutLockGuard(fn () => $doc->forceFill(['status' => $newStatus])->saveQuietly());
        } else {
            $doc->status = $newStatus;
            $doc->save();
        }

        CdeActivityLog::record(
            $doc,
            'status_changed',
            "Status updated from '{$oldStatus}' to '{$newStatus}'",
            ['from' => $oldStatus, 'to' => $newStatus]
        );

        // Distribution rules can send documents out when they reach a status.
        $sent = app(\App\Services\Collaboration\DistributionService::class)->onDocumentStatus($doc, $newStatus, auth()->user());

        Notification::make()
            ->title('Status updated')
            ->body("{$doc->document_number} status set to {$newStatus}"
                .($sent->isNotEmpty() ? ' · sent to '.$sent->pluck('to_organization')->join(', ') : ''))
            ->success()
            ->send();
    }

    /** Parties on the project; with $ruled, only the ids the rule for $purpose sends to. */
    public function distributionParties(?string $purpose, bool $ruled = false): array
    {
        $service = app(\App\Services\Collaboration\DistributionService::class);
        if ($ruled) {
            return $purpose ? $service->recipients($this->record, $purpose, auth()->user())->pluck('id')->map(fn ($id) => (string) $id)->all() : [];
        }
        $labels = app(\App\Services\ProjectStandards::class)->roleOptions($this->record);

        return \App\Models\ProjectParty::where('cde_project_id', $this->record->id)->where('role', '!=', 'auditor')->orderBy('name')->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->name.' ('.($labels[$p->role] ?? $p->role).')'])->all();
    }

    public function acknowledgeTransmittal(int $transmittalId): void
    {
        $t = Transmittal::where('cde_project_id', $this->record->id)->findOrFail($transmittalId);
        try {
            app(\App\Services\Collaboration\DistributionService::class)->acknowledge($t, auth()->user());
            Notification::make()->title("{$t->transmittal_number} acknowledged")->success()->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();
        }
    }

    /** Transmittals the signed-in person's party can acknowledge (ids). */
    public function acknowledgeableIds(): array
    {
        $parties = app(\App\Services\HandOff\HandOffTracker::class)->partyIdsFor($this->record, auth()->user());

        return $parties ? Transmittal::where('cde_project_id', $this->record->id)->where('status', 'sent')
            ->whereIn('project_party_id', $parties)->pluck('id')->all() : [];
    }

    /** A new revision label without a new file. */
    public function addDocumentRevision(int $docId, string $newRevision, ?string $changeDescription = null): void
    {
        $this->saveRevision($docId, $newRevision, $changeDescription);
    }

    public function uploadVersionAction(): Action
    {
        $document = fn (array $arguments) => $this->projectDocumentQuery()->find((int) ($arguments['doc'] ?? 0));

        return Action::make('uploadVersion')
            ->modalHeading(fn (array $arguments) => 'New version of '.$document($arguments)?->document_number)
            ->modalDescription(fn (array $arguments) => $document($arguments)?->isLocked()
                ? 'This document is approved. The new version has to be reviewed and approved again; the approved version is kept.'
                : 'The present file is kept under Versions.'.($document($arguments)?->status === 'under_review' ? ' The review going on stops, and starts again when you submit the new version.' : ''))
            ->modalSubmitActionLabel('Save new version')
            ->visible(fn () => $this->canOnProject('upload_document'))
            ->schema(fn (array $arguments) => [
                Forms\Components\FileUpload::make('file')->disk(DocumentStorage::DISK)->directory(StoragePath::documents($this->record))
                    ->maxSize(102400)->required(),
                Forms\Components\TextInput::make('revision')->required()->maxLength(20)
                    ->default($this->nextRevision((string) $document($arguments)?->revision))
                    ->notIn(array_filter([$document($arguments)?->revision]))
                    ->validationMessages(['not_in' => 'The present version already has this revision.']),
                Forms\Components\Textarea::make('notes')->label('What changed?')->required()->rows(2)->maxLength(1000),
            ])
            ->action(function (array $data, array $arguments): void {
                $this->saveRevision((int) ($arguments['doc'] ?? 0), $data['revision'], $data['notes'], $this->justUploaded($data['file']));
            });
    }

    // ─── Review: submit, approve, return ─────────────────────────

    private function reviewAction(string $name, \Closure $do): Action
    {
        $document = fn (array $arguments) => $this->projectDocumentQuery()->find((int) ($arguments['doc'] ?? 0));

        return Action::make($name)
            ->modalHeading(fn (array $arguments) => $document($arguments)?->document_number)
            ->action(function (array $data, array $arguments) use ($document, $do): void {
                // The process itself checks who may do this, at the moment it is done.
                $doc = $document($arguments);
                $doc && $do($doc, $data);
            });
    }

    public function submitReviewAction(): Action
    {
        return $this->reviewAction('submitReview', fn ($doc, $data) => ReviewActions::submit($doc, $data['note'] ?? null))
            ->modalDescription(function (array $arguments): string {
                $doc = $this->projectDocumentQuery()->find((int) ($arguments['doc'] ?? 0));
                $workflow = $doc ? app(\App\Services\Documents\DocumentReview::class)->workflowFor($doc) : null;

                return $workflow ? "{$workflow->name}: ".$workflow->steps->pluck('name')->join(' → ').'.' : 'One approval by a document reviewer on this project.';
            })
            ->schema([Forms\Components\Textarea::make('note')->label('Note for the reviewer (optional)')->rows(2)->maxLength(1000)])
            ->modalSubmitActionLabel('Submit for review');
    }

    public function approveReviewAction(): Action
    {
        return $this->reviewAction('approveReview', fn ($doc, $data) => ReviewActions::approve($doc, $data['note'] ?? null))
            ->schema([Forms\Components\Textarea::make('note')->label('Note (optional)')->rows(2)->maxLength(2000)])
            ->modalSubmitActionLabel('Approve');
    }

    public function returnReviewAction(): Action
    {
        return $this->reviewAction('returnReview', fn ($doc, $data) => ReviewActions::sendBack($doc, $data['reason']))
            ->schema([Forms\Components\Textarea::make('reason')->label('What has to change?')->required()->rows(3)->maxLength(2000)])
            ->color('danger')->modalSubmitActionLabel('Return for changes');
    }

    public function withdrawReview(int $docId): void
    {
        $doc = $this->projectDocumentQuery()->find($docId);
        $doc && ReviewActions::withdraw($doc);
    }

    private function nextRevision(string $revision): string
    {
        return match (true) {
            (bool) preg_match('/^(.*?)(\d+)$/', $revision, $m) => $m[1].str_pad((string) ((int) $m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT),
            (bool) preg_match('/^[A-Y]$/', $revision) => chr(ord($revision) + 1),
            default => 'P01',
        };
    }

    /** A form can be sent with the path of any stored file; accept only a new one in this project's folder. */
    private function justUploaded(string $path): string
    {
        abort_unless(DocumentStorage::guard($path) === $path && str_starts_with($path, rtrim(StoragePath::documents($this->record), '/').'/')
            && ! CdeDocument::withoutGlobalScopes()->where('file_path', $path)->exists()
            && ! CdeDocumentVersion::withoutGlobalScopes()->where('file_path', $path)->exists(), 422, 'Please choose the file again.');

        return $path;
    }

    private function nextDocumentNumber(): string
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $this->record->code ?: 'PRJ'));

        return \App\Support\RecordNumber::next(CdeDocument::class, 'document_number', "{$code}-GEN-DOC-", (int) $this->record->company_id, $this->record->id, 3);
    }

    /** $file is a path this page has just stored; never take it from the browser. */
    private function saveRevision(int $docId, string $newRevision, ?string $changeDescription = null, ?string $file = null): void
    {
        if ($this->denied('upload_document')) {
            return;
        }

        $doc = CdeDocument::where('cde_project_id', $this->record->id)->findOrFail($docId);
        $oldRevision = $doc->revision;

        // Check everything before writing anything.
        // Older records may be approved (also as S4, S6 or S7) without having been locked.
        $locked = $doc->isLocked() || in_array(CdeDocument::normalizeStatus($doc->status), ['approved', 'published', 'archived'], true);
        if ($locked) {
            if (! $this->canChangeLocked()) {
                return;
            }
            if (trim((string) $changeDescription) === '') {
                Notification::make()->warning()->title('Reason required')
                    ->body('Describe what changed — approved documents need a reason for each new revision.')->send();

                return;
            }
        }

        CdeDocumentVersion::create([
            'cde_document_id' => $doc->id,
            'version_number' => $oldRevision ?: 'P01.01',
            'file_path' => $doc->file_path ?: 'documents/'.($doc->document_number ?: 'DOC').'.'.($doc->file_type ?: 'pdf'),
            'file_type' => $doc->file_type ?: 'pdf',
            'file_size' => $doc->file_size ?: 0,
            'change_description' => $changeDescription ?: "Archived on promotion to revision {$newRevision}",
            'uploaded_by' => $doc->uploaded_by ?? auth()->id(),
        ]);

        if ($locked) {
            // Formal revision: snapshots the approved state, unlocks and returns it for review.
            $doc->revise($changeDescription);
            // The old approval stays with the snapshot; this version needs its own.
            $doc->approved_at = $doc->approved_by = null;
        }

        if (CdeDocument::normalizeStatus($doc->status) === 'under_review') {
            // Nobody should approve something other than what was submitted.
            app(\App\Services\Documents\DocumentReview::class)->cancel($doc, auth()->user(), "Replaced by revision {$newRevision}");
            $doc->status = 'draft';
        }

        if ($file) {
            $doc->file_path = $file;
            $doc->file_size = DocumentStorage::size($file) ?? 0;
            $doc->file_type = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            // May not approve it either. Only with a new file: a new number alone does not make it someone else's work.
            $doc->revised_by = auth()->id();
        }

        $doc->revision = $newRevision;
        if ($changeDescription) {
            $doc->version_notes = $changeDescription;
        }
        $doc->save();

        CdeActivityLog::record(
            $doc,
            'updated',
            "Revision changed from '{$oldRevision}' to '{$newRevision}'"
        );

        Notification::make()
            ->title('New revision registered')
            ->body("{$doc->document_number} updated to Rev {$newRevision}. Submit it for review when it is ready.")
            ->success()
            ->send();
    }

    public function getActiveFilterCount(): int
    {
        $count = 0;
        if (! empty($this->filterDiscipline)) {
            $count++;
        }
        if (! empty($this->filterStatus)) {
            $count++;
        }
        if (! empty($this->filterFileType)) {
            $count++;
        }
        if (! empty(trim($this->searchDoc))) {
            $count++;
        }

        return $count;
    }

    public function clearAllFilters(): void
    {
        $this->filterDiscipline = '';
        $this->filterStatus = '';
        $this->filterFileType = '';
        $this->searchDoc = '';
        $this->currentPage = 1;
    }

    public function postComment(): void
    {
        if ($this->isReadOnly() && $this->denied()) {
            return;
        }

        if (! $this->selectedDocId || empty(trim($this->newCommentText))) {
            return;
        }

        // Never comment on documents outside THIS project.
        if (! $this->documentBelongsToProject((int) $this->selectedDocId)) {
            Notification::make()->title('Document not found')->danger()->send();

            return;
        }

        CdeDocumentComment::create([
            'cde_document_id' => $this->selectedDocId,
            'user_id' => auth()->id() ?? User::memberOf($this->record->company_id)->value('id') ?? 1,
            'comment' => trim($this->newCommentText),
            'is_resolved' => false,
        ]);

        $this->newCommentText = '';
        Notification::make()->title('Comment added')->success()->send();
    }

    public function toggleCommentResolved(int $commentId): void
    {
        if ($this->isReadOnly() && $this->denied()) {
            return;
        }

        $comment = $this->projectCommentQuery()->find($commentId);

        if ($comment) {
            $comment->update(['is_resolved' => ! $comment->is_resolved]);
            Notification::make()->title($comment->is_resolved ? 'Comment marked as resolved' : 'Comment reopened')->success()->send();
        }
    }

    public function openNewFolderModal(?int $parentId = null): void
    {
        $this->newFolderParentId = $parentId ?? $this->currentFolderId;
        $this->newFolderName = '';
        $this->newFolderDescription = '';
        $this->showNewFolderModal = true;
    }

    public function submitNewFolder(): void
    {
        if ($this->denied('upload_document')) {
            return;
        }

        if (empty(trim($this->newFolderName))) {
            Notification::make()->title('Folder name is required')->danger()->send();

            return;
        }

        $folder = CdeFolder::create([
            'company_id' => $this->record->company_id,
            'cde_project_id' => $this->record->id,
            'parent_id' => $this->newFolderParentId,
            'name' => trim($this->newFolderName),
            'description' => trim($this->newFolderDescription) ?: null,
            'created_by' => auth()->id(),
        ]);

        if (! empty(trim($this->newFolderDescription))) {
            CdeDocumentComment::create([
                'cde_folder_id' => $folder->id,
                'user_id' => auth()->id() ?? User::memberOf($this->record->company_id)->value('id') ?? 1,
                'comment' => trim($this->newFolderDescription),
                'is_resolved' => false,
            ]);
        }

        if ($this->newFolderParentId && ! in_array($this->newFolderParentId, $this->expandedFolderIds, true)) {
            $this->expandedFolderIds[] = $this->newFolderParentId;
        }

        $this->showNewFolderModal = false;
        $this->newFolderName = '';
        $this->newFolderDescription = '';
        $this->currentFolderId = $folder->id;
        $this->updateFolderPath();
        Notification::make()->title('Folder created successfully')->success()->send();
    }

    public function openRenameFolderModal(int $folderId): void
    {
        $folder = $this->projectFolderQuery()->findOrFail($folderId);
        $this->renameFolderId = $folder->id;
        $this->renameFolderName = $folder->name;
        $this->renameFolderDescription = $folder->description ?? '';
        $this->showRenameFolderModal = true;
    }

    public function submitRenameFolder(): void
    {
        if ($this->denied('upload_document')) {
            return;
        }

        if (! $this->renameFolderId || empty(trim($this->renameFolderName))) {
            return;
        }

        $folder = $this->projectFolderQuery()->findOrFail($this->renameFolderId);
        $folder->update([
            'name' => trim($this->renameFolderName),
            'description' => trim($this->renameFolderDescription) ?: null,
        ]);
        $this->showRenameFolderModal = false;
        $this->updateFolderPath();
        Notification::make()->title('Folder updated successfully')->success()->send();
    }

    public function postFolderComment(): void
    {
        if ($this->isReadOnly() && $this->denied()) {
            return;
        }

        if (! $this->currentFolderId || empty(trim($this->newFolderCommentText))) {
            return;
        }

        // Never attach comments to folders outside THIS project.
        if (! $this->folderBelongsToProject((int) $this->currentFolderId)) {
            Notification::make()->title('Folder not found')->danger()->send();

            return;
        }

        CdeDocumentComment::create([
            'cde_folder_id' => $this->currentFolderId,
            'user_id' => auth()->id() ?? User::memberOf($this->record->company_id)->value('id') ?? 1,
            'comment' => trim($this->newFolderCommentText),
            'is_resolved' => false,
        ]);

        $folder = $this->projectFolderQuery()->find($this->currentFolderId);

        if ($folder && empty($folder->description)) {
            $folder->update(['description' => trim($this->newFolderCommentText)]);
        }

        $this->newFolderCommentText = '';
        Notification::make()->title('Folder comment added')->success()->send();
    }

    public function postProjectComment(): void
    {
        if ($this->isReadOnly() && $this->denied()) {
            return;
        }

        if (empty(trim($this->newCommentText))) {
            Notification::make()->title('Please enter a comment')->warning()->send();

            return;
        }

        // Validate the optional target document lives in THIS project.
        if ($this->commentTargetDocId && ! $this->documentBelongsToProject((int) $this->commentTargetDocId)) {
            Notification::make()->title('Document not found')->danger()->send();

            return;
        }

        // Validate the folder target lives in THIS project.
        if (! $this->commentTargetDocId && $this->currentFolderId && ! $this->folderBelongsToProject((int) $this->currentFolderId)) {
            Notification::make()->title('Folder not found')->danger()->send();

            return;
        }

        CdeDocumentComment::create([
            'cde_document_id' => $this->commentTargetDocId ?: null,
            'cde_folder_id' => $this->commentTargetDocId ? null : $this->currentFolderId,
            'user_id' => auth()->id() ?? User::memberOf($this->record->company_id)->value('id') ?? 1,
            'comment' => trim($this->newCommentText),
            'is_resolved' => false,
        ]);

        $this->newCommentText = '';
        $this->showNewCommentBox = false;
        Notification::make()->title('Comment posted successfully')->success()->send();
    }

    public function replyToComment(int $parentId): void
    {
        if ($this->isReadOnly() && $this->denied()) {
            return;
        }

        if (empty(trim($this->replyCommentText))) {
            Notification::make()->title('Please enter a reply')->warning()->send();

            return;
        }

        $parent = $this->projectCommentQuery()->findOrFail($parentId);

        CdeDocumentComment::create([
            'cde_document_id' => $parent->cde_document_id,
            'cde_folder_id' => $parent->cde_folder_id,
            'parent_id' => $parent->id,
            'user_id' => auth()->id() ?? User::memberOf($this->record->company_id)->value('id') ?? 1,
            'comment' => trim($this->replyCommentText),
            'is_resolved' => false,
        ]);

        $this->replyCommentText = '';
        $this->replyToCommentId = null;
        Notification::make()->title('Reply posted')->success()->send();
    }

    public function deleteComment(int $commentId): void
    {
        if ($this->isReadOnly() && $this->denied()) {
            return;
        }

        $comment = $this->projectCommentQuery()->findOrFail($commentId);
        $user = auth()->user();
        if ((int) $comment->user_id !== (int) $user->id && ! $user->isSuperAdmin() && ! $user->canManageCompany() && (int) $this->record->manager_id !== (int) $user->id) {
            Notification::make()->title('You can only delete your own comments')->danger()->send();

            return;
        }
        $comment->delete();
        Notification::make()->title('Comment deleted')->success()->send();
    }

    public function deleteFolder(int $folderId): void
    {
        if ($this->denied('upload_document')) {
            return;
        }

        $folder = $this->projectFolderQuery()->findOrFail($folderId);

        if (! $folder->canBeModifiedBy()) {
            Notification::make()->title('You do not have permission to delete this folder.')->danger()->send();

            return;
        }

        if ($folder->documents()->withoutGlobalScope('visibility')->exists() || $folder->children()->exists()) {
            Notification::make()->title('Cannot delete folder')
                ->body('This folder contains documents or subfolders. Please move or delete them first.')
                ->danger()
                ->send();

            return;
        }

        $parentId = $folder->parent_id;
        $folder->delete();

        if ($this->currentFolderId === $folderId) {
            $this->currentFolderId = $parentId;
            $this->updateFolderPath();
        }

        Notification::make()->title('Folder deleted')->success()->send();
    }

    public function initializeFolderTemplate(string $template = 'infrastructure', bool $seedDocs = true): void
    {
        if ($this->denied('upload_document')) {
            return;
        }

        $folder = CdeFolderTemplateService::initialize($this->record, $template, $seedDocs);

        if ($folder) {
            $this->currentFolderId = $folder->id;
        }

        $this->updateFolderPath();
        $this->expandAncestorsOfCurrentFolder();
        Notification::make()->title('Project directory template initialized successfully')->success()->send();
    }

    // ── Batch Operations ──────────────────────────────────────────────
    public function batchDownload()
    {
        $docIds = $this->selectedDocIds;

        if (empty($docIds)) {
            // If none selected, take all in current folder
            $docIds = $this->getDocuments()->pluck('id')->toArray();
        }

        if (empty($docIds)) {
            Notification::make()->title('No documents available to download')->warning()->send();

            return;
        }

        $docs = CdeDocument::whereIn('id', $docIds)
            ->where('cde_project_id', $this->record->id)
            ->get();

        if ($docs->isEmpty()) {
            Notification::make()->title('Documents not found')->danger()->send();

            return;
        }

        if ($docs->count() === 1) {
            return $this->downloadDocument($docs->first()->id);
        }

        $zipFileName = 'Infrahub_CDE_'.($this->record->code ?: 'Project').'_'.now()->format('Ymd_His').'.zip';
        $tempDir = storage_path('app/temp');
        if (! file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $tempZipPath = $tempDir.'/'.$zipFileName;

        $zip = new ZipArchive;
        if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            Notification::make()->title('Could not create ZIP package')->danger()->send();

            return;
        }

        foreach ($docs as $doc) {
            $entryName = ($doc->document_number ?: 'DOC').'.'.($doc->file_type ?: 'bin');
            $entryName = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $entryName);

            // Stream the file directly from disk into the archive —
            // ZipArchive::addFile defers reading until close(), so peak
            // memory stays flat even for large batches (the previous
            // implementation loaded every file into memory first).
            $absolutePath = DocumentStorage::absolutePath($doc->file_path);

            if ($absolutePath !== null) {
                $zip->addFile($absolutePath, $entryName);
            } else {
                // Remote-backed disk (or missing file): fall back to a
                // metadata manifest entry instead of failing the package.
                $manifest = "=== INFRAHUB CDE DOCUMENT REPOSITORY MANIFEST ===\n".
                    "Document Reference: {$doc->document_number}\n".
                    "Title: {$doc->title}\n".
                    "Revision: {$doc->revision}\n".
                    "Status / Suitability: {$doc->status}\n".
                    "Discipline: {$doc->discipline}\n".
                    "Created: {$doc->created_at}\n";
                $zip->addFromString(pathinfo($entryName, PATHINFO_FILENAME).'_manifest.txt', $manifest);
            }
        }

        $zip->close();

        return response()->download($tempZipPath, $zipFileName)->deleteFileAfterSend(true);
    }

    public function batchDelete(): void
    {
        if (! GovernanceUiHelper::canOnProject($this->record, 'upload_document')) {
            Notification::make()->title('You do not have permission to delete documents on this project')->danger()->send();

            return;
        }

        if (empty($this->selectedDocIds)) {
            return;
        }

        $user = auth()->user();
        $anyone = $user->isSuperAdmin() || $user->canManageCompany() || (int) $this->record->manager_id === (int) $user->id;
        $deleted = $locked = $notOwn = 0;

        // One by one, so the lock guard and the activity log run for each document.
        foreach (CdeDocument::whereIn('id', $this->selectedDocIds)->where('cde_project_id', $this->record->id)->get() as $doc) {
            if ($doc->isLocked()) {
                $locked++;
            } elseif (! $anyone && (int) $doc->uploaded_by !== (int) $user->id) {
                $notOwn++;
            } else {
                $doc->delete();
                $deleted++;
            }
        }

        $this->selectedDocIds = [];
        $this->selectAll = false;

        $skipped = array_filter([
            $locked ? "{$locked} approved and locked" : null,
            $notOwn ? "{$notOwn} uploaded by someone else" : null,
        ]);
        $notice = Notification::make()->title($deleted === 1 ? '1 document deleted' : "{$deleted} documents deleted");
        $skipped ? $notice->body('Skipped: '.implode(', ', $skipped).'.')->warning() : $notice->success();
        $notice->send();
    }

    public function batchFlag(): void
    {
        if (! GovernanceUiHelper::canOnProject($this->record, 'upload_document')) {
            Notification::make()->title('You do not have permission to modify documents on this project')->danger()->send();

            return;
        }

        if (empty($this->selectedDocIds)) {
            return;
        }

        $docs = CdeDocument::whereIn('id', $this->selectedDocIds)->where('cde_project_id', $this->record->id)->get();
        foreach ($docs as $d) {
            $d->update(['is_flagged' => ! $d->is_flagged]);
        }
        Notification::make()->title('Updated flag status for selected documents')->success()->send();
    }

    // ── Data Providers for View ───────────────────────────────────────
    /**
     * Quick-filter counters. Runs as TWO queries total (documents +
     * unread comments) instead of the previous five separate COUNTs,
     * and shares the filter rules with filteredDocumentsQuery().
     */
    public function getQuickFilterCounts(): array
    {
        $today = now()->toDateString();

        $stats = CdeDocument::where('cde_project_id', $this->record->id)
            ->selectRaw(
                'COUNT(*) AS c_all, '.
                'SUM(CASE WHEN status IN (\'wip\', \'draft\', \'under_review\', \'revision\', \'S0\', \'S1\', \'S2\', \'S3\') THEN 1 ELSE 0 END) AS c_incomplete, '.
                'SUM(CASE WHEN due_date < ? AND status NOT IN (\'approved\', \'published\', \'archived\', \'S4\', \'S7\') THEN 1 ELSE 0 END) AS c_overdue, '.
                'SUM(CASE WHEN due_date = ? THEN 1 ELSE 0 END) AS c_due_today',
                [$today, $today],
            )
            ->first();

        $unreadComments = CdeDocumentComment::where(function ($q) {
            $q->whereHas('document', fn ($d) => $d->where('cde_project_id', $this->record->id))
                ->orWhereHas('folder', fn ($f) => $f->where('cde_project_id', $this->record->id));
        })->where('is_resolved', false)->count();

        $clip = fn ($value) => $value > 99 ? '99+' : (string) (int) $value;

        return [
            'all' => $clip($stats->c_all ?? 0),
            'incomplete' => $clip($stats->c_incomplete ?? 0),
            'overdue' => $clip($stats->c_overdue ?? 0),
            'due_today' => $clip($stats->c_due_today ?? 0),
            'unread_comments' => $clip($unreadComments),
        ];
    }

    public function getFolderTree()
    {
        $query = CdeFolder::where('cde_project_id', $this->record->id)
            ->withCount('documents')
            ->orderBy('sort_order')
            ->orderBy('name');

        if (! empty($this->folderSearch)) {
            $s = '%'.trim($this->folderSearch).'%';

            return $query->where('name', 'like', $s)->get();
        }

        // Load all project folders with document counts in one query and assemble the tree in memory.
        $allFolders = $query->get();
        $byParent = $allFolders->groupBy(fn (CdeFolder $f) => $f->parent_id ?? 0);

        foreach ($allFolders as $folder) {
            $folder->setRelation('children', $byParent->get($folder->id, new \Illuminate\Database\Eloquent\Collection));
        }

        return $byParent->get(0, new \Illuminate\Database\Eloquent\Collection);
    }

    /** @var CdeFolder|null|false Memoized current folder + comments (blade calls this twice per render). */
    protected CdeFolder|null|false $cachedCurrentFolder = false;

    public function getCurrentFolder(): ?CdeFolder
    {
        // Memoized per Livewire request — the blade asks for this twice.
        if ($this->cachedCurrentFolder !== false) {
            return $this->cachedCurrentFolder;
        }

        if ($this->currentFolderId === null) {
            return $this->cachedCurrentFolder = null;
        }

        // Always resolve the folder THROUGH this project so a foreign
        // folder id can never leak cross-project or cross-company data.
        return $this->cachedCurrentFolder = CdeFolder::with('comments.user')
            ->where('cde_project_id', $this->record->id)
            ->find($this->currentFolderId);
    }

    public function getDocuments()
    {
        return $this->filteredDocumentsQuery()
            ->with(['uploadedBy', 'folder', 'comments', 'openReview'])
            ->paginate($this->perPage, ['*'], 'page', $this->currentPage);
    }

    /** Where the searched words are inside the files on this page of the list. */
    public function searchMatches($docs): array
    {
        return trim($this->searchDoc) === '' ? [] : DocumentSearch::best($docs->pluck('id')->all(), $this->searchDoc, $docs->count(), 160);
    }

    /** Text status and AI summary of the open document. */
    public function documentIndex(): ?CdeDocumentIndex
    {
        return $this->selectedDocId && $this->documentBelongsToProject($this->selectedDocId)
            ? CdeDocumentIndex::withoutGlobalScopes()->where('cde_document_id', $this->selectedDocId)->first() : null;
    }

    public function aiReadsDocuments(): bool
    {
        return (bool) auth()->user()->company?->ai_reads_documents;
    }

    public function summariseDocument(): void
    {
        if ($document = $this->projectDocumentQuery()->find($this->selectedDocId)) {
            try {
                app(DocumentInsight::class)->make(auth()->user(), $document);
            } catch (AiUnavailable $e) {
                Notification::make()->warning()->title('No summary')->body($e->getMessage())->send();
            }
        }
    }

    public function askDocument(): void
    {
        $document = $this->projectDocumentQuery()->find($this->selectedDocId);
        $question = trim(mb_substr($this->documentQuestion, 0, 2000));
        if (! $document || $question === '') {
            return;
        }
        try {
            $this->documentAnswer = app(ProjectAssistant::class)->ask(auth()->user(), $question, [], $this->record, $document)['text'];
        } catch (AiUnavailable $e) {
            $this->documentAnswer = $e->getMessage();
        }
    }

    /**
     * Query builder carrying all active filters + sorting, without eager
     * loads or pagination. Reused by getDocuments(), the batch selection
     * toggles and the quick-filter counters so filter logic lives in ONE place.
     */
    protected function filteredDocumentsQuery()
    {
        $query = CdeDocument::where('cde_project_id', $this->record->id);

        // Folder filter; a search looks in the whole project
        if ($this->currentFolderId !== null && trim($this->searchDoc) === '') {
            $query->where('cde_folder_id', $this->currentFolderId);
        }

        // Quick filter
        if ($this->quickFilter === 'incomplete') {
            $query->whereIn('status', ['wip', 'draft', 'under_review', 'revision', 'S0', 'S1', 'S2', 'S3']);
        } elseif ($this->quickFilter === 'overdue') {
            $query->where('due_date', '<', now()->toDateString())
                ->whereNotIn('status', ['approved', 'published', 'archived', 'S4', 'S7']);
        } elseif ($this->quickFilter === 'due_today') {
            $query->where('due_date', now()->toDateString());
        } elseif ($this->quickFilter === 'unread_comments') {
            $query->whereHas('comments', fn ($q) => $q->where('is_resolved', false));
        }

        // Search text
        if (! empty($this->searchDoc)) {
            $s = '%'.trim($this->searchDoc).'%';
            $query->where(function ($q) use ($s) {
                $q->where('document_number', 'like', $s)
                    ->orWhere('title', 'like', $s)
                    ->orWhere('description', 'like', $s)
                    ->orWhereIn('id', DocumentSearch::documentsWithAll($this->searchDoc, $this->record->id));
            });
        }

        // Dropdown Filters
        if (! empty($this->filterDiscipline)) {
            $query->where('discipline', $this->filterDiscipline);
        }
        if (! empty($this->filterStatus)) {
            $normalized = CdeDocument::normalizeStatus($this->filterStatus);
            $query->whereIn('status', array_unique([$this->filterStatus, $normalized]));
        }
        if (! empty($this->filterFileType)) {
            $query->where('file_type', $this->filterFileType);
        }

        // Sorting
        if ($this->sortBy === 'doc_ref') {
            $query->orderBy('document_number', $this->sortDirection);
        } elseif ($this->sortBy === 'date') {
            $query->orderBy('created_at', $this->sortDirection);
        } elseif ($this->sortBy === 'title') {
            $query->orderBy('title', $this->sortDirection);
        } elseif ($this->sortBy === 'flag') {
            $query->orderBy('is_flagged', $this->sortDirection)->orderBy('created_at', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    public function getSelectedDocument(): ?CdeDocument
    {
        if (! $this->selectedDocId) {
            return null;
        }

        // Resolve the drawer document THROUGH this project — never a
        // global find() (which leaked cross-tenant documents into the
        // drawer when a forged document id was passed).
        return CdeDocument::with(['uploadedBy', 'folder', 'versions.uploader', 'comments.user'])
            ->where('cde_project_id', $this->record->id)
            ->find($this->selectedDocId);
    }

    public function getAllProjectComments()
    {
        $query = CdeDocumentComment::where(function ($q) {
            $q->whereHas('document', fn ($d) => $d->where('cde_project_id', $this->record->id))
                ->orWhereHas('folder', fn ($f) => $f->where('cde_project_id', $this->record->id));
        })
            ->whereNull('parent_id')
            ->with(['document:id,document_number,title,cde_folder_id', 'folder:id,name', 'user:id,name', 'replies.user:id,name'])
            ->orderBy('created_at', 'desc');

        if ($this->commentFilterStatus === 'open') {
            $query->where('is_resolved', false);
        } elseif ($this->commentFilterStatus === 'resolved') {
            $query->where('is_resolved', true);
        }

        if (! empty($this->commentSearch)) {
            $s = '%'.trim($this->commentSearch).'%';
            $query->where(function ($q) use ($s) {
                $q->where('comment', 'like', $s)
                    ->orWhereHas('document', fn ($d) => $d->where('document_number', 'like', $s)->orWhere('title', 'like', $s))
                    ->orWhereHas('folder', fn ($f) => $f->where('name', 'like', $s));
            });
        }

        // One extra row tells the view whether there are more to show.
        $rows = $query->limit($this->commentLimit + 1)->get();
        $this->hasMoreComments = $rows->count() > $this->commentLimit;

        return $rows->take($this->commentLimit)->values();
    }

    public bool $hasMoreComments = false;

    public bool $hasMoreTransmittals = false;

    public function showMoreComments(): void
    {
        $this->commentLimit = min($this->commentLimit + 50, 1000);
    }

    public function showMoreTransmittals(): void
    {
        $this->transmittalLimit = min($this->transmittalLimit + 50, 1000);
    }

    public function getTransmittalCount(): int
    {
        return Transmittal::where('cde_project_id', $this->record->id)->count();
    }

    // ── File Downloads & Shares ───────────────────────────────────────
    public function downloadDocument(int $docId)
    {
        // SECURITY: resolve the document THROUGH this project, never a
        // global find() — a forged document id from another project or
        // company must never be downloadable from this page.
        $doc = $this->projectDocumentQuery()->find($docId);

        if (! $doc) {
            Notification::make()->title('Document not found')->danger()->send();

            return;
        }

        // Memory-safe streaming from the private documents disk, with a
        // transparent fallback to the legacy public disk for historic files.
        if ($doc->file_path && DocumentStorage::exists($doc->file_path)) {
            return DocumentStorage::streamDownload(
                $doc->file_path,
                ($doc->document_number ?: 'DOC').'.'.($doc->file_type ?: 'bin'),
            );
        }

        Notification::make()->warning()->title('No file here')
            ->body("{$doc->document_number} has no file yet. Open it and choose \"New version\" to add one.")->send();
    }

    public function openShareModal(int $docId): void
    {
        // Never share a document that does not belong to THIS project.
        if (! $this->documentBelongsToProject($docId)) {
            Notification::make()->title('Document not found')->danger()->send();

            return;
        }

        $this->sharingDocumentId = $docId;
        $this->showShareModal = true;
    }

    /**
     * Guard for share actions. $sharingDocumentId is a public Livewire
     * property (client-tamperable), so every call re-checks the document,
     * the recipient's company and the permission value.
     */
    protected function canShare(?int $docId, string $permission, ?int $userId = null): bool
    {
        if ($this->denied('upload_document')) {
            return false;
        }

        $ok = $docId
            && $this->documentBelongsToProject($docId)
            && array_key_exists($permission, DocumentShare::$permissions)
            && ($userId === null || \App\Models\User::whereKey($userId)
                ->where('company_id', $this->record->company_id)
                ->where('is_active', true)
                ->exists());

        if (! $ok) {
            Notification::make()->title('This document cannot be shared that way.')->danger()->send();
        }

        return (bool) $ok;
    }

    public function shareWithUser(int $userId, string $permission = 'download'): void
    {
        if (! $this->canShare($this->sharingDocumentId, $permission, $userId)) {
            return;
        }

        $existing = DocumentShare::where('cde_document_id', $this->sharingDocumentId)
            ->where('shared_with', $userId)->first();

        if ($existing) {
            $existing->update(['permission' => $permission, 'is_active' => true]);
            Notification::make()->title('Share permission updated.')->success()->send();
        } else {
            DocumentShare::create([
                'cde_document_id' => $this->sharingDocumentId,
                'shared_by' => auth()->id(),
                'shared_with' => $userId,
                'permission' => $permission,
                'is_active' => true,
            ]);
            Notification::make()->title('Document shared.')->success()->send();
        }
    }

    public function generateShareLink(int $docId, string $permission = 'download', int $expiryDays = 7): string
    {
        if (! $this->canShare($docId, $permission)) {
            return '';
        }

        if (! \Illuminate\Support\Facades\Route::has('documents.public-share')) {
            Notification::make()
                ->title('Public share links are not enabled')
                ->body('Use user-specific sharing to grant access to project members.')
                ->warning()
                ->send();

            return '';
        }

        $expiryDays = max(0, min($expiryDays, 365));

        $share = DocumentShare::create([
            'cde_document_id' => $docId,
            'shared_by' => auth()->id(),
            'permission' => $permission,
            'share_token' => \Illuminate\Support\Str::random(40),
            'expires_at' => $expiryDays > 0 ? now()->addDays($expiryDays) : null,
            'is_active' => true,
        ]);

        $url = route('documents.public-share', ['token' => $share->share_token]);
        Notification::make()->title('Share link generated')
            ->body($url)
            ->success()->send();

        return $url;
    }

    // ── Pipeline & Matrix methods ─────────────────────────────────────
    public function getSubfolders(): \Illuminate\Database\Eloquent\Collection
    {
        return CdeFolder::where('cde_project_id', $this->record->id)
            ->where('parent_id', $this->currentFolderId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function getStatusPipeline(): array
    {
        $c = CdeDocument::where('cde_project_id', $this->record->id)->toBase()->selectRaw("
            SUM(status IN ('wip','S0')) AS wip,
            SUM(status IN ('draft','S1','S2')) AS for_review,
            SUM(status IN ('under_review','S3')) AS under_review,
            SUM(status IN ('approved','S4','S6')) AS approved,
            SUM(status IN ('published','S7')) AS published
        ")->first();

        return [
            ['label' => 'WIP', 'count' => (int) $c->wip, 'bg' => '#f1f5f9', 'color' => '#475569'],
            ['label' => 'For Review', 'count' => (int) $c->for_review, 'bg' => '#dbeafe', 'color' => '#2563eb'],
            ['label' => 'Under Review', 'count' => (int) $c->under_review, 'bg' => '#fef3c7', 'color' => '#d97706'],
            ['label' => 'Approved', 'count' => (int) $c->approved, 'bg' => '#dcfce7', 'color' => '#16a34a'],
            ['label' => 'Published', 'count' => (int) $c->published, 'bg' => '#f3e8ff', 'color' => '#7c3aed'],
        ];
    }

    public function getStats(): array
    {
        $p = $this->record;
        $docAgg = CdeDocument::where('cde_project_id', $p->id)->toBase()
            ->selectRaw('COUNT(*) AS total, SUM(created_at >= ?) AS recent', [now()->subDays(7)])
            ->first();
        $totalDocs = (int) ($docAgg->total ?? 0);
        $recentUploads = (int) ($docAgg->recent ?? 0);
        $totalFolders = $p->folders()->count();
        $transmittalCount = Transmittal::where('cde_project_id', $p->id)->count();
        $rfiAgg = Rfi::where('cde_project_id', $p->id)->toBase()
            ->selectRaw("COUNT(*) AS total, SUM(status NOT IN ('closed', 'void')) AS open_count")
            ->first();
        $openRfis = (int) ($rfiAgg->open_count ?? 0);
        $totalRfis = (int) ($rfiAgg->total ?? 0);

        return [
            ['label' => 'Documents', 'value' => $totalDocs, 'sub' => $recentUploads.' this week', 'sub_type' => 'info', 'primary' => true],
            ['label' => 'Folders', 'value' => $totalFolders, 'sub' => 'Organized'],
            ['label' => 'Transmittals', 'value' => $transmittalCount, 'sub' => 'File packages', 'sub_type' => 'info'],
            ['label' => 'Open RFIs', 'value' => $openRfis, 'sub' => $totalRfis.' total', 'sub_type' => $openRfis > 0 ? 'warning' : 'success'],
        ];
    }

    public function getSubmissionMatrix(): array
    {
        // Counts per discipline and status straight from the database, not every document in memory.
        $counts = CdeDocument::where('cde_project_id', $this->record->id)->toBase()
            ->selectRaw("COALESCE(NULLIF(discipline, ''), 'General') AS d, status, COUNT(*) AS n")
            ->groupBy('d', 'status')->get();

        $levels = [
            'S0' => ['label' => 'S0 WIP', 'color' => '#94a3b8'],
            'S1' => ['label' => 'S1 Coord', 'color' => '#3b82f6'],
            'S2' => ['label' => 'S2 Info', 'color' => '#0284c7'],
            'S3' => ['label' => 'S3 Review', 'color' => '#d97706'],
            'S4' => ['label' => 'S4 Appr', 'color' => '#16a34a'],
            'S7' => ['label' => 'S7 Handover', 'color' => '#7c3aed'],
        ];

        $matrix = [];
        foreach ($counts->groupBy('d') as $discipline => $rows) {
            $byStatus = $rows->pluck('n', 'status');
            $row = ['discipline' => ucfirst($discipline), 'total' => (int) $rows->sum('n')];
            foreach (array_keys($levels) as $status) {
                $row[$status] = (int) ($byStatus[$status] ?? 0);
            }
            $completed = $row['S4'] + $row['S7'];
            $row['completion_pct'] = $row['total'] > 0 ? round(($completed / $row['total']) * 100) : 0;
            $matrix[] = $row;
        }

        $total = (int) $counts->sum('n');
        $levelTotals = [];
        foreach (array_keys($levels) as $status) {
            $levelTotals[$status] = (int) $counts->where('status', $status)->sum('n');
        }

        return [
            'levels' => $levels,
            'matrix' => $matrix,
            'totals' => $levelTotals,
            'total_docs' => $total,
            'overall_completion' => $total > 0 ? round(((($levelTotals['S4'] ?? 0) + ($levelTotals['S7'] ?? 0)) / $total) * 100) : 0,
        ];
    }

    public function getDocumentHealth(): array
    {
        $c = CdeDocument::where('cde_project_id', $this->record->id)->toBase()->selectRaw("
            SUM(status NOT IN ('published','archived','approved','S4','S7') AND updated_at < ?) AS stale,
            SUM(status IN ('under_review','S3')) AS review_backlog,
            SUM(status = 'revision') AS needs_revision
        ", [now()->subDays(30)])->first();

        return [
            'stale' => (int) $c->stale,
            'review_backlog' => (int) $c->review_backlog,
            'needs_revision' => (int) $c->needs_revision,
        ];
    }

    public function getTransmittals(): \Illuminate\Database\Eloquent\Collection
    {
        // The register shows how many items each has, not the items themselves.
        $rows = Transmittal::where('cde_project_id', $this->record->id)
            ->with(['acknowledger:id,name'])
            ->withCount('items')
            ->orderByDesc('created_at')
            ->limit($this->transmittalLimit + 1)
            ->get();
        $this->hasMoreTransmittals = $rows->count() > $this->transmittalLimit;

        return $rows->take($this->transmittalLimit)->values();
    }

    public function getRfis(): \Illuminate\Database\Eloquent\Collection
    {
        return Rfi::where('cde_project_id', $this->record->id)
            ->with(['assignedTo', 'raisedBy', 'document'])
            ->orderByDesc('created_at')
            ->get();
    }

    public function getSubmissionStats(): array
    {
        $rows = DocumentSubmission::where('cde_project_id', $this->record->id)->toBase()
            ->selectRaw("stage, COUNT(*) AS total, SUM(status = 'pending') AS pending, SUM(status = 'submitted') AS submitted, SUM(status = 'approved') AS approved")
            ->groupBy('stage')
            ->get()
            ->keyBy('stage');

        $stats = [];
        foreach (DocumentSubmission::$stages as $key => $label) {
            $row = $rows->get($key);
            $stats[$key] = [
                'label' => $label,
                'total' => (int) ($row->total ?? 0),
                'pending' => (int) ($row->pending ?? 0),
                'submitted' => (int) ($row->submitted ?? 0),
                'approved' => (int) ($row->approved ?? 0),
            ];
        }

        return $stats;
    }

    public function getSubmissions()
    {
        return DocumentSubmission::where('cde_project_id', $this->record->id)
            ->with(['document', 'submitter', 'reviewer'])
            ->orderBy('stage')
            ->get();
    }

    public function addSubmission(array $data): void
    {
        if ($this->denied('upload_document')) {
            return;
        }

        DocumentSubmission::create([
            'cde_project_id' => $this->record->id,
            'company_id' => $this->record->company_id,
            'stage' => $data['stage'],
            'title' => $data['title'],
            'discipline' => $data['discipline'] ?? null,
            'description' => $data['description'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'cde_document_id' => $data['cde_document_id'] ?? null,
            'status' => 'pending',
            'created_by' => auth()->id(),
        ]);
        Notification::make()->title('Deliverable added.')->success()->send();
    }

    // ── Table implementation for Filament HasTable compatibility ──────
    public function table(Table $table): Table
    {
        return $this->guardTable($this->moduleTable($table));
    }

    private function moduleTable(Table $table): Table
    {
        return $table
            ->query(
                CdeDocument::query()
                    ->where('cde_project_id', $this->record->id)
                    ->where('cde_folder_id', $this->currentFolderId)
                    ->with(['uploadedBy', 'folder'])
            )
            ->columns([
                Tables\Columns\TextColumn::make('document_number')->label('Doc Ref')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40),
                Tables\Columns\TextColumn::make('discipline')->badge(),
                Tables\Columns\TextColumn::make('revision')->badge()->color('warning'),
                Tables\Columns\TextColumn::make('status')->badge()->label('Suitability'),
                Tables\Columns\TextColumn::make('file_type')->label('Type')->badge(),
                Tables\Columns\TextColumn::make('created_at')->dateTime('d-M-Y')->label('Date'),
            ]);
    }
}
