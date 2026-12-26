<?php

namespace App\Services;

use App\Mail\RecordNotificationMail;
use App\Models\CdeProject;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Support\RecordUrl;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Central notification dispatcher for all module events.
 *
 * Sends both:
 * 1. In-app Filament database notifications
 * 2. Email: the EmailTemplate with the same slug, or a plain one when the event asks for it
 *
 * What each event says, and whether it is emailed: config/notifications.php.
 *
 * Usage:
 *   app(ModuleNotificationService::class)->notify(
 *       slug: 'task-assigned',
 *       recipients: [$user],
 *       variables: ['task_title' => 'Review blueprints', 'project_name' => 'Tower A'],
 *       actionUrl: '/app/tasks/42',
 *       companyId: $user->company_id
 *   );
 */
class ModuleNotificationService
{
    protected EmailService $emailService;

    public function __construct(EmailService $emailService)
    {
        $this->emailService = $emailService;
    }

    /**
     * Send notification to one or more users via all channels.
     *
     * Everyone is told once, whoever did it is not told, and nothing goes out
     * for work that is rolled back.
     *
     * @param  string  $slug  Entry in config/notifications.php (e.g., 'task-assigned')
     * @param  iterable<User|null>  $recipients  Who to notify
     * @param  array  $variables  Template variables; 'title', 'body' and 'lines' (list) replace the catalogue wording
     * @param  string|null  $actionUrl  URL for "View" button in notification
     * @param  int|null  $companyId  Company context for template resolution
     * @param  string|null  $key  With $quietDays: a person who got this key in that time is not told again
     */
    public function notify(
        string $slug,
        iterable $recipients,
        array $variables = [],
        ?string $actionUrl = null,
        ?int $companyId = null,
        ?string $key = null,
        int $quietDays = 0,
    ): void {
        $actor = auth()->id();
        $people = collect($recipients)
            ->filter(fn ($user) => $user instanceof User && $user->is_active !== false && (int) $user->id !== (int) $actor)
            ->unique('id')->values();

        if ($people->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($slug, $people, $variables, $actionUrl, $companyId, $key, $quietDays): void {
            // The work is already saved: a message that fails is logged, never shown.
            try {
                $this->deliver($slug, $people, $variables, $actionUrl, $companyId, $key, $quietDays);
            } catch (\Throwable $e) {
                Log::warning("ModuleNotification: '{$slug}' failed: {$e->getMessage()}");
            }
        });
    }

    protected function deliver(string $slug, Collection $people, array $variables, ?string $actionUrl, ?int $companyId, ?string $key, int $quietDays): void
    {
        $event = static::event($slug);
        $lines = array_values(array_filter((array) ($variables['lines'] ?? [])));
        unset($variables['lines']);
        if ($lines) {
            $more = count($lines) - 3;
            $variables['body'] = implode(' · ', array_slice($lines, 0, 3)).($more > 0 ? " · and {$more} more" : '');
        }
        $variables = array_filter($variables, fn ($value) => $value === null || is_scalar($value) || $value instanceof \Stringable);

        $template = EmailTemplate::resolve($slug, $companyId);
        $title = $template?->renderSubject($variables) ?? $variables['title'] ?? $this->fill($event['title'], $variables);
        $title = $this->tidy($title) ?: $this->fallbackTitle($slug, $variables);
        $body = $this->tidy($variables['body'] ?? $this->fill($event['body'], $variables));

        if ($key && $quietDays > 0) {
            $told = DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $people->pluck('id'))
                ->where('created_at', '>', now()->subDays($quietDays)->addHour())
                ->where('data->viewData->key', $key)->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all();
            $people = $people->reject(fn (User $user) => in_array((int) $user->id, $told, true));
        }

        // A template that was switched off means: no email for this event.
        $switchedOff = ! $template && EmailTemplate::withoutGlobalScopes()->where('slug', $slug)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))->exists();

        foreach ($people as $user) {
            // ── In-app notification (Filament database) ────
            try {
                $notification = Notification::make()
                    // Filament prints these as HTML; people typed parts of them.
                    ->title(e($title))
                    ->body(e($body))
                    ->icon($this->iconForSlug($slug))
                    ->iconColor($this->colorForSlug($slug))
                    ->viewData(array_filter(['slug' => $slug, 'key' => $key]));

                if ($actionUrl) {
                    $notification->actions([
                        \Filament\Actions\Action::make('view')
                            ->label('View')
                            ->url($actionUrl)
                            ->markAsRead(),
                    ]);
                }

                $notification->sendToDatabase($user);
            } catch (\Throwable $e) {
                Log::warning("ModuleNotification: in-app '{$slug}' failed for user #{$user->id}: {$e->getMessage()}");
            }

            // ── Email notification ─────────────────────────
            try {
                if (! $user->email || $switchedOff || ! static::wantsEmail($user->id, $event['kind'])) {
                    continue;
                }
                if ($template) {
                    $this->emailService->send($slug, $user, $variables + array_filter(['action_url' => $actionUrl]), $companyId ?? $user->company_id);
                } elseif ($event['email']) {
                    Mail::to($user->email)->queue(new RecordNotificationMail($title, $lines ?: [$body], $user->name, $actionUrl));
                }
            } catch (\Throwable $e) {
                Log::warning("ModuleNotification: email '{$slug}' failed for user #{$user->id}: {$e->getMessage()}");
            }
        }
    }

    /** Wording and delivery of one event, from config/notifications.php. */
    public static function event(string $slug): array
    {
        $events = config('notifications.events', []);
        if (isset($events[$slug])) {
            return $events[$slug];
        }
        foreach ($events as $pattern => $event) {
            if (Str::is($pattern, $slug)) {
                return $event;
            }
        }

        return ['title' => '', 'body' => '', 'kind' => 'update', 'email' => false];
    }

    /** Does this person want this kind of message by email? (Profile → Notifications; on by default.) */
    public static function wantsEmail(int $userId, string $kind): bool
    {
        return (string) Setting::getUserValue($kind === 'action' ? 'notify_action_email' : 'notify_update_email', '1', $userId) !== '0';
    }

    /**
     * Notify a single user (convenience method).
     */
    public function notifyUser(
        string $slug,
        User $user,
        array $variables = [],
        ?string $actionUrl = null,
    ): void {
        $this->notify($slug, [$user], $variables, $actionUrl, $user->company_id);
    }

    /**
     * Notify people named on a record (assignee, author…): those of them who may open its project and see it.
     *
     * @param  array<int|string|null>  $userIds
     */
    public function notifyAbout(Model $record, string $slug, array $userIds, array $variables = [], ?Model $link = null): void
    {
        $ids = array_filter(array_unique(array_map('intval', $userIds)));
        if (! $ids || ! $record->company_id) {
            return;
        }

        $projectId = $record->getAttribute('cde_project_id');
        $people = app(ProjectVisibility::class)->assignable((int) $record->company_id, $projectId ? (int) $projectId : null)
            ->whereIn('users.id', $ids)->get()
            ->filter(fn (User $user) => app(ProjectVisibility::class)->mayRead($user, $record));

        $this->notify($slug, $people, $variables, RecordUrl::for($link ?? $record), (int) $record->company_id);
    }

    /**
     * Notify all company admins for a company.
     */
    public function notifyCompanyAdmins(
        string $slug,
        int $companyId,
        array $variables = [],
        ?string $actionUrl = null,
    ): void {
        $this->notify($slug, $this->companyAdmins($companyId), $variables, $actionUrl, $companyId);
    }

    public function companyAdmins(?int $companyId): Collection
    {
        return $companyId ? User::hasLevelIn($companyId, ['company_admin'])->where('is_active', true)->get() : collect();
    }

    /**
     * People on the project who may see this kind of record (a SEES permission of the responsibility matrix).
     */
    public function projectTeam(CdeProject|int|null $project, string $permission = 'view'): Collection
    {
        $project = is_int($project) ? CdeProject::withoutGlobalScopes()->find($project) : $project;
        if (! $project) {
            return collect();
        }
        $matrix = app(ProjectResponsibilityMatrix::class);

        return $project->members()->where('is_active', true)->get()
            ->filter(fn (User $user) => $matrix->can($user, $project, $permission))->values();
    }

    /**
     * Notify project team members who may see this kind of record.
     */
    public function notifyProjectTeam(
        string $slug,
        int $projectId,
        array $variables = [],
        ?string $actionUrl = null,
        ?int $excludeUserId = null,
        string $permission = 'view',
    ): void {
        $project = CdeProject::withoutGlobalScopes()->find($projectId);
        if (! $project) {
            return;
        }

        $variables['project_name'] = $variables['project_name'] ?? $project->name;
        $variables['project_code'] = $variables['project_code'] ?? $project->code;

        $this->notify($slug, $this->projectTeam($project, $permission)->where('id', '!=', $excludeUserId), $variables, $actionUrl, $project->company_id);
    }

    protected function fill(string $text, array $variables): string
    {
        foreach ($variables as $name => $value) {
            $text = str_replace('{{'.$name.'}}', trim((string) $value), $text);
        }

        return $text;
    }

    /** Leave out the parts between dots that ended up empty ("RFI 4 ·  · due 3 May"). */
    protected function tidy(string $text): string
    {
        $parts = array_map(fn ($part) => trim(preg_replace('/\s+/', ' ', preg_replace('/\{\{\w+\}\}/', '', $part))), explode(' · ', $text));
        $parts = array_filter($parts, fn ($part) => $part !== '' && ! preg_match('/^(by|from|due|score|rev|target|needed|deadline|was due|review by)$/i', $part));

        return Str::limit(rtrim(implode(' · ', $parts), ' :'), 1200);
    }

    /**
     * Fallback title when no template exists.
     */
    protected function fallbackTitle(string $slug, array $variables): string
    {
        return ucwords(str_replace(['-', '_'], ' ', $slug));
    }

    /**
     * Icon mapping per notification category.
     */
    protected function iconForSlug(string $slug): string
    {
        return match (true) {
            str_contains($slug, 'task') => 'heroicon-o-clipboard-document-list',
            str_contains($slug, 'document') => 'heroicon-o-document-text',
            str_contains($slug, 'project') => 'heroicon-o-building-office',
            str_contains($slug, 'change-order') => 'heroicon-o-document-plus',
            str_contains($slug, 'drawing') => 'heroicon-o-map',
            str_contains($slug, 'payment') || str_contains($slug, 'invoice') => 'heroicon-o-banknotes',
            str_contains($slug, 'safety') || str_contains($slug, 'sheq') => 'heroicon-o-shield-check',
            str_contains($slug, 'diary') || str_contains($slug, 'field') => 'heroicon-o-book-open',
            str_contains($slug, 'equipment') => 'heroicon-o-truck',
            str_contains($slug, 'attendance') || str_contains($slug, 'crew') => 'heroicon-o-user-group',
            str_contains($slug, 'rfi') => 'heroicon-o-question-mark-circle',
            str_contains($slug, 'submittal') => 'heroicon-o-paper-airplane',
            str_contains($slug, 'ncr') => 'heroicon-o-clipboard-document-check',
            str_contains($slug, 'social-record') => 'heroicon-o-user',
            str_contains($slug, 'safety-inspection') => 'heroicon-o-shield-check',
            str_contains($slug, 'tender') => 'heroicon-o-document-text',
            str_contains($slug, 'contract') => 'heroicon-o-document-check',
            str_contains($slug, 'project-suggestion') => 'heroicon-o-light-bulb',
            str_contains($slug, 'overdue') || str_contains($slug, 'alert') => 'heroicon-o-exclamation-triangle',
            // ── Inventory ──
            str_contains($slug, 'purchase-order') || str_contains($slug, 'po-') => 'heroicon-o-shopping-cart',
            str_contains($slug, 'grn') || str_contains($slug, 'goods-received') => 'heroicon-o-inbox-arrow-down',
            str_contains($slug, 'requisition') => 'heroicon-o-clipboard-document-list',
            str_contains($slug, 'issuance') || str_contains($slug, 'issued') => 'heroicon-o-clipboard-document-check',
            str_contains($slug, 'transfer') || str_contains($slug, 'stock-transfer') => 'heroicon-o-arrows-right-left',
            str_contains($slug, 'adjustment') || str_contains($slug, 'stock-adj') => 'heroicon-o-scale',
            str_contains($slug, 'asset') => 'heroicon-o-tag',
            str_contains($slug, 'low-stock') => 'heroicon-o-exclamation-triangle',
            default => 'heroicon-o-bell',
        };
    }

    /**
     * Color mapping per notification category.
     */
    protected function colorForSlug(string $slug): string
    {
        return match (true) {
            str_contains($slug, 'approved') || str_contains($slug, 'completed') => 'success',
            str_contains($slug, 'rejected') || Str::contains($slug, ['overdue', 'alert', 'low-stock', 'critical', 'extreme', 'overrun', 'failing', 'blocked']) => 'danger',
            Str::contains($slug, ['due-soon', 'expiring', 'limit-warning', 'reopened']) || str_contains($slug, 'submitted') || str_contains($slug, 'review') || str_contains($slug, 'pending') => 'warning',
            str_contains($slug, 'assigned') || str_contains($slug, 'created') || str_contains($slug, 'issued') || str_contains($slug, 'received') || str_contains($slug, 'suggestion') => 'info',
            str_contains($slug, 'awarded') || str_contains($slug, 'award') => 'success',
            str_contains($slug, 'lost') => 'danger',
            default => 'primary',
        };
    }
}
