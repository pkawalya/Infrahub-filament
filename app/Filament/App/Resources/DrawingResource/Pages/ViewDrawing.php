<?php

namespace App\Filament\App\Resources\DrawingResource\Pages;

use App\Filament\App\Resources\DrawingResource;
use App\Models\DrawingPin;
use App\Models\Ncr;
use App\Models\Rfi;
use App\Models\SnagItem;
use App\Services\DocumentStorage;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ViewDrawing extends ViewRecord
{
    protected static string $resource = DrawingResource::class;

    public int $pinPage = 1;

    public string $pinFilterType = 'all';

    public string $pinFilterStatus = 'all';

    public ?int $selectedPinId = null;

    public bool $showPinForm = false;

    public ?float $draftX = null;

    public ?float $draftY = null;

    public string $draftPinType = 'note';

    public string $draftTitle = '';

    public string $draftNotes = '';

    public ?int $draftPinnableId = null;

    public function content(Schema $schema): Schema
    {
        if ($this->hasCombinedRelationManagerTabsWithContent()) {
            return $schema
                ->components([
                    $this->getRelationManagersContentComponent(),
                ]);
        }

        return $schema
            ->components([
                $this->hasInfolist()
                    ? $this->getInfolistContentComponent()
                    : $this->getFormContentComponent(),
                SchemaView::make('filament.app.components.drawing-pins'),
                $this->getRelationManagersContentComponent(),
            ]);
    }

    public function canManagePins(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if (! $user->isSuperAdmin() && (int) $user->company_id !== (int) $this->record->company_id) {
            return false;
        }

        return $user->can('update', $this->record);
    }

    public function startPinAt(float $x, float $y): void
    {
        abort_unless($this->canManagePins(), 403);

        $this->draftX = DrawingPin::clampPercent($x);
        $this->draftY = DrawingPin::clampPercent($y);
        $this->draftPinType = 'note';
        $this->draftTitle = '';
        $this->draftNotes = '';
        $this->draftPinnableId = null;
        $this->showPinForm = true;
        $this->resetValidation();
    }

    public function cancelPinDraft(): void
    {
        $this->showPinForm = false;
        $this->draftX = null;
        $this->draftY = null;
        $this->draftPinType = 'note';
        $this->draftTitle = '';
        $this->draftNotes = '';
        $this->draftPinnableId = null;
        $this->resetValidation();
    }

    public function updatedDraftPinType(): void
    {
        $this->draftPinnableId = null;
    }

    public function selectPin(?int $pinId): void
    {
        $this->selectedPinId = $this->selectedPinId === $pinId ? null : $pinId;
    }

    public function previousPinPage(): void
    {
        $this->pinPage = max(1, $this->pinPage - 1);
        $this->selectedPinId = null;
    }

    public function nextPinPage(): void
    {
        $this->pinPage = min(500, $this->pinPage + 1);
        $this->selectedPinId = null;
    }

    public function createPin(): void
    {
        abort_unless($this->canManagePins(), 403);

        $validated = $this->validate([
            'draftX' => ['required', 'numeric'],
            'draftY' => ['required', 'numeric'],
            'draftPinType' => ['required', 'string', Rule::in(array_keys(DrawingPin::$types))],
            'draftTitle' => ['required', 'string', 'max:255'],
            'draftNotes' => ['nullable', 'string', 'max:2000'],
            'draftPinnableId' => ['nullable', 'integer'],
        ]);

        $pinnableType = null;
        $pinnableId = null;

        if (! empty($validated['draftPinnableId']) && isset(DrawingPin::$pinnableModels[$validated['draftPinType']])) {
            $modelClass = DrawingPin::$pinnableModels[$validated['draftPinType']];
            $linked = $modelClass::query()
                ->where('company_id', $this->record->company_id)
                ->where('cde_project_id', $this->record->cde_project_id)
                ->find($validated['draftPinnableId']);

            if (! $linked) {
                $this->addError('draftPinnableId', 'The selected record does not belong to this project.');

                return;
            }

            $pinnableType = $modelClass;
            $pinnableId = $linked->getKey();
        }

        $pin = DrawingPin::create([
            'company_id' => $this->record->company_id,
            'cde_project_id' => $this->record->cde_project_id,
            'drawing_id' => $this->record->id,
            'page_number' => max(1, $this->pinPage),
            'x_percent' => DrawingPin::clampPercent((float) $validated['draftX']),
            'y_percent' => DrawingPin::clampPercent((float) $validated['draftY']),
            'pin_type' => $validated['draftPinType'],
            'pinnable_type' => $pinnableType,
            'pinnable_id' => $pinnableId,
            'title' => trim($validated['draftTitle']),
            'notes' => filled($validated['draftNotes'] ?? null) ? trim((string) $validated['draftNotes']) : null,
            'status' => 'open',
            'created_by' => auth()->id(),
        ]);

        $this->cancelPinDraft();
        $this->selectedPinId = $pin->id;

        Notification::make()
            ->title('Pin placed on drawing')
            ->success()
            ->send();
    }

    public function togglePinStatus(int $pinId): void
    {
        abort_unless($this->canManagePins(), 403);

        $pin = $this->record->pins()
            ->where('company_id', $this->record->company_id)
            ->where('cde_project_id', $this->record->cde_project_id)
            ->findOrFail($pinId);

        if ($pin->isResolved()) {
            $pin->reopen();
            Notification::make()->title('Pin reopened')->info()->send();
        } else {
            $pin->resolve();
            Notification::make()->title('Pin marked as resolved')->success()->send();
        }
    }

    public function deletePin(int $pinId): void
    {
        abort_unless($this->canManagePins(), 403);

        $pin = $this->record->pins()
            ->where('company_id', $this->record->company_id)
            ->where('cde_project_id', $this->record->cde_project_id)
            ->findOrFail($pinId);

        $pin->delete();

        if ($this->selectedPinId === $pinId) {
            $this->selectedPinId = null;
        }

        Notification::make()
            ->title('Pin removed')
            ->warning()
            ->send();
    }

    /**
     * @return Collection<int, DrawingPin>
     */
    public function getDrawingPins(): Collection
    {
        $query = $this->record->pins()
            ->where('company_id', $this->record->company_id)
            ->where('page_number', max(1, $this->pinPage))
            ->with(['creator', 'pinnable']);

        if ($this->pinFilterType !== 'all' && array_key_exists($this->pinFilterType, DrawingPin::$types)) {
            $query->where('pin_type', $this->pinFilterType);
        }

        if ($this->pinFilterStatus !== 'all' && array_key_exists($this->pinFilterStatus, DrawingPin::$statuses)) {
            $query->where('status', $this->pinFilterStatus);
        }

        return $query->get();
    }

    /**
     * @return array<int, string>
     */
    public function getPinnableOptions(): array
    {
        $companyId = $this->record->company_id;
        $projectId = $this->record->cde_project_id;

        if (! $companyId || ! $projectId) {
            return [];
        }

        return match ($this->draftPinType) {
            'rfi' => Rfi::query()
                ->where('company_id', $companyId)
                ->where('cde_project_id', $projectId)
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'rfi_number', 'subject'])
                ->mapWithKeys(fn (Rfi $rfi) => [$rfi->id => trim(($rfi->rfi_number ? "{$rfi->rfi_number} — " : '').$rfi->subject)])
                ->all(),
            'ncr' => Ncr::query()
                ->where('company_id', $companyId)
                ->where('cde_project_id', $projectId)
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'ncr_number', 'title'])
                ->mapWithKeys(fn (Ncr $ncr) => [$ncr->id => trim(($ncr->ncr_number ? "{$ncr->ncr_number} — " : '').$ncr->title)])
                ->all(),
            'snag' => SnagItem::query()
                ->where('company_id', $companyId)
                ->where('cde_project_id', $projectId)
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'snag_number', 'title'])
                ->mapWithKeys(fn (SnagItem $snag) => [$snag->id => trim(($snag->snag_number ? "{$snag->snag_number} — " : '').$snag->title)])
                ->all(),
            default => [],
        };
    }

    /**
     * @return array{type: 'image'|'pdf'|'placeholder', url: ?string, filename: ?string, revision: ?string}
     */
    public function getPreviewData(): array
    {
        $revision = $this->record->latestRevision()->first()
            ?? $this->record->revisions()->whereNotNull('file_path')->first();

        $path = $revision?->file_path;
        $revisionCode = $revision?->revision_code ?? $this->record->current_revision;

        if (blank($path)) {
            return [
                'type' => 'placeholder',
                'url' => null,
                'filename' => null,
                'revision' => $revisionCode,
            ];
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $filename = $revision?->file_name ?: basename($path);
        $imageExtensions = ['png', 'jpg', 'jpeg', 'webp', 'gif'];

        if (Storage::disk('public')->exists($path)) {
            $url = Storage::disk('public')->url($path);

            if (in_array($extension, $imageExtensions, true)) {
                return ['type' => 'image', 'url' => $url, 'filename' => $filename, 'revision' => $revisionCode];
            }

            if ($extension === 'pdf') {
                return ['type' => 'pdf', 'url' => $url, 'filename' => $filename, 'revision' => $revisionCode];
            }
        } elseif (in_array($extension, $imageExtensions, true) && DocumentStorage::exists($path)) {
            $size = DocumentStorage::size($path);
            if ($size !== null && $size <= 5 * 1024 * 1024) {
                $mime = match ($extension) {
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    default => 'image/jpeg',
                };
                $contents = DocumentStorage::disk()->get($path);
                if (is_string($contents)) {
                    return [
                        'type' => 'image',
                        'url' => 'data:'.$mime.';base64,'.base64_encode($contents),
                        'filename' => $filename,
                        'revision' => $revisionCode,
                    ];
                }
            }
        }

        return [
            'type' => 'placeholder',
            'url' => null,
            'filename' => $filename,
            'revision' => $revisionCode,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('submitForReview')
                ->label('Submit for Review')
                ->icon('heroicon-o-paper-airplane')
                ->color('warning')
                ->visible(fn () => DrawingResource::mayMoveTo($this->record, 'for_review'))
                ->action(function () {
                    \App\Filament\App\Support\ReviewActions::submit($this->record);
                }),

            Actions\Action::make('approve')
                ->label('Approve')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->form([Forms\Components\Textarea::make('note')->label('Note (optional)')->maxLength(2000)])
                ->visible(fn () => DrawingResource::mayMoveTo($this->record, 'approved'))
                ->action(function (array $data) {
                    \App\Filament\App\Support\ReviewActions::approve($this->record, $data['note'] ?? null);
                }),

            Actions\Action::make('issueForConstruction')
                ->label('Issue for Construction')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->requiresConfirmation()
                ->visible(fn () => DrawingResource::mayMoveTo($this->record, 'ifc'))
                ->action(function () {
                    $this->record->transitionTo('ifc');
                    Notification::make()->title('Drawing issued for construction')->success()->send();
                }),

            Actions\Action::make('markAsBuilt')
                ->label('Mark As-Built')
                ->icon('heroicon-o-wrench')
                ->color('info')
                ->requiresConfirmation()
                ->visible(fn () => DrawingResource::mayMoveTo($this->record, 'as_built'))
                ->action(function () {
                    $this->record->transitionTo('as_built');
                    Notification::make()->title('Drawing marked as as-built')->success()->send();
                }),

            Actions\Action::make('supersede')
                ->label('Supersede')
                ->icon('heroicon-o-arrow-path')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => DrawingResource::mayMoveTo($this->record, 'superseded'))
                ->form([
                    Forms\Components\Textarea::make('reason')->label('Reason for Superseding')->required(),
                ])
                ->action(function (array $data) {
                    $this->record->transitionTo('superseded');
                    Notification::make()->title('Drawing superseded')->warning()->send();
                }),

            Actions\Action::make('sendBackToWip')
                ->label('Send Back to WIP')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn () => DrawingResource::mayMoveTo($this->record, 'wip'))
                ->form([
                    Forms\Components\Textarea::make('reason')->label('Reason for Returning')->required(),
                ])
                ->action(function (array $data) {
                    \App\Filament\App\Support\ReviewActions::sendBack($this->record, $data['reason']);
                }),

            Actions\Action::make('newRevision')
                ->icon('heroicon-o-arrow-path')->color('warning')->label('New Revision')
                ->visible(fn () => auth()->user()->can('revise', $this->record))
                ->modalDescription('A new revision goes back to work in progress and has to be reviewed again.')
                ->form([
                    Forms\Components\TextInput::make('revision_code')->required()->maxLength(10),
                    Forms\Components\Textarea::make('revision_description')->rows(2),
                    Forms\Components\FileUpload::make('file')->directory(fn () => \App\Support\StoragePath::companyUploads('drawings')),
                ])
                ->action(function (array $data): void {
                    $this->record->addRevision($data);
                    Notification::make()->title('New revision created')->success()->send();
                }),

            Actions\Action::make('printDesign')
                ->label('Print Design')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => route('drawings.print', $this->record))
                ->openUrlInNewTab(),

            Actions\EditAction::make(),
        ];
    }
}
