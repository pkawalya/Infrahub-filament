<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Resources\CdeProjectResource;
use App\Models\AiConversation;
use App\Services\Ai\AiUnavailable;
use App\Services\Ai\ProjectAssistant;
use App\Services\Ai\ProjectReportGenerator;
use App\Services\AiAssistantService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class AiAssistant extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationLabel = 'AI';

    protected static ?string $title = 'AI Assistant';

    protected static ?int $navigationSort = -1;

    // Single page: a plain top-level link, not a one-item dropdown.
    protected static string|\UnitEnum|null $navigationGroup = null;

    protected string $view = 'filament.app.pages.ai-assistant';

    /**
     * Allow all authenticated users with a company — bypass Shield.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && ($user->company_id || $user->isSuperAdmin());
    }

    // ── Tool Selector ──
    public string $activeTool = 'chat';

    // ── Freeform Chat ──
    public string $chatQuestion = '';

    #[Locked]
    public ?int $conversationId = null;

    /** The project questions are about; null = all of them. */
    public ?int $projectId = null;

    public ?string $chatError = null;

    // ── Safety Incident Analyser ──
    public string $incidentTitle = '';

    public string $incidentDescription = '';

    public string $incidentType = '';

    public string $incidentSeverity = '';

    public array $incidentResult = [];

    public bool $incidentLoading = false;

    // ── Task Generator ──
    public string $scopeOfWork = '';

    public string $projectType = 'construction';

    public array $taskResult = [];

    public bool $taskLoading = false;

    // ── BOQ Expander ──
    public string $boqLabel = '';

    public string $boqProjectType = 'building';

    public string $boqResult = '';

    public bool $boqLoading = false;

    // ── Tender Analyser ──
    public string $tenderDescription = '';

    public array $tenderResult = [];

    public bool $tenderLoading = false;

    // ── Daily Diary ──
    public int $diaryCrewCount = 0;

    public string $diaryWeather = 'clear';

    public string $diaryActivities = '';

    public string $diaryIssues = '';

    public string $diaryResult = '';

    public bool $diaryLoading = false;

    // ── Progress Report Generator ──
    public ?int $reportProjectId = null;

    public string $reportPeriod = 'weekly';

    public string $reportAudience = 'client';

    public string $reportNotes = '';

    public string $reportResult = '';

    public ?string $reportError = null;

    // ── High-Level Project Analysis ──
    public ?int $analysisProjectId = null;

    public string $analysisResult = '';

    public ?string $analysisError = null;

    // ── History ──
    public array $history = [];

    // ═══════════════════════════════════════════════════════════
    // TOOL ACTIONS
    // ═══════════════════════════════════════════════════════════

    public function switchTool(string $tool): void
    {
        $this->activeTool = $tool;
    }

    // ── Conversation ──

    public function generateReport(): void
    {
        $this->reportError = null;
        $this->reportResult = '';
        $user = auth()->user();
        $project = $this->reportProjectId ? CdeProjectResource::getEloquentQuery()->find($this->reportProjectId) : null;

        try {
            $result = app(ProjectReportGenerator::class)->generateProgressReport(
                $user,
                $project,
                $this->reportPeriod,
                $this->reportAudience,
                trim(mb_substr($this->reportNotes, 0, 2000)),
            );
            $this->reportResult = $result['text'];
            $periodLabel = ProjectReportGenerator::PERIODS[$this->reportPeriod] ?? $this->reportPeriod;
            $title = 'Progress Report: '.($project?->name ?? 'Portfolio')." ({$periodLabel})";
            $this->saveOutput($user, $project, $title, "Generate a {$periodLabel} progress report.".($this->reportNotes ? " Focus: {$this->reportNotes}" : ''), $result['text'], $result['tokens']);
            $this->history[] = ['tool' => 'Progress Report', 'question' => $title, 'time' => now()->format('H:i')];
        } catch (AiUnavailable $e) {
            $this->reportError = $e->getMessage();
        }
    }

    public function runProjectAnalysis(): void
    {
        $this->analysisError = null;
        $this->analysisResult = '';
        $user = auth()->user();
        $project = $this->analysisProjectId ? CdeProjectResource::getEloquentQuery()->find($this->analysisProjectId) : null;

        try {
            $result = app(ProjectReportGenerator::class)->analyseProject($user, $project);
            $this->analysisResult = $result['text'];
            $title = 'Analysis: '.($project?->name ?? 'Portfolio Health');
            $this->saveOutput($user, $project, $title, 'Run a high-level project/portfolio health analysis.', $result['text'], $result['tokens']);
            $this->history[] = ['tool' => 'Project Analysis', 'question' => $title, 'time' => now()->format('H:i')];
        } catch (AiUnavailable $e) {
            $this->analysisError = $e->getMessage();
        }
    }

    private function saveOutput($user, $project, string $title, string $prompt, string $reply, int $tokens): void
    {
        $conversation = AiConversation::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'cde_project_id' => $project?->id,
            'title' => Str::limit($title, 80),
        ]);
        $conversation->messages()->create(['company_id' => $user->company_id, 'role' => 'user', 'content' => $prompt]);
        $conversation->messages()->create(['company_id' => $user->company_id, 'role' => 'assistant', 'content' => $reply, 'tokens' => $tokens]);
    }

    public function askChat(?string $question = null): void
    {
        $question = trim(mb_substr($question ?? $this->chatQuestion, 0, 4000));
        if ($question === '') {
            return;
        }
        $this->chatError = null;
        $user = auth()->user();
        $project = $this->projectId ? CdeProjectResource::getEloquentQuery()->find($this->projectId) : null;
        $conversation = $this->conversation();
        $history = $conversation?->messages()->reorder('id', 'desc')->limit(10)->get()->reverse()->map->only(['role', 'content'])->values()->all() ?? [];
        // A conversation starts with the person's message.
        while ($history && $history[0]['role'] !== 'user') {
            array_shift($history);
        }

        try {
            $answer = app(ProjectAssistant::class)->ask($user, $question, $history, $project);
        } catch (AiUnavailable $e) {
            $this->chatError = $e->getMessage();
            $this->chatQuestion = $question; // kept, to try again

            return;
        }

        $conversation ??= AiConversation::create(['company_id' => $user->company_id, 'user_id' => $user->id, 'cde_project_id' => $project?->id, 'title' => Str::limit($question, 80)]);
        $conversation->messages()->create(['company_id' => $conversation->company_id, 'role' => 'user', 'content' => $question]);
        $conversation->messages()->create(['company_id' => $conversation->company_id, 'role' => 'assistant', 'content' => $answer['text'], 'tokens' => $answer['tokens']]);
        $conversation->touch();
        $this->conversationId = $conversation->id;
        $this->chatQuestion = '';
    }

    public function newConversation(): void
    {
        $this->reset('conversationId', 'chatQuestion', 'chatError');
    }

    public function openConversation(int $id): void
    {
        $conversation = $this->myConversations()->findOrFail($id);
        $this->conversationId = $conversation->id;
        $this->projectId = $conversation->cde_project_id;
        $this->chatError = null;
    }

    public function deleteConversation(int $id): void
    {
        $this->myConversations()->findOrFail($id)->delete();
        if ($this->conversationId === $id) {
            $this->newConversation();
        }
    }

    private function myConversations()
    {
        return AiConversation::where('user_id', auth()->id())->where('company_id', auth()->user()->company_id);
    }

    public function conversation(): ?AiConversation
    {
        return $this->conversationId ? $this->myConversations()->find($this->conversationId) : null;
    }

    protected function getViewData(): array
    {
        return [
            'messages' => $this->conversation()?->messages ?? collect(),
            'conversations' => $this->myConversations()->latest('updated_at')->limit(30)->get(),
            'projects' => CdeProjectResource::getEloquentQuery()->orderBy('name')->pluck('name', 'id'),
            'readsDocuments' => (bool) auth()->user()->company?->ai_reads_documents,
        ];
    }

    protected function getHeaderActions(): array
    {
        $company = auth()->user()->company;
        $on = (bool) $company?->ai_reads_documents;

        return [
            Action::make('documentReading')
                ->label($on ? 'AI reads documents: on' : 'Let AI read documents')
                ->icon($on ? 'heroicon-o-check-circle' : 'heroicon-o-document-magnifying-glass')
                ->color($on ? 'success' : 'primary')
                ->visible(fn () => $company && auth()->user()->canManageCompany())
                ->requiresConfirmation()
                ->modalHeading($on ? 'Stop the AI from reading documents?' : 'Let the AI read your documents?')
                ->modalDescription($on
                    ? 'The assistant will only see titles and numbers again. Summaries already made stay.'
                    : 'When someone asks about a document, parts of its text are sent to Google Gemini to write the answer. On Google\'s free plan Google may use that text to improve its products and people may review it, so use a paid Google plan for confidential documents. People still only get answers from documents they can open themselves.')
                ->modalSubmitActionLabel($on ? 'Switch off' : 'Switch on')
                ->action(function () use ($company, $on): void {
                    abort_unless(auth()->user()->canManageCompany(), 403);
                    $company->forceFill(['ai_reads_documents' => ! $on])->save();
                    Notification::make()->success()->title($on ? 'The AI no longer reads documents' : 'The AI can now read documents')->send();
                }),
        ];
    }

    /**
     * Analyse a safety incident.
     */
    public function analyseIncident(): void
    {
        if (empty(trim($this->incidentTitle))) {
            return;
        }

        $this->incidentLoading = true;
        $this->incidentResult = [];

        $ai = app(AiAssistantService::class);
        if (! $ai->isAvailable()) {
            $this->incidentResult = ['error' => '⚠️ AI not configured.'];
            $this->incidentLoading = false;

            return;
        }

        $this->incidentResult = $ai->analyseSafetyIncident(
            $this->incidentTitle,
            $this->incidentDescription,
            $this->incidentType,
            $this->incidentSeverity,
        );

        $this->history[] = [
            'tool' => 'Safety Analysis',
            'question' => $this->incidentTitle,
            'time' => now()->format('H:i'),
        ];

        $this->incidentLoading = false;
    }

    /**
     * Generate tasks from scope of work.
     */
    public function generateTasks(): void
    {
        if (empty(trim($this->scopeOfWork))) {
            return;
        }

        $this->taskLoading = true;
        $this->taskResult = [];

        $ai = app(AiAssistantService::class);
        if (! $ai->isAvailable()) {
            $this->taskResult = [];
            $this->taskLoading = false;

            return;
        }

        $this->taskResult = $ai->generateTaskList($this->scopeOfWork, $this->projectType);

        $this->history[] = [
            'tool' => 'Task Generator',
            'question' => \Illuminate\Support\Str::limit($this->scopeOfWork, 60),
            'time' => now()->format('H:i'),
        ];

        $this->taskLoading = false;
    }

    /**
     * Expand a BOQ description.
     */
    public function expandBOQ(): void
    {
        if (empty(trim($this->boqLabel))) {
            return;
        }

        $this->boqLoading = true;
        $this->boqResult = '';

        $ai = app(AiAssistantService::class);
        if (! $ai->isAvailable()) {
            $this->boqResult = '⚠️ AI not configured.';
            $this->boqLoading = false;

            return;
        }

        $this->boqResult = $ai->completeBOQDescription($this->boqLabel, $this->boqProjectType);

        $this->history[] = [
            'tool' => 'BOQ Expander',
            'question' => $this->boqLabel,
            'time' => now()->format('H:i'),
        ];

        $this->boqLoading = false;
    }

    /**
     * Analyse a tender opportunity.
     */
    public function analyseTender(): void
    {
        if (empty(trim($this->tenderDescription))) {
            return;
        }

        $this->tenderLoading = true;
        $this->tenderResult = [];

        $ai = app(AiAssistantService::class);
        if (! $ai->isAvailable()) {
            $this->tenderResult = ['error' => '⚠️ AI not configured.'];
            $this->tenderLoading = false;

            return;
        }

        $this->tenderResult = $ai->extractTenderRequirements($this->tenderDescription);

        $this->history[] = [
            'tool' => 'Tender Analysis',
            'question' => \Illuminate\Support\Str::limit($this->tenderDescription, 60),
            'time' => now()->format('H:i'),
        ];

        $this->tenderLoading = false;
    }

    /**
     * Draft a daily diary entry.
     */
    public function draftDiary(): void
    {
        if (empty(trim($this->diaryActivities))) {
            return;
        }

        $this->diaryLoading = true;
        $this->diaryResult = '';

        $ai = app(AiAssistantService::class);
        if (! $ai->isAvailable()) {
            $this->diaryResult = '⚠️ AI not configured.';
            $this->diaryLoading = false;

            return;
        }

        $this->diaryResult = $ai->draftDiaryEntry([
            'crew_count' => $this->diaryCrewCount,
            'weather' => $this->diaryWeather,
            'activities' => $this->diaryActivities,
            'issues' => $this->diaryIssues,
            'date' => now()->toDateString(),
        ]);

        $this->history[] = [
            'tool' => 'Diary Draft',
            'question' => 'Daily diary entry',
            'time' => now()->format('H:i'),
        ];

        $this->diaryLoading = false;
    }

    public function clearHistory(): void
    {
        $this->history = [];
    }
}
