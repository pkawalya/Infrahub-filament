<?php

namespace Tests\Feature;

use App\Console\Commands\SendActionDigest;
use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\RfiSubmittalRecordPage;
use App\Mail\ActionDigestMail;
use App\Mail\ActionRequiredMail;
use App\Models\CdeDocument;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\HandOffTurn;
use App\Models\ProjectParty;
use App\Models\RecordMessage;
use App\Models\Rfi;
use App\Models\Setting;
use App\Models\Submittal;
use App\Models\SubmittalReview;
use App\Models\Transmittal;
use App\Models\User;
use App\Services\Collaboration\ActionNotifier;
use App\Services\Collaboration\DistributionService;
use App\Services\Collaboration\SubmittalReviewService;
use App\Services\Collaboration\TurnaroundRegister;
use App\Services\HandOff\HandOffTracker;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Turnaround register, RFI/submittal record page, parallel submittal review,
 * emails with one-click responses, and distribution by purpose.
 */
class StakeholderCollaborationTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $company;

    protected User $admin;

    protected CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create(['name' => "Collab {$s}", 'slug' => "collab-{$s}", 'is_active' => true]);
        $this->company->enableModule('cde');
        $this->admin = User::create(['name' => 'PM Admin', 'email' => "collab_a_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Bridge', 'code' => "CB{$s}", 'status' => 'active']);
        $this->project->enableModule('cde');

        Filament::setCurrentPanel('app');
        $this->actingAs($this->admin);
        Mail::fake();
    }

    protected function person(string $partyRole, bool $lead = false): User
    {
        $u = User::create(['name' => ucfirst($partyRole).' '.uniqid(), 'email' => $partyRole.'_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $party = ProjectParty::withoutGlobalScopes()->firstOrCreate(
            ['cde_project_id' => $this->project->id, 'role' => $partyRole],
            ['company_id' => $this->company->id, 'name' => ucfirst($partyRole).' Co']
        );
        if ($lead) {
            $party->update(['lead_user_id' => $u->id]);
        }
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $u->id, 'role' => 'member', 'project_party_id' => $party->id]);

        return $u;
    }

    protected function party(string $role): ProjectParty
    {
        return ProjectParty::withoutGlobalScopes()->where('cde_project_id', $this->project->id)->where('role', $role)->firstOrFail();
    }

    protected function rfi(User $raisedBy): Rfi
    {
        return Rfi::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'rfi_number' => 'RFI-'.uniqid(),
            'subject' => 'Pile cap rebar', 'question' => 'Which bar size?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $raisedBy->id]);
    }

    protected function submittal(User $by): Submittal
    {
        return Submittal::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'submittal_number' => 'SUB-'.uniqid(),
            'title' => 'Bearing pads', 'type' => array_key_first(Submittal::$types), 'status' => 'pending', 'current_revision' => '0', 'submitted_by' => $by->id]);
    }

    protected function documents(int $n = 2): array
    {
        $folder = CdeFolder::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => 'WIP', 'created_by' => $this->admin->id]);

        return collect(range(1, $n))->map(fn ($i) => CdeDocument::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id,
            'cde_folder_id' => $folder->id, 'document_number' => "DRG-{$i}-".uniqid(), 'title' => "Drawing {$i}", 'status' => 'wip', 'revision' => 'P01',
            'uploaded_by' => $this->admin->id])->id)->all();
    }

    /* ── 1. hand-off history and the turnaround register ── */

    public function test_each_hand_off_is_recorded_and_the_register_reports_per_party(): void
    {
        $contractor = $this->person('main_contractor', lead: true);
        $consultant = $this->person('consultant', lead: true);

        $rfi = $this->rfi($contractor);
        $turn = HandOffTurn::where('turnable_type', Rfi::class)->where('turnable_id', $rfi->id)->firstOrFail();
        $this->assertSame($this->party('consultant')->id, (int) $turn->project_party_id);
        $this->assertNull($turn->ended_at);

        $this->travel(3)->days();
        $rfi->update(['answer' => 'T16', 'status' => 'answered', 'answered_at' => now()]);

        $turns = HandOffTurn::where('turnable_type', Rfi::class)->where('turnable_id', $rfi->id)->orderBy('id')->get();
        $this->assertCount(2, $turns, 'consultant turn ended, back to the originator');
        $this->assertNotNull($turns[0]->ended_at);
        $this->assertSame($this->party('main_contractor')->id, (int) $turns[1]->project_party_id);

        $rows = app(TurnaroundRegister::class)->byParty($this->project, ['rfi'])->keyBy('party_id');
        $consultantRow = $rows[$this->party('consultant')->id];
        $this->assertSame(1, $consultantRow['completed']);
        $this->assertEqualsWithDelta(3.0, $consultantRow['avg_days'], 0.1);
        $this->assertSame(100, $consultantRow['on_time_pct']);
        $this->assertSame(1, $rows[$this->party('main_contractor')->id]['open_now']);

        $ageing = app(TurnaroundRegister::class)->ageing($this->project, ['rfi']);
        $this->assertSame(1, $ageing['rfi']['0–7 days']);

        $this->get(CdeProjectResource::getUrl('module-rfi-submittals', ['record' => $this->project]).'?tab=register')
            ->assertOk()->assertSee('By party')->assertSee('Consultant Co');
    }

    /* ── 4. emails with a one-click response ── */

    public function test_the_person_whose_turn_it_is_gets_an_email_and_can_answer_without_signing_in(): void
    {
        $contractor = $this->person('main_contractor', lead: true);
        $consultant = $this->person('consultant', lead: true);

        $rfi = $this->rfi($contractor);
        Mail::assertQueued(ActionRequiredMail::class, fn ($m) => $m->hasTo($consultant->email) && $m->actionUrl !== null);
        Mail::assertNotQueued(ActionRequiredMail::class, fn ($m) => $m->hasTo($this->admin->email));

        $url = ActionNotifier::actionUrl('rfi', $rfi->id, $consultant->id);
        auth()->logout();

        $this->get($url)->assertOk()->assertSee('Which bar size?')->assertSee('Send answer');
        $this->get($url.'x')->assertForbidden(); // tampered signature

        $this->post($url, ['answer' => 'Use T16 at 150 centres'])->assertRedirect();
        $rfi->refresh();
        $this->assertSame('answered', $rfi->status);
        $this->assertStringContainsString('T16', $rfi->answer);
        $this->assertTrue(RecordMessage::where('messageable_type', Rfi::class)->where('messageable_id', $rfi->id)->where('kind', 'response')->exists());

        // Confirmation once, then the link stops working because the item has moved on.
        $this->get($url)->assertOk()->assertSee('your answer to');
        $this->get($url)->assertOk()->assertSee('already been answered');

        // Someone it is not waiting on cannot use a link made for them.
        $other = $this->person('subcontractor');
        $rfi2 = $this->rfi($contractor);
        $this->get(ActionNotifier::actionUrl('rfi', $rfi2->id, $other->id))->assertOk()->assertDontSee('Send answer');
        $this->post(ActionNotifier::actionUrl('rfi', $rfi2->id, $other->id), ['answer' => 'x']);
        $this->assertSame('open', $rfi2->fresh()->status);
    }

    public function test_people_can_turn_action_emails_off_and_choose_a_digest(): void
    {
        $contractor = $this->person('main_contractor', lead: true);
        $consultant = $this->person('consultant', lead: true);
        Setting::setUserValue('notify_action_email', '0', 'notifications', $consultant->id);

        $this->rfi($contractor);
        Mail::assertNotQueued(ActionRequiredMail::class, fn ($m) => $m->hasTo($consultant->email));

        Setting::setUserValue('digest_frequency', 'daily', 'notifications', $consultant->id);
        $this->artisan('actions:digest', ['--period' => 'daily'])->assertSuccessful();
        Mail::assertQueued(ActionDigestMail::class, fn ($m) => $m->hasTo($consultant->email) && $m->total === 1
            && str_contains($m->projects[0]['items'][0]['action_url'] ?? '', '/respond/rfi/'));

        Setting::setUserValue('digest_frequency', 'off', 'notifications', $consultant->id);
        Mail::fake();
        $this->artisan('actions:digest', ['--period' => 'daily'])->assertSuccessful();
        Mail::assertNotQueued(ActionDigestMail::class);
        $this->assertArrayHasKey('weekly', SendActionDigest::FREQUENCIES);
    }

    /* ── 3. parallel multi-party submittal review ── */

    public function test_parties_review_in_parallel_and_the_most_severe_code_becomes_the_response(): void
    {
        $contractor = $this->person('main_contractor', lead: true);
        $consultant = $this->person('consultant', lead: true);
        $client = $this->person('client', lead: true);
        $service = app(SubmittalReviewService::class);

        $sub = $this->submittal($contractor);
        Mail::fake();
        $reviews = $service->request($sub, [$this->party('consultant')->id, $this->party('client')->id], now()->addDays(10)->toDateString(), $this->admin);

        $this->assertCount(2, $reviews);
        $sub->refresh();
        $this->assertSame('under_review', $sub->status);
        $this->assertNull($sub->ball_in_court_party_id, 'the parties hold it through their reviews');
        Mail::assertQueued(ActionRequiredMail::class, 2);

        // Each party sees its own review in My actions.
        $mine = app(HandOffTracker::class)->openHandOffsForProject($this->project, $client);
        $this->assertSame(['submittal_review'], $mine->pluck('type')->unique()->values()->all());

        $consultantReview = $reviews->firstWhere('project_party_id', $this->party('consultant')->id);
        $clientReview = $reviews->firstWhere('project_party_id', $this->party('client')->id);

        $this->assertFalse($service->canRespond($client, $consultantReview), 'not another party\'s review');
        $service->respond($consultantReview, 'B', 'Minor notes', $consultant);
        $this->assertSame('under_review', $sub->fresh()->status, 'still waiting for the client');

        // The client responds through the emailed link.
        auth()->logout();
        $this->post(ActionNotifier::actionUrl('review', $clientReview->id, $client->id), ['code' => 'C', 'comments' => 'Thickness wrong'])->assertRedirect();

        $sub->refresh();
        $this->assertSame('C', $sub->review_code);
        $this->assertSame('revise_resubmit', $sub->status);
        $this->assertSame($this->party('main_contractor')->id, (int) $sub->ball_in_court_party_id, 'back to the contractor to revise');
        $this->assertStringContainsString('Thickness wrong', $sub->review_comments);
        $this->assertSame(2, HandOffTurn::where('record_type', 'submittal_review')->whereNotNull('ended_at')->count());
    }

    public function test_the_project_manager_can_issue_the_response_without_waiting(): void
    {
        $contractor = $this->person('main_contractor', lead: true);
        $this->person('consultant', lead: true);
        $this->person('client', lead: true);
        $service = app(SubmittalReviewService::class);

        $sub = $this->submittal($contractor);
        $service->request($sub, [$this->party('consultant')->id, $this->party('client')->id], null, $this->admin);
        $service->issueNow($sub->fresh(), $this->admin, 'A');

        $sub->refresh();
        $this->assertSame('approved', $sub->status);
        $this->assertSame(2, SubmittalReview::where('submittal_id', $sub->id)->where('status', 'cancelled')->count());
    }

    /* ── 2. the record page ── */

    public function test_rfis_and_submittals_have_their_own_page_with_a_discussion_thread(): void
    {
        $contractor = $this->person('main_contractor', lead: true);
        $this->person('consultant', lead: true);
        $rfi = $this->rfi($contractor);
        $sub = $this->submittal($contractor);

        $url = CdeProjectResource::getUrl('rfi-submittal-record', ['record' => $this->project, 'type' => 'rfi', 'item' => $rfi->id]);
        $this->assertSame($url, \App\Support\RecordUrl::for($rfi));
        $this->get($url)->assertOk()->assertSee('Which bar size?')->assertSee('Hand-off history')->assertSee('Consultant Co');
        $this->get(CdeProjectResource::getUrl('rfi-submittal-record', ['record' => $this->project, 'type' => 'submittal', 'item' => $sub->id]))
            ->assertOk()->assertSee('Reviews by party');

        Livewire::test(RfiSubmittalRecordPage::class, ['record' => $this->project->getRouteKey(), 'type' => 'rfi', 'item' => $rfi->id])
            ->fillForm(['body' => 'Please see the attached sketch'])
            ->call('postMessage')
            ->assertHasNoFormErrors()
            ->assertSee('Please see the attached sketch');

        // Another project's record is not reachable through this project.
        $other = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Other', 'code' => 'OT'.uniqid(), 'status' => 'active']);
        $other->enableModule('cde');
        $status = $this->get(CdeProjectResource::getUrl('rfi-submittal-record', ['record' => $other, 'type' => 'rfi', 'item' => $rfi->id]))->status();
        $this->assertContains($status, [403, 404]);
    }

    public function test_send_for_review_from_the_record_page(): void
    {
        $contractor = $this->person('main_contractor', lead: true);
        $this->person('consultant', lead: true);
        $sub = $this->submittal($contractor);

        Livewire::test(RfiSubmittalRecordPage::class, ['record' => $this->project->getRouteKey(), 'type' => 'submittal', 'item' => $sub->id])
            ->callAction('send_for_review', data: ['parties' => [(string) $this->party('consultant')->id], 'due_date' => now()->addWeek()->toDateString()])
            ->assertHasNoActionErrors();

        $this->assertSame(1, SubmittalReview::where('submittal_id', $sub->id)->where('status', 'pending')->count());
    }

    /* ── 5. distribution by purpose ── */

    public function test_documents_go_to_the_parties_the_purpose_names_and_can_be_acknowledged(): void
    {
        $consultant = $this->person('consultant', lead: true);
        $this->person('client', lead: true);
        $this->person('subcontractor', lead: true);
        $docs = $this->documents(2);

        $sent = app(DistributionService::class)->distribute($this->project, $docs, 'for_review', $this->admin);

        $this->assertEqualsCanonicalizing(['Consultant Co', 'Client Co'], $sent->pluck('to_organization')->all());
        $this->assertTrue($sent->every(fn ($t) => $t->status === 'sent' && $t->items()->count() === 2 && $t->response_due_date !== null));
        Mail::assertQueued(ActionRequiredMail::class, fn ($m) => $m->hasTo($consultant->email) && $m->typeLabel === 'Transmittal');

        $mine = app(HandOffTracker::class)->openHandOffsForProject($this->project, $consultant);
        $this->assertSame(['transmittal'], $mine->pluck('type')->all());

        $t = $sent->firstWhere('to_organization', 'Consultant Co');
        auth()->logout();
        $this->post(ActionNotifier::actionUrl('transmittal', $t->id, $consultant->id))->assertRedirect();
        $t->refresh();
        $this->assertSame('acknowledged', $t->status);
        $this->assertSame($consultant->id, (int) $t->acknowledged_by);
    }

    public function test_the_distribute_button_on_documents_sends_to_the_ticked_parties(): void
    {
        $this->person('consultant', lead: true);
        $this->person('client', lead: true);
        $this->person('subcontractor', lead: true);
        $docs = $this->documents(2);

        Livewire::test(\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\CdePage::class, ['record' => $this->project->getRouteKey()])
            ->mountAction('distribute')
            // Set whole arrays: callAction() merges array fields key by key, so unticked defaults would survive.
            ->set('mountedActions.0.data.purpose', 'for_information')
            ->set('mountedActions.0.data.document_ids', $docs)
            ->set('mountedActions.0.data.parties', [(string) $this->party('subcontractor')->id])
            ->set('mountedActions.0.data.note', 'For your records')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $sent = Transmittal::where('cde_project_id', $this->project->id)->get();
        $this->assertSame(['Subcontractor Co'], $sent->pluck('to_organization')->all(), 'only the ticked party, not the rule defaults');
        $this->assertSame('for_information', $sent->first()->purpose);
        $this->assertSame(2, $sent->first()->items()->count());
    }

    public function test_attachments_outside_the_projects_record_files_folder_are_never_served(): void
    {
        $rfi = $this->rfi($this->admin);
        $base = \App\Support\StoragePath::project($this->project).'/record-files/';
        $this->assertTrue(RecordMessage::isAllowedPath($base.'a.pdf', $this->project));
        foreach (['companies/999/secret.pdf', $base.'../../x.pdf', '/etc/passwd', null, ['x']] as $bad) {
            $this->assertFalse(RecordMessage::isAllowedPath($bad, $this->project));
        }

        $msg = RecordMessage::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'messageable_type' => Rfi::class,
            'messageable_id' => $rfi->id, 'user_id' => $this->admin->id, 'kind' => 'comment', 'body' => 'x',
            'attachments' => [['path' => '.env', 'name' => 'env']]]);
        $status = $this->get(route('record-files.download', ['message' => $msg->id, 'index' => 0]))->getStatusCode();
        $this->assertContains($status, [403, 404], 'a tampered path must never be streamed');
    }

    public function test_a_status_can_send_documents_out_automatically(): void
    {
        $this->person('main_contractor', lead: true);
        $docs = $this->documents(1);
        $doc = CdeDocument::find($docs[0]);

        $this->assertTrue(app(DistributionService::class)->onDocumentStatus($doc, 'published', $this->admin)->isEmpty(), 'off by default');

        app(\App\Services\ProjectStandards::class)->saveCompany($this->company->fresh(), ['distribution_triggers' => ['published' => 'for_construction']]);
        $sent = app(DistributionService::class)->onDocumentStatus($doc, 'published', $this->admin);

        $this->assertSame(['Main_contractor Co'], $sent->pluck('to_organization')->all());
        $this->assertSame('for_construction', $sent->first()->purpose);
        $this->assertSame(1, Transmittal::where('cde_project_id', $this->project->id)->count());
    }
}
