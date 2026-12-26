<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\CdePage;
use App\Filament\App\Resources\WorkflowTemplateResource;
use App\Filament\App\Resources\WorkflowTemplateResource\Pages\CreateWorkflowTemplate;
use App\Filament\App\Resources\WorkflowTemplateResource\Pages\EditWorkflowTemplate;
use App\Models\CdeDocument;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Drawing;
use App\Models\ProjectParty;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Services\Documents\DocumentReview;
use App\Services\DocumentStorage;
use App\Services\HandOff\HandOffTracker;
use App\Services\ProjectVisibility;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Approval steps for documents and drawings, set by the company admin. */
class DocumentWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    /** @var array<string, User> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DocumentStorage::DISK);
        Filament::setCurrentPanel('app');
        $s = uniqid();
        $this->company = Company::create(['name' => "Flow {$s}", 'slug' => "flow-{$s}", 'is_active' => true]);
        $this->people['admin'] = $this->user('company_admin');
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Bridge', 'code' => 'BR', 'status' => 'active']);
        foreach (['cde', 'task_workflow', 'core'] as $module) {
            $this->company->enableModule($module);
            $this->project->enableModule($module);
        }
        foreach (['main_contractor' => 'manager', 'consultant' => 'external', 'client' => 'external', 'subcontractor' => 'external', 'auditor' => 'external'] as $role => $type) {
            $party = ProjectParty::withoutGlobalScopes()->create(['cde_project_id' => $this->project->id, 'company_id' => $this->company->id, 'role' => $role, 'name' => ucfirst($role)]);
            $this->people[$role] = $this->user($type);
            DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $this->people[$role]->id, 'role' => 'member', 'project_party_id' => $party->id]);
        }
        foreach (['view_any_cde::project', 'view_cde::project', 'documents.approve', 'documents.create'] as $name) {
            $this->people['main_contractor']->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
        }
        ProjectVisibility::forget();
        $this->as('admin');
    }

    private function user(string $type): User
    {
        return User::create(['name' => $type, 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id,
            'user_type' => $type, 'is_active' => true, 'email_verified_at' => now(), 'bypass_2fa' => true])->fresh();
    }

    private function as(string $who): User
    {
        $this->actingAs($this->people[$who]);

        return $this->people[$who];
    }

    private function workflow(array $settings = [], array $steps = ['consultant', 'client'], string $name = 'Check and approve'): WorkflowTemplate
    {
        $workflow = WorkflowTemplate::create(['company_id' => $this->company->id, 'module_type' => 'Document', 'name' => $name, 'is_active' => true, 'settings' => $settings]);
        foreach ($steps as $i => $party) {
            $workflow->steps()->create(['step_sequence' => $i + 1, 'name' => "Step {$party}", 'approver_type' => 'party', 'approver_party' => $party, 'days' => 5]);
        }

        return $workflow;
    }

    private function document(array $data = []): CdeDocument
    {
        $folder = CdeFolder::withoutGlobalScopes()->firstOrCreate(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => 'Files']);

        return CdeDocument::withoutGlobalScopes()->create($data + ['cde_folder_id' => $folder->id, 'company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'title' => 'Method statement',
            'document_number' => 'D-'.uniqid(), 'status' => 'wip', 'revision' => 'P01', 'discipline' => 'civil', 'file_type' => 'pdf', 'uploaded_by' => $this->people['main_contractor']->id]);
    }

    private function review(): DocumentReview
    {
        return app(DocumentReview::class);
    }

    private function refused(\Closure $do): void
    {
        try {
            $do();
        } catch (\DomainException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('should have been refused');
    }

    public function test_a_document_is_approved_step_by_step_by_the_parties_named(): void
    {
        $this->workflow();
        $doc = $this->document();
        $review = $this->review();

        $review->submit($doc, $this->as('main_contractor'), 'Please check');
        $this->assertSame('under_review', $doc->status);
        $this->assertSame(today()->addDays(5)->toDateString(), $doc->openReview->due_date->toDateString());
        $told = fn (string $who) => $this->people[$who]->notifications()->pluck('data')->map(fn ($d) => $d['title'])->all();
        $this->assertCount(2, $told('consultant'), 'the new document, and the review');
        $this->assertSame([], $told('subcontractor'), 'nothing about documents they cannot open');

        foreach (['client', 'subcontractor', 'auditor', 'main_contractor'] as $who) {
            $this->refused(fn () => $review->approve($doc, $this->as($who)));
        }
        $this->assertSame('Step client', $review->approve($doc, $this->as('consultant'), 'Fine'));
        $this->assertSame('under_review', $doc->fresh()->status, 'one step is not an approval');
        $this->refused(fn () => $review->approve($doc, $this->as('consultant')));

        $this->assertNull($review->approve($doc, $this->as('client')));
        $doc = CdeDocument::withoutGlobalScopes()->find($doc->id);
        $this->assertSame(['approved', $this->people['client']->id], [$doc->status, (int) $doc->approved_by]);
        $this->assertTrue($doc->isLocked());
        $this->assertSame(['approved', 'approved'], array_column($doc->getWorkflowTimeline(), 'status'));
        $this->assertSame('Fine', $doc->getWorkflowTimeline()[0]['comment']);
        $this->refused(fn () => $review->approve($doc, $this->as('client')));
    }

    public function test_a_returned_document_starts_again_at_the_first_step_and_is_not_duplicated(): void
    {
        $this->workflow();
        $doc = $this->document();
        $review = $this->review();
        $review->submit($doc, $this->as('main_contractor'));
        $review->approve($doc, $this->as('consultant'));
        $this->refused(fn () => $review->sendBack($doc, $this->as('client'), ' '));
        $review->sendBack($doc, $this->as('client'), 'Wrong scale');

        $this->assertSame('revision', $doc->status);
        $this->assertSame(1, CdeDocument::withoutGlobalScopes()->where('cde_project_id', $this->project->id)->count());
        $this->assertSame(1, $this->people['main_contractor']->notifications()->where('data', 'like', '%Wrong scale%')->count());

        $review->submit($doc, $this->as('main_contractor'));
        $this->assertSame([1, 2], [$doc->openReview->current_step_sequence, $doc->reviews()->count()]);
    }

    public function test_a_reviewer_sees_the_document_only_while_it_is_in_their_review(): void
    {
        $this->workflow();
        $doc = $this->document();
        $sees = function (string $who) use ($doc) {
            $this->as($who);
            ProjectVisibility::forget();

            return CdeDocument::whereKey($doc->id)->exists();
        };
        $this->assertFalse($sees('client'));
        $this->review()->submit($doc, $this->as('main_contractor'));
        $this->assertFalse($sees('client'), 'not their step yet');
        $this->review()->approve($doc, $this->as('consultant'));
        $this->assertTrue($sees('client'));
        $this->assertFalse($sees('subcontractor'));

        $mine = fn (string $who) => app(HandOffTracker::class)->openHandOffsForProject($this->project->fresh(), $this->as($who))->where('type', 'document_review')->count();
        $this->assertSame([1, 0, 0], [$mine('client'), $mine('consultant'), $mine('main_contractor')]);

        $this->review()->sendBack($doc, $this->as('client'), 'No');
        $this->assertFalse($sees('client'));
    }

    public function test_nobody_approves_their_own_document_unless_the_company_allows_it(): void
    {
        $workflow = $this->workflow([], ['main_contractor']);
        $doc = $this->document(['uploaded_by' => $this->people['admin']->id]);
        $this->review()->submit($doc, $this->as('admin'));
        $this->refused(fn () => $this->review()->approve($doc, $this->as('admin')));
        $workflow->update(['settings' => ['self_approval' => true]]);
        $this->assertNull($this->review()->approve($doc, $this->as('admin')));
    }

    public function test_the_most_specific_workflow_applies_and_running_reviews_keep_their_steps(): void
    {
        $general = $this->workflow([], ['client'], 'General');
        $civil = $this->workflow(['disciplines' => ['civil']], ['consultant'], 'Civil');
        $this->workflow(['registers' => ['drawings']], ['consultant'], 'Drawings');
        $here = $this->workflow(['projects' => [(string) $this->project->id], 'disciplines' => ['architect']], ['consultant'], 'Here');
        $name = fn (array $data) => $this->review()->workflowFor($this->document($data))?->name;
        $this->assertSame(['Civil', 'General', 'Here', 'Here'], [$name([]), $name(['discipline' => 'mechanical']), $name(['discipline' => 'architecture']), $name(['discipline' => 'architectural'])]);
        $this->assertTrue($general->fresh()->is_active, 'several can be in use');

        $doc = $this->document();
        $this->review()->submit($doc, $this->as('main_contractor'));
        $civil->steps()->update(['approver_party' => 'client', 'name' => 'Changed']);
        $this->assertSame('Step consultant', $doc->getWorkflowTimeline()[0]['name']);
        $civil->delete();
        $this->assertNull($this->review()->approve($doc, $this->as('consultant')), 'the review survives its workflow');
        $this->assertCount(1, $doc->getWorkflowTimeline());

        $other = Company::create(['name' => 'Other', 'slug' => uniqid('o'), 'is_active' => true]);
        $foreign = (new CdeDocument)->forceFill(['company_id' => $other->id, 'cde_project_id' => 1, 'status' => 'wip', 'discipline' => 'civil']);
        $this->assertNull($this->review()->workflowFor($foreign));
    }

    public function test_no_other_route_skips_the_steps(): void
    {
        $this->workflow([], ['main_contractor', 'client']);
        $doc = $this->document(['uploaded_by' => $this->people['consultant']->id]);
        $page = fn () => Livewire::test(CdePage::class, ['record' => $this->project->getRouteKey()]);

        $this->as('admin');
        $page()->call('updateDocumentStatus', $doc->id, 'approved');
        $this->assertSame('wip', $doc->fresh()->status);
        $this->review()->submit($doc, $this->as('consultant'));
        $this->as('admin');
        $page()->call('updateDocumentStatus', $doc->id, 'archived');
        $this->assertSame('under_review', $doc->fresh()->status);

        // API: approving works for the step's own people only.
        $url = "/api/v1/projects/{$this->project->getRouteKey()}/documents";
        $this->actingAs($this->people['client'], 'sanctum')->postJson("{$url}/{$doc->id}/approve")->assertStatus(404);
        $this->actingAs($this->people['main_contractor'], 'sanctum')->postJson("{$url}/{$doc->id}/approve")->assertOk()->assertJsonPath('data.status', 'under_review');
        $this->actingAs($this->people['main_contractor'], 'sanctum')->postJson("{$url}/{$doc->id}/approve")->assertForbidden();
        $create = fn (string $status) => $this->actingAs($this->people['main_contractor'], 'sanctum')->postJson($url, ['document_number' => "N-{$status}", 'title' => 'Ready made', 'status' => $status,
            'cde_folder_id' => $doc->cde_folder_id]);
        $create('approved')->assertForbidden();
        $new = $create('under_review')->assertCreated()->json('data.id');
        $this->assertNotNull(CdeDocument::withoutGlobalScopes()->find($new)->openReview, 'starts at the first step');
        // A reviewer cannot register a document as approved past the workflow; whoever runs the project can.
        $this->assertSame('under_review', $this->review()->startingStatus($this->project, 'civil', 'approved', $this->people['consultant']));
        $this->assertSame('approved', $this->review()->startingStatus($this->project, 'civil', 'approved', $this->people['admin']));
    }

    public function test_a_new_file_stops_the_review(): void
    {
        $this->workflow();
        $doc = $this->document();
        $this->review()->submit($doc, $this->as('main_contractor'));
        $this->as('admin');
        Livewire::test(CdePage::class, ['record' => $this->project->getRouteKey()])
            ->callAction('uploadVersion', ['file' => UploadedFile::fake()->createWithContent('b.txt', 'New'), 'revision' => 'P02', 'notes' => 'Changed'], ['doc' => $doc->id])->assertHasNoActionErrors();
        $doc = CdeDocument::withoutGlobalScopes()->find($doc->id);
        $this->assertSame(['draft', null], [$doc->status, $doc->openReview]);
        $this->assertSame('cancelled', $doc->reviews()->first()->status);
    }

    public function test_the_page_submits_approves_returns_and_takes_back(): void
    {
        $this->workflow([], ['main_contractor', 'main_contractor']);
        $doc = $this->document(['uploaded_by' => $this->people['consultant']->id]);
        $page = fn () => Livewire::test(CdePage::class, ['record' => $this->project->getRouteKey()])->call('openDrawer', $doc->id);
        $status = fn () => CdeDocument::withoutGlobalScopes()->find($doc->id)->status;

        $this->as('consultant');
        $page()->assertSee('Submit for review')->assertDontSee('Return for changes')->callAction('submitReview', ['note' => 'x'], ['doc' => $doc->id]);
        $this->assertSame('under_review', $status());
        $page()->assertSee('Take back')->call('withdrawReview', $doc->id);
        $this->assertSame('draft', $status());
        $page()->callAction('submitReview', [], ['doc' => $doc->id]);

        $this->as('main_contractor');
        $page()->assertSee('Return for changes')->callAction('approveReview', [], ['doc' => $doc->id]);
        $page()->callAction('returnReview', ['reason' => ''], ['doc' => $doc->id])->assertHasActionErrors(['reason']);
        $page()->callAction('returnReview', ['reason' => 'Too thin'], ['doc' => $doc->id]);
        $this->assertSame('revision', $status());
        $this->as('subcontractor');
        $page()->callAction('approveReview', [], ['doc' => $doc->id]);
        $this->assertSame('revision', $status());
    }

    public function test_drawings_follow_the_same_steps(): void
    {
        $this->workflow(['registers' => ['drawings']]);
        $drawing = Drawing::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'drawing_number' => 'A-1', 'title' => 'Plan',
            'discipline' => 'civil', 'status' => 'wip', 'current_revision' => 'A', 'drawn_by' => $this->people['main_contractor']->id]);
        $this->review()->submit($drawing, $this->as('main_contractor'));
        $this->assertSame('for_review', $drawing->status);
        $this->refused(fn () => $this->review()->approve($drawing, $this->as('client')));
        $this->review()->approve($drawing, $this->as('consultant'));
        $this->review()->approve($drawing, $this->as('client'));
        $this->assertSame(['approved', $this->people['client']->id], [$drawing->status, (int) $drawing->approved_by]);
    }

    public function test_overdue_steps_are_reminded_once_a_day(): void
    {
        $this->workflow();
        $doc = $this->document();
        $this->review()->submit($doc, $this->as('main_contractor'));
        $doc->openReview->update(['due_date' => today()->subDay()]);
        $before = $this->people['consultant']->notifications()->count();
        $this->review()->remindOverdue();
        $this->review()->remindOverdue();
        $this->assertSame($before + 1, $this->people['consultant']->notifications()->count());
    }

    public function test_only_company_admins_set_workflows_and_the_form_saves_them(): void
    {
        Livewire::test(CreateWorkflowTemplate::class)->assertOk()
            ->assertFormSet(['module_type' => 'Document'])
            ->fillForm(['name' => 'Design', 'settings' => ['registers' => ['documents'], 'projects' => [$this->project->id], 'disciplines' => ['civil'], 'self_approval' => false],
                'steps' => [
                    ['name' => 'Check', 'approver_type' => 'user', 'assigned_user_id' => $this->people['main_contractor']->id, 'days' => 3],
                    ['name' => 'Approve', 'approver_type' => 'party', 'approver_party' => 'client', 'days' => null],
                ]])
            ->call('create')->assertHasNoFormErrors();
        $workflow = WorkflowTemplate::where('name', 'Design')->firstOrFail();
        $this->assertSame([['Check', 1, 'user', 3], ['Approve', 2, 'party', null]], array_map(fn ($s) => [$s['name'], $s['step_sequence'], $s['approver_type'], $s['days']], \App\Models\WorkflowInstance::snapshot($workflow)));
        $this->assertSame('Design', $this->review()->workflowFor($this->document())->name);

        // Changing who approves leaves nothing of the earlier choice behind.
        $edit = Livewire::test(EditWorkflowTemplate::class, ['record' => $workflow->getRouteKey()])->assertOk();
        $key = array_key_first($edit->get('data.steps'));
        $edit->set("data.steps.{$key}.approver_type", 'party')->set("data.steps.{$key}.approver_party", 'consultant')->call('save')->assertHasNoFormErrors();
        $step = $workflow->steps()->first();
        $this->assertSame(['party', 'consultant', null], [$step->approver_type, $step->approver_party, $step->assigned_user_id]);

        foreach (['main_contractor', 'consultant', 'client'] as $who) {
            $this->as($who);
            $this->assertFalse(WorkflowTemplateResource::canAccess());
        }
    }

    public function test_archiving_a_draft_is_no_way_around_the_steps(): void
    {
        $this->workflow();
        $this->as('admin');
        foreach (['approved', 'published', 'revision', 'under_review'] as $status) {
            $doc = $this->document();
            $page = Livewire::test(CdePage::class, ['record' => $this->project->getRouteKey()])->call('updateDocumentStatus', $doc->id, 'archived');
            $this->assertSame('archived', $doc->fresh()->status);
            $page->call('updateDocumentStatus', $doc->id, $status);
            $this->assertSame('archived', $doc->fresh()->status, "archived to {$status}");
        }
        $old = $this->document(['status' => 'approved']);
        $page->call('updateDocumentStatus', $old->id, 'under_review');
        $this->assertSame('approved', $old->fresh()->status);
        $page->call('updateDocumentStatus', $old->id, 'published');
        $this->assertSame('published', $old->fresh()->status);
    }

    public function test_whoever_supplied_the_present_revision_does_not_approve_it(): void
    {
        $this->workflow([], ['consultant']);
        $doc = $this->document();
        $this->as('admin');
        $page = Livewire::test(CdePage::class, ['record' => $this->project->getRouteKey()]);
        (new \ReflectionMethod($page->instance(), 'saveRevision'))->invoke($page->instance(), $doc->id, 'P02', 'New levels', 'documents/new-levels.pdf');
        $this->as('main_contractor');
        (new \ReflectionMethod($page->instance(), 'saveRevision'))->invoke($page->instance(), $doc->id, 'P03', 'Number only');
        $this->assertSame($this->people['admin']->id, (int) $doc->fresh()->revised_by);
        $doc = $doc->fresh();
        $this->review()->submit($doc, $this->as('main_contractor'));
        $this->refused(fn () => $this->review()->approve($doc, $this->as('admin')));
        $this->review()->approve($doc, $this->as('consultant'));
        $this->assertSame('approved', $doc->fresh()->status);

        $drawing = Drawing::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'drawing_number' => 'A-'.uniqid(), 'title' => 'Plan',
            'discipline' => 'civil', 'status' => 'wip', 'drawn_by' => $this->people['main_contractor']->id]);
        $this->as('admin');
        $drawing->addRevision(['revision_code' => 'B']);
        $this->review()->submit($drawing, $this->as('main_contractor'));
        $this->refused(fn () => $this->review()->approve($drawing, $this->as('admin')));
    }

    public function test_an_unknown_discipline_does_not_avoid_a_workflow(): void
    {
        $this->workflow(['disciplines' => ['structural']]);
        foreach (['structural' => true, ' Structural' => true, 'Strctural' => true, 'civil' => false, '' => false] as $discipline => $applies) {
            $this->assertSame($applies, $this->review()->workflowFor($this->document(['discipline' => $discipline])) !== null, "'{$discipline}'");
        }
    }
}
