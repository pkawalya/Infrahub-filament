<?php

namespace Tests\Feature;

use App\Mail\RecordNotificationMail;
use App\Mail\TemplatedMail;
use App\Models\BoqVarianceAlert;
use App\Models\CdeDocument;
use App\Models\CdeDocumentComment;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\ChangeOrder;
use App\Models\Claim;
use App\Models\Company;
use App\Models\CompanyWebhook;
use App\Models\Contract;
use App\Models\DailySiteDiary;
use App\Models\DailySiteLog;
use App\Models\DocumentShare;
use App\Models\EmailTemplate;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Ncr;
use App\Models\ProjectParty;
use App\Models\RecordMessage;
use App\Models\Rfi;
use App\Models\SafetyIncident;
use App\Models\Setting;
use App\Models\SheqRiskAssessment;
use App\Models\SnagItem;
use App\Models\Subcontractor;
use App\Models\Task;
use App\Models\Tender;
use App\Models\TenderBid;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ModuleNotificationService;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Who is told what, once, and who is not. */
class NotificationsTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    /** @var array<string, User> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $s = uniqid();
        $this->company = Company::create(['name' => "Notify {$s}", 'slug' => "notify-{$s}", 'is_active' => true, 'max_users' => 50, 'max_projects' => 50, 'billing_cycle' => 'unlimited']);
        foreach (['admin' => 'company_admin', 'manager' => 'manager', 'engineer' => 'member', 'foreman' => 'member', 'outsider' => 'external', 'stranger' => 'member'] as $who => $level) {
            $this->p[$who] = User::create(['name' => ucfirst($who), 'email' => "{$who}_{$s}@test.com", 'password' => 'x', 'company_id' => $this->company->id, 'user_type' => $level, 'is_active' => true]);
        }
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Bridge', 'code' => "B{$s}", 'status' => 'active', 'manager_id' => $this->p['manager']->id]);
        // A subcontractor's person: on the project, but sees only their own records.
        $party = ProjectParty::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => 'Sub Ltd', 'role' => 'subcontractor']);
        foreach (['manager', 'engineer', 'foreman', 'outsider'] as $who) {
            DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $this->p[$who]->id, 'role' => 'member', 'project_party_id' => $who === 'outsider' ? $party->id : null]);
        }
        ProjectResponsibilityMatrix::forget();
        DB::table('notifications')->whereIn('notifiable_id', collect($this->p)->pluck('id'))->delete();
        Mail::fake();
        $this->as('engineer');
    }

    private function as(string $who): User
    {
        $this->actingAs($this->p[$who]);

        return $this->p[$who];
    }

    /** @return list<string> */
    private function told(string $who): array
    {
        return $this->p[$who]->notifications()->get()->map(fn ($n) => $n->data['title'].' | '.($n->data['body'] ?? ''))->all();
    }

    private function assertTold(string $who, string $text, int $times = 1): void
    {
        $told = $this->told($who);
        $this->assertCount($times, array_filter($told, fn ($t) => str_contains($t, $text)), "{$who} should hear '{$text}' {$times}x, heard: ".json_encode($told));
    }

    private function on(array $attrs = []): array
    {
        return $attrs + ['company_id' => $this->company->id, 'cde_project_id' => $this->project->id];
    }

    // ── The dispatcher ──

    public function test_every_event_in_the_code_says_something(): void
    {
        $code = collect([...glob(app_path('Observers/*.php')), ...glob(app_path('Console/Commands/*.php')), ...glob(app_path('Services/*.php'))])->map(fn ($f) => file_get_contents($f))->implode("\n");
        preg_match_all('/(?:notify|notifyUser|notifyAbout|notifyCompanyAdmins|notifyProjectTeam|notifyCreator|notifyRequester|notifyRaiser|notifyPreparer|notifyDrawnBy|tellTeam)\((?:\s*\$\w+,)?\s*[\'"]([a-z][\w{}$>-]+)[\'"]/', $code, $m);
        $slugs = collect($m[1])->map(fn ($slug) => preg_replace('/\{[^}]+\}/', 'approved', $slug))->unique();

        $this->assertGreaterThan(60, $slugs->count());
        foreach ($slugs as $slug) {
            $this->assertNotSame('', ModuleNotificationService::event($slug)['title'], "'{$slug}' is not in config/notifications.php");
        }
    }

    public function test_nobody_is_told_twice_or_about_their_own_work_and_nothing_goes_out_for_work_rolled_back(): void
    {
        $service = app(ModuleNotificationService::class);
        $people = [$this->p['foreman'], $this->p['foreman'], $this->p['engineer'], null];
        $service->notify('snag-created', $people, ['snag_number' => 'S-1', 'snag_title' => 'Crack', 'project_name' => 'Bridge']);

        $this->assertSame(['Snag assigned to you: S-1 | Crack · Bridge'], $this->told('foreman'), 'no empty gaps for what is not known');
        $this->assertSame([], $this->told('engineer'));

        try {
            DB::transaction(function () use ($service) {
                $service->notify('snag-created', [$this->p['manager']], ['snag_number' => 'S-2']);
                throw new \RuntimeException('no');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([], $this->told('manager'));
    }

    public function test_emails_follow_each_persons_choice_and_a_switched_off_template(): void
    {
        $send = fn (string $slug) => app(ModuleNotificationService::class)->notify($slug, [$this->p['foreman']], ['title' => 'T', 'body' => 'B'], companyId: $this->company->id);

        $send('po-submitted');       // action
        $send('claim-determined');   // update
        Mail::assertQueuedCount(2);

        Setting::setUserValue('notify_update_email', '0', 'notifications', $this->p['foreman']->id);
        $send('claim-determined');
        Mail::assertQueuedCount(2);
        $send('safety-incident-critical');
        Mail::assertQueuedCount(3);

        Setting::setUserValue('notify_action_email', '0', 'notifications', $this->p['foreman']->id);
        $send('safety-incident-critical');
        Mail::assertQueuedCount(3);

        EmailTemplate::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Off', 'slug' => 'expense-submitted', 'subject' => 'x', 'body' => 'x', 'category' => 'general', 'is_active' => false]);
        app(ModuleNotificationService::class)->notify('expense-submitted', [$this->p['manager']], [], companyId: $this->company->id);
        Mail::assertQueuedCount(3);
        $this->assertCount(1, $this->told('manager'), 'still under the bell');
    }

    public function test_what_people_type_cannot_become_html_in_an_email(): void
    {
        $template = new EmailTemplate(['name' => 'T', 'slug' => 't', 'subject' => 'Re {{task_title}}', 'body' => '<p>{{task_title}}</p>']);
        $html = (new TemplatedMail($template, ['task_title' => '<a href="//evil">x</a>', 'action_url' => 'https://example.test/a']))->render();
        $this->assertStringNotContainsString('<a href="//evil">', $html);
        $this->assertStringContainsString('https://example.test/a', $html);

        $html = (new RecordNotificationMail('<b>h</b>', ['one', '<i>two</i>'], 'Ann', 'https://example.test/b'))->render();
        $this->assertStringNotContainsString('<i>two</i>', $html);
        $this->assertStringContainsString('https://example.test/b', $html);
    }

    public function test_team_notices_skip_people_who_may_not_see_the_record(): void
    {
        SafetyIncident::create($this->on(['incident_number' => 'I-1', 'title' => 'Fall', 'type' => 'injury', 'severity' => 'critical', 'status' => 'reported', 'incident_date' => now(), 'reported_by' => $this->p['engineer']->id]));

        $this->assertTold('admin', 'Fall');
        $this->assertTold('foreman', 'Fall');
        $this->assertSame([], $this->told('outsider'));
        $this->assertSame([], $this->told('stranger'));
    }

    // ── Events that never fired ──

    public function test_tasks_tell_the_creator_when_done_and_give_the_real_due_date(): void
    {
        $task = Task::create($this->on(['title' => 'Pour slab', 'status' => 'to_do', 'priority' => 'high', 'assigned_to' => $this->p['foreman']->id, 'created_by' => $this->p['engineer']->id, 'due_date' => '2030-05-03']));
        $this->assertTold('foreman', 'due May 03, 2030');

        $this->as('foreman');
        $task->update(['status' => 'done']);
        $this->assertTold('engineer', 'Task done: Pour slab');
        $task->update(['status' => 'blocked']);
        $this->assertTold('manager', 'Task blocked');
    }

    public function test_reassigning_without_a_status_change_tells_the_new_person(): void
    {
        $wo = WorkOrder::create($this->on(['wo_number' => 'WO-1', 'title' => 'Fix pump', 'status' => 'pending', 'priority' => 'high', 'created_by' => $this->p['engineer']->id]));
        $wo->update(['assigned_to' => $this->p['foreman']->id]);
        $this->assertTold('foreman', 'Work order assigned to you: WO-1');

        $snag = SnagItem::create($this->on(['snag_number' => 'SN-1', 'title' => 'Crack', 'status' => 'open', 'severity' => 'minor', 'reported_by' => $this->p['engineer']->id]));
        $snag->update(['assigned_to' => $this->p['foreman']->id]);
        $this->assertTold('foreman', 'Snag assigned to you: SN-1');

        $tender = Tender::create(['company_id' => $this->company->id, 'reference' => 'T-1', 'title' => 'Road', 'status' => 'identified', 'created_by' => $this->p['engineer']->id]);
        $tender->update(['assigned_to' => $this->p['foreman']->id]);
        $this->assertTold('foreman', 'Tender assigned to you: T-1');
    }

    public function test_site_records_go_to_whoever_approves_them_and_back_to_the_author(): void
    {
        $log = DailySiteLog::create($this->on(['log_date' => '2030-01-02', 'status' => 'draft', 'created_by' => $this->p['engineer']->id]));
        $this->assertSame([], $this->told('manager'));
        $log->update(['status' => 'submitted']);
        $this->assertTold('manager', 'Site record to approve');
        $this->assertSame([], $this->told('outsider'));

        $diary = DailySiteDiary::create($this->on(['diary_date' => '2030-01-03', 'prepared_by' => $this->p['engineer']->id]));
        $this->assertTold('manager', 'Jan 03, 2030');

        $this->as('manager');
        $log->update(['status' => 'rejected']);
        $diary->update(['approved_at' => now(), 'approved_by' => $this->p['manager']->id]);
        $this->assertTold('engineer', 'Site record sent back');
        $this->assertTold('engineer', 'Site record approved');
    }

    public function test_an_rfi_reaches_the_assignee_once(): void
    {
        Rfi::create($this->on(['rfi_number' => 'RFI-1', 'subject' => 'Rebar', 'question' => 'Which?', 'status' => 'open', 'raised_by' => $this->p['engineer']->id, 'assigned_to' => $this->p['foreman']->id]));
        $this->assertTold('foreman', 'RFI-1');
    }

    // ── Events that were silent ──

    public function test_conversations_reach_the_people_in_them(): void
    {
        $rfi = Rfi::create($this->on(['rfi_number' => 'RFI-2', 'subject' => 'Rebar', 'question' => 'Which?', 'status' => 'open', 'raised_by' => $this->p['engineer']->id, 'assigned_to' => $this->p['foreman']->id]));
        $this->as('foreman');
        RecordMessage::create($this->on(['messageable_type' => $rfi->getMorphClass(), 'messageable_id' => $rfi->id, 'user_id' => $this->p['foreman']->id, 'kind' => 'comment', 'body' => 'See drawing 12']));
        $this->assertTold('engineer', 'Foreman wrote on RFI-2 | See drawing 12');
        $this->assertTold('foreman', 'wrote on', 0);

        $folder = CdeFolder::create($this->on(['name' => 'Shared']));
        $doc = CdeDocument::withoutEvents(fn () => CdeDocument::create($this->on(['cde_folder_id' => $folder->id, 'document_number' => 'D-1', 'title' => 'Plan', 'status' => 'wip', 'uploaded_by' => $this->p['engineer']->id])));
        CdeDocumentComment::create(['cde_document_id' => $doc->id, 'user_id' => $this->p['outsider']->id, 'comment' => 'Once had access']);
        $this->as('foreman');
        CdeDocumentComment::create(['cde_document_id' => $doc->id, 'user_id' => $this->p['foreman']->id, 'comment' => 'Wrong scale']);
        $this->assertTold('engineer', 'Foreman commented on D-1 | Wrong scale');
        $this->assertTold('outsider', 'Wrong scale', 0);

        DocumentShare::create(['cde_document_id' => $doc->id, 'shared_by' => $this->p['foreman']->id, 'shared_with' => $this->p['manager']->id, 'permission' => 'view', 'is_active' => true]);
        $this->assertTold('manager', 'Foreman shared a document with you');
    }

    public function test_money_decisions_reach_the_approver_and_the_person_who_asked(): void
    {
        $expense = Expense::create($this->on(['title' => 'Fuel', 'amount' => 100, 'expense_date' => today(), 'category' => 'other', 'status' => 'pending', 'recorded_by' => $this->p['engineer']->id]));
        $this->assertTold('manager', 'Expense to approve: Fuel');
        $contract = Contract::create(['company_id' => $this->company->id, 'contract_number' => 'C-'.uniqid(), 'title' => 'Main works', 'type' => 'main', 'status' => 'active', 'created_by' => $this->p['engineer']->id]);
        $claim = Claim::create($this->on(['contract_id' => $contract->id, 'claim_number' => 'CL-1', 'title' => 'Delay', 'status' => 'under_review', 'submitted_by' => $this->p['engineer']->id]));

        $this->as('manager');
        $expense->update(['status' => 'approved']);
        $claim->update(['status' => 'rejected']);
        $this->assertTold('engineer', 'Expense approved: Fuel');
        $this->assertTold('engineer', 'Claim CL-1: ');

        $co = ChangeOrder::create($this->on(['contract_id' => $contract->id, 'co_number' => 'CO-1', 'title' => 'Extra wall', 'status' => 'draft', 'amount' => 5, 'requested_by' => $this->p['engineer']->id]));
        $co->update(['status' => 'approved']);
        $this->assertTold('admin', 'Variation CO-1: Approved');
        $this->assertTold('outsider', 'CO-1', 0);
    }

    public function test_risks_bids_overruns_and_project_changes(): void
    {
        SheqRiskAssessment::create($this->on(['risk_number' => 'R-1', 'title' => 'Trench', 'hazard' => 'Collapse', 'likelihood' => 5, 'severity' => 5, 'owner_id' => $this->p['foreman']->id, 'status' => 'open']));
        $this->assertTold('foreman', 'You own a risk: R-1 Trench');

        $tender = Tender::create(['company_id' => $this->company->id, 'reference' => 'T-2', 'title' => 'Road', 'status' => 'identified', 'assigned_to' => $this->p['foreman']->id, 'created_by' => $this->p['engineer']->id]);
        TenderBid::create(['company_id' => $this->company->id, 'tender_id' => $tender->id, 'bidder_name' => 'Acme']);
        $this->assertTold('foreman', 'New bid on T-2');

        BoqVarianceAlert::unguarded(fn () => (new \App\Observers\RecordNotificationObserver(app(ModuleNotificationService::class)))
            ->created(new BoqVarianceAlert($this->on(['severity' => 'critical', 'alert_type' => 'overrun', 'title' => 'Cement', 'message' => '+60%']))));
        $this->assertTold('admin', 'BOQ overrun: Cement');

        $this->as('admin');
        $this->project->update(['status' => 'on_hold', 'manager_id' => $this->p['engineer']->id]);
        $this->assertTold('engineer', 'You now manage Bridge');
        $this->assertTold('foreman', 'Bridge is now');
    }

    public function test_a_broken_webhook_is_reported_once(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('no', 500)]);
        $hook = CompanyWebhook::create(['company_id' => $this->company->id, 'name' => 'ERP', 'url' => 'https://93.184.216.34/h', 'secret' => 's', 'events' => ['*'], 'is_active' => true]);
        $dispatcher = app(\App\Services\Webhooks\WebhookDispatcher::class);
        $dispatcher->ping($hook);
        $dispatcher->ping($hook->fresh());
        $this->assertTold('admin', 'Webhook stopped working: ERP');
    }

    // ── People who left, or work somewhere else ──

    public function test_people_no_longer_on_the_project_hear_nothing_about_it(): void
    {
        $rfi = Rfi::create($this->on(['rfi_number' => 'RFI-9', 'subject' => 'Rebar', 'question' => 'Which?', 'status' => 'open', 'raised_by' => $this->p['engineer']->id]));
        $message = fn (string $who, string $text) => RecordMessage::create($this->on(['messageable_type' => $rfi->getMorphClass(), 'messageable_id' => $rfi->id, 'user_id' => $this->p[$who]->id, 'kind' => 'comment', 'body' => $text]));
        $message('outsider', 'I once had access');
        $this->as('foreman');
        $message('foreman', 'Internal price');
        $this->assertTold('outsider', 'Internal price', 0);
        $this->assertTold('engineer', 'Internal price');

        foreach ([today()->subDay(), today()->addDays(2)] as $due) {
            Task::withoutEvents(fn () => Task::create($this->on(['title' => 'Secret works', 'status' => 'to_do', 'assigned_to' => $this->p['stranger']->id, 'due_date' => $due])));
        }
        auth()->logout();
        $this->artisan('sheq:escalate-overdue')->assertSuccessful();
        $this->artisan('infrahub:deadline-reminders')->assertSuccessful();
        $this->assertSame([], $this->told('stranger'));
        $this->assertTold('manager', 'Bridge: 1 item overdue');
    }

    public function test_an_admin_of_another_company_is_not_an_admin_here(): void
    {
        $other = Company::create(['name' => 'Other', 'slug' => uniqid('other-'), 'is_active' => true, 'billing_cycle' => 'unlimited']);
        $this->p['outsider']->forceFill(['company_id' => $other->id, 'user_type' => 'company_admin'])->saveQuietly();
        ProjectResponsibilityMatrix::forget();
        $this->assertFalse(app(ProjectResponsibilityMatrix::class)->can($this->p['outsider']->fresh(), $this->project, 'approve_commercial'));
    }

    // ── Schedules ──

    public function test_overdue_work_is_one_message_per_person_and_not_repeated_daily(): void
    {
        $this->travelTo(now()->next('Wednesday')->setTime(8, 0));
        foreach (['A', 'B'] as $t) {
            Task::withoutEvents(fn () => Task::create($this->on(['title' => "Task {$t}", 'status' => 'to_do', 'assigned_to' => $this->p['foreman']->id, 'due_date' => today()->subDay()])));
        }
        SnagItem::withoutEvents(fn () => SnagItem::create($this->on(['snag_number' => 'SN-9', 'title' => 'Crack', 'status' => 'open', 'severity' => 'minor', 'reported_by' => $this->p['engineer']->id, 'assigned_to' => $this->p['foreman']->id, 'due_date' => today()->subDays(9)])));
        auth()->logout();

        $this->artisan('sheq:escalate-overdue')->assertSuccessful();
        $this->artisan('sheq:escalate-overdue')->assertSuccessful();
        $this->assertTold('foreman', 'You have 3 items overdue');
        $this->assertTold('manager', 'Bridge: 3 items overdue');
        $this->assertCount(0, $this->told('engineer'), 'not the whole team');

        $this->travel(1)->days();
        $this->artisan('sheq:escalate-overdue');
        $this->assertCount(1, $this->told('foreman'), 'nothing new on Thursday');
        $this->travelTo(now()->next('Monday')->setTime(8, 0));
        $this->artisan('sheq:escalate-overdue');
        $this->assertCount(2, $this->told('foreman'), 'again on Monday');
    }

    public function test_due_soon_expiry_and_overdue_invoices(): void
    {
        Task::withoutEvents(fn () => Task::create($this->on(['title' => 'Survey', 'status' => 'to_do', 'assigned_to' => $this->p['foreman']->id, 'due_date' => today()->addDays(2)])));
        Subcontractor::create(['company_id' => $this->company->id, 'name' => 'Sub Ltd', 'status' => 'active', 'insurance_expiry' => today()->addDays(7)]);
        Subcontractor::create(['company_id' => $this->company->id, 'name' => 'Fine Ltd', 'status' => 'active', 'insurance_expiry' => today()->addDays(20)]);
        $client = \App\Models\Client::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Client']);
        $invoice = Invoice::create($this->on(['invoice_number' => 'INV-'.uniqid(), 'client_id' => $client->id, 'status' => 'sent', 'total_amount' => 10, 'due_date' => today()->subDay()]));
        auth()->logout();

        $this->artisan('infrahub:deadline-reminders')->assertSuccessful();
        $this->artisan('alerts:compliance')->assertSuccessful();
        $this->artisan('financial:process-alerts')->assertSuccessful();

        $this->assertTold('foreman', 'Task Survey is due in 2 days');
        $this->assertTold('admin', 'Sub Ltd: insurance expires in 7 days');
        $this->assertTold('admin', 'Fine Ltd', 0);
        $this->assertSame('overdue', $invoice->fresh()->status);
        $this->assertTold('admin', 'Invoice overdue');
    }

    public function test_an_overdue_hand_off_is_emailed_to_the_party_lead(): void
    {
        $party = ProjectParty::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => 'Main', 'role' => 'main_contractor', 'lead_user_id' => $this->p['foreman']->id]);
        DB::table('cde_project_members')->where('user_id', $this->p['foreman']->id)->update(['project_party_id' => $party->id]);
        Ncr::create($this->on(['ncr_number' => 'N-1', 'title' => 'Bad weld', 'type' => 'minor', 'severity' => 'minor', 'status' => 'open', 'reported_by' => $this->p['engineer']->id, 'assigned_to' => $this->p['foreman']->id, 'due_date' => today()->subDays(2)]));
        $this->artisan('handoffs:escalate')->assertSuccessful();
        Mail::assertQueued(RecordNotificationMail::class, fn ($m) => str_contains($m->heading, 'OVERDUE') && $m->hasTo($this->p['foreman']->email));
    }
}
