<?php

namespace App\Filament\App\Resources\CdeProjectResource\Pages\Modules;

use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Resources\CdeProjectResource\Pages\BaseModulePage;
use App\Filament\App\Support\GovernanceUiHelper;
use App\Models\CdeActivityLog;
use App\Models\HandOffTurn;
use App\Models\ProjectParty;
use App\Models\RecordMessage;
use App\Models\Rfi;
use App\Models\Submittal;
use App\Models\SubmittalReview;
use App\Services\Collaboration\SubmittalReviewService;
use App\Services\DocumentStorage;
use App\Services\HandOff\HandOffTracker;
use App\Services\ProjectResponsibilityMatrix;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * One RFI or submittal on its own page: the question or submission, the
 * response, the parallel reviews, a discussion thread with attachments, whose
 * turn it is and how long each party held it, revisions and activity.
 */
class RfiSubmittalRecordPage extends BaseModulePage implements HasForms
{
    use InteractsWithForms;

    protected static string $moduleCode = 'cde';

    protected string $view = 'filament.app.pages.modules.rfi-submittal-record';

    #[Locked]
    public string $type = 'rfi';

    #[Locked]
    public int $item = 0;

    public ?array $messageData = [];

    private Rfi|Submittal|null $subjectCache = null;

    public function mount(int|string $record, string $type = 'rfi', int|string $item = 0): void
    {
        parent::mount($record);
        abort_unless(in_array($type, ['rfi', 'submittal'], true), 404);
        $this->type = $type;
        $this->item = (int) $item;
        $this->subject(); // 404 unless it belongs to this project
        $this->form->fill();
    }

    /** The RFI or submittal, always looked up through this project. */
    public function subject(): Rfi|Submittal
    {
        return $this->subjectCache ??= ($this->type === 'rfi' ? Rfi::query() : Submittal::query())
            ->where('cde_project_id', $this->record->id)
            ->with($this->type === 'rfi'
                ? ['raisedBy:id,name', 'assignee:id,name', 'document:id,document_number,title,revision', 'ballInCourtParty:id,name', 'ballInCourtGroup:id,name', 'ballInCourtUser:id,name', 'workflowInstance.template.steps']
                : ['submitter:id,name', 'reviewer:id,name', 'document:id,document_number,title,revision', 'ballInCourtParty:id,name', 'ballInCourtGroup:id,name', 'ballInCourtUser:id,name'])
            ->findOrFail($this->item);
    }

    public function getTitle(): string|Htmlable
    {
        $s = $this->subject();

        return ($this->type === 'rfi' ? $s->rfi_number : $s->submittal_number).' — '.($s->subject ?? $s->title);
    }

    public function getBreadcrumbs(): array
    {
        return [
            CdeProjectResource::getUrl() => 'Projects',
            CdeProjectResource::getUrl('view', ['record' => $this->record]) => $this->record->name,
            $this->listUrl() => 'RFIs & Submittals',
            $this->type === 'rfi' ? $this->subject()->rfi_number : $this->subject()->submittal_number,
        ];
    }

    public function listUrl(): string
    {
        return CdeProjectResource::getUrl('module-rfi-submittals', ['record' => $this->record]).($this->type === 'submittal' ? '?tab=submittals' : '');
    }

    protected function can(string $capability): bool
    {
        return GovernanceUiHelper::canOnProject($this->record, $capability);
    }

    protected function manages(): bool
    {
        $user = auth()->user();

        return $user && ! app(ProjectResponsibilityMatrix::class)->isAuditor($user, $this->record)
            && ($user->isSuperAdmin() || $user->canManageCompany() || (int) $this->record->manager_id === (int) $user->id);
    }

    /* ───────────── data for the view ───────────── */

    public function getThread(): Collection
    {
        return RecordMessage::with(['user:id,name', 'party:id,name'])
            ->where('messageable_type', $this->subject()::class)->where('messageable_id', $this->subject()->id)
            ->orderBy('created_at')->get();
    }

    /** Every turn, including each party's review of each revision. */
    public function getTurns(): Collection
    {
        $s = $this->subject();
        $reviewIds = $s instanceof Submittal ? SubmittalReview::where('submittal_id', $s->id)->pluck('id') : collect();

        return HandOffTurn::with(['party:id,name', 'group:id,name', 'user:id,name'])
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('turnable_type', $s::class)->where('turnable_id', $s->id))
                ->orWhere(fn ($w) => $w->where('turnable_type', SubmittalReview::class)->whereIn('turnable_id', $reviewIds)))
            ->orderBy('started_at')->get();
    }

    public function getReviewRounds(): Collection
    {
        $s = $this->subject();

        return $s instanceof Submittal
            ? SubmittalReview::with(['party:id,name', 'responder:id,name'])->where('submittal_id', $s->id)
                ->orderByDesc('id')->get()->groupBy('revision')
            : collect();
    }

    /** Pending reviews the signed-in person can give now. */
    public function myPendingReviews(): Collection
    {
        $s = $this->subject();
        if (! $s instanceof Submittal || ! auth()->user()) {
            return collect();
        }
        $service = app(SubmittalReviewService::class);

        return SubmittalReview::with('party:id,name')->where('submittal_id', $s->id)->where('status', 'pending')->get()
            ->filter(fn ($r) => $service->canRespond(auth()->user(), $r))->values();
    }

    public function getRevisions(): Collection
    {
        return $this->subject()->revisions()->with('reviser:id,name')->get();
    }

    public function getActivity(): Collection
    {
        return CdeActivityLog::with('user:id,name')
            ->where('loggable_type', $this->subject()::class)->where('loggable_id', $this->subject()->id)
            ->where('action', '!=', 'updated') // automatic field-change entries; the meaningful ones are logged separately
            ->latest()->limit(25)->get();
    }

    public function canPost(): bool
    {
        $user = auth()->user();

        return $user && ! app(ProjectResponsibilityMatrix::class)->isAuditor($user, $this->record);
    }

    /* ───────────── discussion thread ───────────── */

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('messageData')->components([
            Forms\Components\Textarea::make('body')->label('Add to the discussion')->rows(3)->required()->maxLength(20000),
            Forms\Components\FileUpload::make('files')->label('Attachments')->multiple()->maxFiles(10)->maxSize(20480)
                ->disk(DocumentStorage::DISK)->directory(\App\Support\StoragePath::project($this->record).'/record-files')
                ->visibility('private')->storeFileNamesIn('file_names')->preserveFilenames(false),
        ]);
    }

    public function postMessage(): void
    {
        abort_unless($this->canPost(), 403);
        $data = $this->form->getState();
        $s = $this->subject();
        $names = $data['file_names'] ?? [];
        $attachments = collect($data['files'] ?? [])->filter(fn ($p) => RecordMessage::isAllowedPath($p, $this->record))->map(fn ($path) => [
            'path' => $path,
            'name' => mb_substr((string) ($names[$path] ?? basename($path)), 0, 200),
            'size' => (int) (DocumentStorage::size($path) ?? 0),
        ])->values()->all();

        RecordMessage::create([
            'company_id' => $this->record->company_id,
            'cde_project_id' => $this->record->id,
            'messageable_type' => $s::class,
            'messageable_id' => $s->id,
            'user_id' => auth()->id(),
            'project_party_id' => app(HandOffTracker::class)->userPartyIds($this->record, auth()->user())[0] ?? null,
            'kind' => 'comment',
            'body' => $data['body'],
            'attachments' => $attachments ?: null,
        ]);

        $this->form->fill();
        Notification::make()->title('Added to the discussion')->success()->send();
    }

    /* ───────────── actions ───────────── */

    /** Every action here checks the record, the turn and the permission itself. */
    protected function capabilityFor(string $action, ?\Illuminate\Database\Eloquent\Model $record): ?string
    {
        return null;
    }

    protected function getHeaderActions(): array
    {
        return $this->type === 'rfi' ? $this->rfiActions() : $this->submittalActions();
    }

    protected function rfiActions(): array
    {
        $rfi = fn () => $this->subject();

        return [
            Action::make('answer')->label('Answer')->icon('heroicon-o-chat-bubble-left-right')->color('success')
                ->visible(fn () => ! $rfi()->isLocked() && in_array($rfi()->status, ['open', 'under_review'], true) && $this->can('answer_rfi'))
                ->schema([Forms\Components\RichEditor::make('answer')->label('Response')->required()])
                ->action(function (array $data) use ($rfi): void {
                    $r = $rfi();
                    $r->update(['answer' => $data['answer'], 'status' => 'answered', 'answered_at' => now()]);
                    $this->log('response', 'Answered: '.trim(strip_tags($data['answer'])));
                    CdeActivityLog::record($r, 'status_changed', "RFI {$r->rfi_number} answered");
                    Notification::make()->title('RFI answered')->success()->send();
                }),

            Action::make('close')->label('Close RFI')->icon('heroicon-o-check-circle')->color('gray')->requiresConfirmation()
                ->visible(fn () => ! $rfi()->isLocked() && $rfi()->status === 'answered' && ($this->can('answer_rfi') || (int) $rfi()->raised_by === auth()->id()))
                ->action(function () use ($rfi): void {
                    $rfi()->update(['status' => 'closed']);
                    $this->log('system', 'Closed.');
                    CdeActivityLog::record($rfi(), 'status_changed', "RFI {$rfi()->rfi_number} closed");
                    Notification::make()->title('RFI closed')->success()->send();
                }),

            Action::make('reopen')->label('Not answered — reopen')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                ->visible(fn () => ! $rfi()->isLocked() && $rfi()->status === 'answered' && (int) $rfi()->raised_by === auth()->id())
                ->schema([Forms\Components\Textarea::make('why')->label('What is still missing?')->required()])
                ->action(function (array $data) use ($rfi): void {
                    $rfi()->update(['status' => 'open', 'answered_at' => null]);
                    $this->log('comment', 'Reopened: '.$data['why']);
                    Notification::make()->title('RFI reopened')->success()->send();
                }),

            $this->backAction(),
        ];
    }

    protected function submittalActions(): array
    {
        $sub = fn () => $this->subject();
        $service = app(SubmittalReviewService::class);

        return [
            Action::make('give_review')->label('Give your review')->icon('heroicon-o-clipboard-document-check')->color('success')
                ->visible(fn () => $this->myPendingReviews()->isNotEmpty())
                ->schema(fn () => [
                    Forms\Components\Select::make('review_id')->label('Reviewing for')
                        ->options($this->myPendingReviews()->mapWithKeys(fn ($r) => [$r->id => ($r->party?->name ?? 'Party').' — Rev '.$r->revision]))
                        ->default($this->myPendingReviews()->first()?->id)->required(),
                    Forms\Components\Radio::make('code')->label('Review code')->options(SubmittalReview::codeOptions())->required(),
                    Forms\Components\Textarea::make('comments')->rows(4),
                    Forms\Components\FileUpload::make('files')->label('Marked-up files')->multiple()->maxFiles(10)->maxSize(20480)
                        ->disk(DocumentStorage::DISK)->directory(\App\Support\StoragePath::project($this->record).'/record-files')
                        ->visibility('private')->storeFileNamesIn('file_names'),
                ])
                ->action(function (array $data) use ($service): void {
                    $review = $this->myPendingReviews()->firstWhere('id', (int) $data['review_id']);
                    abort_unless($review, 403);
                    $names = $data['file_names'] ?? [];
                    $files = collect($data['files'] ?? [])->filter(fn ($p) => RecordMessage::isAllowedPath($p, $this->record))->map(fn ($p) => ['path' => $p, 'name' => (string) ($names[$p] ?? basename($p)), 'size' => (int) (DocumentStorage::size($p) ?? 0)])->values()->all();
                    $service->respond($review, $data['code'], $data['comments'] ?? null, auth()->user(), $files);
                    $this->subjectCache = null;
                    Notification::make()->title('Review recorded')->success()->send();
                }),

            Action::make('send_for_review')->label('Send for review')->icon('heroicon-o-users')->color('primary')
                ->visible(fn () => ! $sub()->isLocked() && in_array($sub()->status, ['pending', 'under_review'], true)
                    && ($this->can('submit_submittal') || $this->manages()))
                ->modalDescription('Each party reviews at the same time and gives a code. When the last one responds, the codes combine into the formal response (the most severe code wins).')
                ->schema(fn () => [
                    Forms\Components\CheckboxList::make('parties')->label('Reviewing parties')->required()
                        ->options($this->reviewParties())
                        ->default($this->defaultReviewParties()),
                    Forms\Components\DatePicker::make('due_date')->label('Reviews due')->native(false)
                        ->default($sub()->due_date?->toDateString() ?? now()->addDays(14)->toDateString())->required(),
                ])
                ->action(function (array $data) use ($service, $sub): void {
                    $service->request($sub(), array_map('intval', $data['parties']), $data['due_date'], auth()->user());
                    $this->subjectCache = null;
                    Notification::make()->title('Sent for review')->body('The reviewing parties have been emailed.')->success()->send();
                }),

            Action::make('issue_now')->label('Issue response now')->icon('heroicon-o-paper-airplane')->color('warning')
                ->visible(fn () => $this->manages() && $sub()->status === 'under_review'
                    && SubmittalReview::where('submittal_id', $sub()->id)->where('status', 'pending')->exists())
                ->modalDescription('Close this review round without waiting for the remaining parties. Their reviews are cancelled.')
                ->schema([
                    Forms\Components\Select::make('code')->label('Formal response')->options(SubmittalReview::codeOptions())
                        ->placeholder('Combine the responses received so far'),
                ])
                ->action(function (array $data) use ($service, $sub): void {
                    $service->issueNow($sub(), auth()->user(), $data['code'] ?: null);
                    $this->subjectCache = null;
                    Notification::make()->title('Formal response issued')->success()->send();
                }),

            Action::make('resubmit')->label('Resubmit (new revision)')->icon('heroicon-o-arrow-path')->color('warning')
                ->visible(fn () => ! $sub()->isLocked() && in_array($sub()->status, ['revise_resubmit', 'rejected'], true) && $this->can('submit_submittal'))
                ->schema([Forms\Components\Textarea::make('note')->label('What changed in this revision?')->required()])
                ->action(function (array $data) use ($sub): void {
                    $s = $sub();
                    $rev = (string) (intval($s->current_revision) + 1);
                    $s->update(['current_revision' => $rev, 'status' => 'pending', 'reviewed_at' => null, 'review_comments' => null, 'review_code' => null]);
                    $this->log('system', "Resubmitted as Rev {$rev}: ".$data['note']);
                    CdeActivityLog::record($s, 'submitted', "Submittal {$s->submittal_number} Rev {$rev} resubmitted");
                    Notification::make()->title('Resubmitted as Rev '.$rev)->success()->send();
                }),

            $this->backAction(),
        ];
    }

    protected function backAction(): Action
    {
        return Action::make('back')->label('All RFIs & submittals')->icon('heroicon-o-arrow-left')->color('gray')->url($this->listUrl());
    }

    /** Parties that can review (not auditors). */
    protected function reviewParties(): array
    {
        $labels = app(\App\Services\ProjectStandards::class)->roleOptions($this->record);

        return ProjectParty::where('cde_project_id', $this->record->id)->where('role', '!=', 'auditor')->orderBy('name')->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->name.' ('.($labels[$p->role] ?? $p->role).')'])->all();
    }

    /** Pre-ticked: the parties the review routing names (consultant by default) plus the client. */
    protected function defaultReviewParties(): array
    {
        $role = app(\App\Services\ProjectStandards::class)->routeRole($this->record, 'submittal', 'under_review');

        return ProjectParty::where('cde_project_id', $this->record->id)
            ->whereIn('role', array_filter([$role, 'client']))->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    protected function log(string $kind, string $body): void
    {
        RecordMessage::create([
            'company_id' => $this->record->company_id,
            'cde_project_id' => $this->record->id,
            'messageable_type' => $this->subject()::class,
            'messageable_id' => $this->subject()->id,
            'user_id' => auth()->id(),
            'project_party_id' => app(HandOffTracker::class)->userPartyIds($this->record, auth()->user())[0] ?? null,
            'kind' => $kind,
            'body' => $body,
        ]);
        $this->subjectCache = null;
    }

    /** Link to download a thread attachment. */
    public function fileUrl(RecordMessage $message, int $index): string
    {
        return route('record-files.download', ['message' => $message->id, 'index' => $index]);
    }
}
