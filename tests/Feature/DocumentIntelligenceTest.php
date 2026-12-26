<?php

namespace Tests\Feature;

use App\Filament\App\Pages\AiAssistant;
use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\CdePage;
use App\Models\AiConversation;
use App\Models\CdeDocument;
use App\Models\CdeDocumentIndex;
use App\Models\CdeDocumentPage;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiUnavailable;
use App\Services\Ai\AnswerFormatter;
use App\Services\Ai\AssistantTools;
use App\Services\Ai\DocumentInsight;
use App\Services\Ai\ProjectAssistant;
use App\Services\Documents\DocumentIndexer;
use App\Services\Documents\TextExtractor;
use App\Services\DocumentStorage;
use App\Support\StoragePath;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Reading files, searching in them, versions, and what the AI may look at. */
class DocumentIntelligenceTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $admin;

    private CdeProject $project;

    private CdeProject $closed;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DocumentStorage::DISK);
        Storage::fake(DocumentStorage::LEGACY_DISK);
        Http::preventStrayRequests();
        config(['services.gemini.key' => 'secret-key', 'services.gemini.model' => 'gemini-flash-latest']);
        Filament::setCurrentPanel('app');

        $s = uniqid();
        $this->company = Company::create(['name' => "Doc {$s}", 'slug' => "doc-{$s}", 'is_active' => true]);
        $this->admin = $this->user('company_admin');
        foreach (['project' => 'Bridge', 'closed' => 'Secret tower'] as $property => $name) {
            $this->{$property} = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => $name, 'code' => 'BR'.$property, 'status' => 'active']);
            foreach (['cde', 'task_workflow', 'core', 'sheq'] as $module) {
                $this->company->enableModule($module);
                $this->{$property}->enableModule($module);
            }
            CdeFolder::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->{$property}->id, 'name' => 'Contracts']);
        }
        $this->actingAs($this->admin);
    }

    private function user(string $type): User
    {
        return User::create(['name' => $type, 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id,
            'user_type' => $type, 'is_active' => true, 'email_verified_at' => now(), 'bypass_2fa' => true])->fresh();
    }

    /** Staff who are on the bridge only. */
    private function staff(string $type = 'member', ?int $party = null): User
    {
        $user = $this->user($type);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $user->id, 'role' => 'member', 'project_party_id' => $party]);
        \App\Services\ProjectVisibility::forget();

        return $user;
    }

    private function document(string $text, array $data = [], ?CdeProject $project = null): CdeDocument
    {
        $project ??= $this->project;
        $path = StoragePath::documents($project).'/'.uniqid().'.txt';
        Storage::disk(DocumentStorage::DISK)->put($path, $text);

        return CdeDocument::withoutGlobalScopes()->create($data + ['company_id' => $this->company->id, 'cde_project_id' => $project->id, 'title' => 'Conditions of contract',
            'cde_folder_id' => CdeFolder::withoutGlobalScopes()->where('cde_project_id', $project->id)->value('id'),
            'document_number' => 'D-'.uniqid(), 'status' => 'wip', 'revision' => 'P01', 'file_path' => $path, 'file_type' => 'txt', 'uploaded_by' => $this->admin->id]);
    }

    private function page()
    {
        return Livewire::test(CdePage::class, ['record' => $this->project->getRouteKey()]);
    }

    private function answers(array ...$parts): void
    {
        Http::fake(['*' => Http::sequence(array_map(fn ($p) => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => $p]]], 'usageMetadata' => ['totalTokenCount' => 10]]), $parts))]);
    }

    // ─── Reading files ───────────────────────────────────────────

    public function test_text_is_read_from_office_pdf_and_text_files(): void
    {
        $extractor = new TextExtractor;
        $file = tempnam(sys_get_temp_dir(), 'x');

        $zip = new \ZipArchive;
        $zip->open($file, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="w"><w:p><w:r><w:t>Retention &amp; release</w:t></w:r></w:p><w:p><w:r><w:t>Five percent</w:t></w:r></w:p></w:document>');
        $zip->close();
        $this->assertSame([1 => "Retention & release\nFive percent"], $extractor->pages($file, 'docx'));

        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $book->getActiveSheet()->fromArray([['Item', 'Rate'], ['Concrete C25/30', 450]]);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);
        $this->assertStringContainsString('Concrete C25/30 | 450', $extractor->pages($file, 'xlsx')[1]);

        file_put_contents($file, str_repeat("A line of text\n", 500));
        $this->assertGreaterThan(2, count($extractor->pages($file, 'txt')));

        if (trim((string) shell_exec('command -v pdftotext'))) {
            file_put_contents($file, "%PDF-1.1\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n4 0 obj<</Length 44>>stream\nBT /F1 18 Tf 20 100 Td (Defects period) Tj ET\nendstream endobj\n5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>");
            $this->assertSame([1 => 'Defects period'], $extractor->pages($file, 'pdf'));
        }
        unlink($file);
    }

    public function test_a_file_is_read_on_upload_and_again_when_it_is_replaced(): void
    {
        $doc = $this->document('Retention is five percent');
        $this->assertSame('ready', CdeDocumentIndex::where('cde_document_id', $doc->id)->value('status'));
        CdeDocumentIndex::where('cde_document_id', $doc->id)->update(['insight' => ['summary' => ['old']]]);

        $path = StoragePath::documents($this->project).'/new.txt';
        Storage::disk(DocumentStorage::DISK)->put($path, 'Retention is ten percent');
        $doc->update(['file_path' => $path]);
        $this->assertSame(['Retention is ten percent'], CdeDocumentPage::where('cde_document_id', $doc->id)->pluck('content')->all());
        $this->assertNull(CdeDocumentIndex::where('cde_document_id', $doc->id)->first()->insight, 'the old summary is gone');

        $this->assertSame('unsupported', app(DocumentIndexer::class)->index($this->document('x', ['file_type' => 'dwg']))->status);
        $this->assertSame('missing', app(DocumentIndexer::class)->index($this->document('x', ['file_path' => 'nowhere.pdf']))->status);
        $this->assertSame('failed', app(DocumentIndexer::class)->index($this->document('not a pdf', ['file_type' => 'docx']))->status);

        CdeDocumentIndex::where('cde_document_id', $doc->id)->delete();
        $this->artisan('documents:index')->assertSuccessful();
        $this->assertSame('ready', CdeDocumentIndex::where('cde_document_id', $doc->id)->value('status'));
    }

    // ─── Documents page ──────────────────────────────────────────

    public function test_search_looks_inside_files_across_the_project_only(): void
    {
        $other = CdeFolder::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => 'Elsewhere']);
        $doc = $this->document('The Defects Notification Period is 365 days.', ['cde_folder_id' => $other->id]);
        $this->document('Nothing of interest', ['title' => 'Other']);
        $this->document('Defects Notification Period in the tower', [], $this->closed);

        $page = $this->page()->set('searchDoc', 'defects period');
        $this->assertSame([$doc->id], $page->instance()->getDocuments()->pluck('id')->all());
        $page->assertSee('Page 1:')->assertSee('The Defects Notification Period is 365 days.');
        $this->assertSame([], $page->set('searchDoc', '100%_')->instance()->getDocuments()->pluck('id')->all(), 'signs are not wildcards');
    }

    public function test_several_files_are_uploaded_and_numbered_at_once(): void
    {
        $page = $this->page();
        $page->callAction('uploadDocument', ['file' => [UploadedFile::fake()->createWithContent('Method_statement.txt', 'Pour in lifts'), UploadedFile::fake()->createWithContent('Test plan.txt', 'Cube tests')], 'status' => 'wip'])
            ->assertHasNoActionErrors();
        $documents = CdeDocument::where('cde_project_id', $this->project->id)->orderBy('id')->get();
        $this->assertSame(['Method statement', 'Test plan'], $documents->pluck('title')->sort()->values()->all());
        $this->assertSame(['BRPROJECT-GEN-DOC-001', 'BRPROJECT-GEN-DOC-002'], $documents->pluck('document_number')->all());

        $page->callAction('uploadDocument', ['file' => [UploadedFile::fake()->createWithContent('a.txt', 'a')], 'document_number' => 'BRPROJECT-GEN-DOC-001'])
            ->assertHasActionErrors(['document_number']);
    }

    public function test_a_new_version_replaces_the_file_keeps_the_old_one_and_needs_a_new_approval(): void
    {
        $doc = $this->document('First issue');
        $first = $doc->file_path;
        $doc->update(['status' => 'approved']);
        $this->assertTrue($doc->fresh()->isLocked());
        $this->assertNotNull($doc->fresh()->approved_by);

        $this->page()->callAction('uploadVersion', ['file' => UploadedFile::fake()->createWithContent('b.txt', 'Second issue'), 'revision' => 'P02', 'notes' => 'Client comments'], ['doc' => $doc->id])
            ->assertHasNoActionErrors();
        $now = $doc->fresh();
        $this->assertSame(['P02', 'revision', null, null], [$now->revision, $now->status, $now->approved_by, $now->locked_at]);
        $this->assertNotSame($first, $now->file_path);
        $version = $now->versions()->first();
        $this->assertSame([$first, 'P01'], [$version->file_path, $version->version_number]);

        $this->assertSame('Second issue', $this->get(route('cde-files.show', $doc->id))->assertOk()->streamedContent());
        $this->assertSame('First issue', $this->get(route('cde-files.show', [$doc->id, $version->id]))->assertOk()->streamedContent());
    }

    public function test_a_document_approved_before_locking_existed_still_needs_a_new_approval(): void
    {
        $doc = $this->document('First issue');
        DB::table('cde_documents')->where('id', $doc->id)->update(['status' => 'S4', 'locked_at' => null, 'approved_by' => $this->admin->id]);

        $this->page()->callAction('uploadVersion', ['file' => UploadedFile::fake()->createWithContent('b.txt', 'Second issue'), 'revision' => 'P02', 'notes' => 'Changed'], ['doc' => $doc->id]);
        $this->assertSame(['P02', 'revision', null], [$doc->fresh()->revision, $doc->fresh()->status, $doc->fresh()->approved_by]);
    }

    public function test_staff_placed_in_a_party_follow_its_right_to_earlier_versions(): void
    {
        $doc = $this->document('Issued', ['status' => 'approved']);
        $party = fn (string $role) => \App\Models\ProjectParty::withoutGlobalScopes()->create(['cde_project_id' => $this->project->id, 'company_id' => $this->company->id, 'role' => $role, 'name' => $role])->id;
        $sees = fn (User $user) => \App\Http\Controllers\CdeFileController::seesVersions($user, $doc);

        $this->assertFalse($sees($this->staff('member', $party('subcontractor'))));
        $this->assertTrue($sees($this->staff('member', $party('consultant'))));
        $this->assertTrue($sees($this->staff()));
        $this->assertTrue($sees($this->admin));
    }

    public function test_a_file_that_unpacks_to_too_much_is_refused_and_not_tried_again(): void
    {
        $path = StoragePath::documents($this->project).'/big.xlsx';
        Storage::disk(DocumentStorage::DISK)->put($path, '');
        $zip = new \ZipArchive;
        $zip->open(DocumentStorage::absolutePath($path), \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat(' ', 41_000_000));
        $zip->close();
        $this->assertLessThan(100_000, filesize(DocumentStorage::absolutePath($path)));

        $doc = $this->document('x');
        $doc->update(['file_path' => $path, 'file_type' => 'xlsx']);
        $this->assertSame('failed', app(DocumentIndexer::class)->index($doc)->status);
        $this->assertFalse(DocumentIndexer::waiting()->whereKey($doc->id)->exists());
    }

    public function test_only_real_spreadsheets_are_opened_as_spreadsheets(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sheet');
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $book->getActiveSheet()->setCellValue('A1', 'Old format');
        \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xls')->save($file);
        $this->assertStringContainsString('Old format', app(TextExtractor::class)->pages($file, 'xls')[1]);

        $gnumeric = '<?xml version="1.0"?><gnm:Workbook xmlns:gnm="http://www.gnumeric.org/v10.dtd"></gnm:Workbook>';
        foreach ([gzencode($gnumeric), '<html><table><tr><td>x</td></tr></table></html>', ''] as $content) {
            file_put_contents($file, $content);
            try {
                app(TextExtractor::class)->pages($file, 'xlsx');
                $this->fail('opened something that is not a spreadsheet');
            } catch (\RuntimeException $e) {
                $this->assertSame('Not a readable spreadsheet.', $e->getMessage());
            }
        }
        unlink($file);
    }

    public function test_a_form_cannot_take_over_a_file_that_is_already_stored(): void
    {
        $theirs = $this->document('Tower secrets', [], $this->closed);
        $ours = $this->document('Ours');
        $page = $this->page();
        $check = new \ReflectionMethod(CdePage::class, 'justUploaded');
        foreach ([$theirs->file_path, $ours->file_path, StoragePath::documents($this->project).'/../../x', '/etc/passwd'] as $path) {
            try {
                $check->invoke($page->instance(), $path);
                $this->fail("accepted {$path}");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
    }

    public function test_files_open_only_for_people_who_may_see_the_document(): void
    {
        $ours = $this->document('Ours');
        $theirs = $this->document('Theirs', [], $this->closed);
        $html = $this->document('<script>alert(1)</script>', ['file_type' => 'html']);

        $this->actingAs($this->staff());
        $response = $this->get(route('cde-files.show', $ours->id))->assertOk();
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('cde-files.show', $html->id))->headers->get('Content-Disposition'));
        $this->get(route('cde-files.show', $theirs->id))->assertForbidden();

        $party = \App\Models\ProjectParty::withoutGlobalScopes()->create(['cde_project_id' => $this->project->id, 'company_id' => $this->company->id, 'role' => 'subcontractor', 'name' => 'Sub']);
        $this->actingAs($this->staff('external', $party->id));
        $this->assertContains($this->get(route('cde-files.show', $ours->id))->status(), [403, 404], 'a draft that is not theirs');
    }

    public function test_a_new_project_gets_folders_but_no_made_up_documents(): void
    {
        CdeFolder::where('cde_project_id', $this->project->id)->delete();
        $this->page()->assertOk();
        $this->assertGreaterThan(3, CdeFolder::where('cde_project_id', $this->project->id)->count());
        $this->assertSame(0, CdeDocument::where('cde_project_id', $this->project->id)->count());
    }

    // ─── What the AI may look at ─────────────────────────────────

    public function test_contents_reach_the_ai_only_when_the_company_allows_it(): void
    {
        $doc = $this->document('Liquidated damages are 5000 per day');
        $tools = new AssistantTools($this->admin->fresh());
        $this->assertNotContains('read_document', array_column($tools->declarations(), 'name'));
        $this->assertArrayHasKey('error', $tools->call('read_document', ['document_id' => $doc->id]));
        $this->assertStringNotContainsString('5000', json_encode($tools->call('find_documents', ['words' => 'conditions damages'])));
        try {
            app(DocumentInsight::class)->make($this->admin->fresh(), $doc);
            $this->fail('summarised without permission');
        } catch (AiUnavailable) {
            Http::assertNothingSent();
        }

        Livewire::test(AiAssistant::class)->callAction('documentReading');
        $tools = new AssistantTools($this->admin->fresh());
        $this->assertStringContainsString('5000 per day', json_encode($tools->call('read_document', ['document_id' => $doc->id])));
        $found = $tools->call('find_documents', ['words' => 'damages per day'])['documents'][0];
        $this->assertSame([$doc->id, "[D{$doc->id} p.1]"], [$found['document_id'], $found['cite_as']]);

        $this->actingAs($this->staff());
        Livewire::test(AiAssistant::class)->assertActionHidden('documentReading');
    }

    public function test_every_tool_stays_inside_what_the_person_can_open(): void
    {
        $this->company->forceFill(['ai_reads_documents' => true])->save();
        $ours = $this->document('Shared words ours');
        $theirs = $this->document('Shared words theirs', [], $this->closed);
        foreach ([[$this->project, 'Ours'], [$this->closed, 'Theirs']] as [$project, $title]) {
            Task::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $project->id, 'title' => $title, 'status' => 'to_do', 'priority' => 'low', 'due_date' => today()->subDay()]);
        }

        $staff = $this->staff();
        $this->actingAs($staff);
        $tools = new AssistantTools($staff);
        $said = json_encode([$tools->call('list_projects', []), $tools->call('find_documents', ['words' => 'shared words']), $tools->call('list_records', ['kind' => 'task', 'overdue_only' => true])]);
        $this->assertStringContainsString('Ours', $said);
        $this->assertStringNotContainsString('Theirs', $said);
        $this->assertStringNotContainsString('Secret tower', $said);
        foreach (['read_document' => ['document_id' => $theirs->id], 'project_overview' => ['project_id' => $this->closed->id], 'list_records' => ['kind' => 'task', 'project_id' => $this->closed->id],
            'contracts_and_quantities' => ['project_id' => $this->closed->id], 'list_tenders' => [], 'drop_tables' => []] as $tool => $arguments) {
            $this->assertArrayHasKey('error', $tools->call($tool, $arguments), $tool);
        }

        $this->actingAs($this->admin);
        $all = new AssistantTools($this->admin->fresh());
        foreach (['task', 'milestone', 'rfi', 'submittal', 'ncr', 'incident', 'inspection', 'snag', 'site_diary'] as $kind) {
            $this->assertArrayHasKey('total', $all->call('list_records', ['kind' => $kind, 'open_only' => true, 'overdue_only' => true, 'text' => 'a']), $kind);
        }
        $this->assertSame(1, $all->call('project_overview', ['project_id' => $this->closed->id])['task']['overdue']);
    }

    public function test_the_assistant_looks_things_up_and_remembers_the_conversation(): void
    {
        $this->answers([['functionCall' => ['name' => 'list_projects', 'args' => (object) []], 'thoughtSignature' => 'abc']], [['text' => 'You have two projects.']], [['text' => 'The bridge.']]);
        $page = Livewire::test(AiAssistant::class)->set('chatQuestion', 'How many projects?')->call('askChat')->assertSee('You have two projects.')->assertSet('chatQuestion', '');

        $sent = Http::recorded()->map(fn ($pair) => $pair[0]);
        $this->assertStringNotContainsString('secret-key', $sent[0]->url(), 'the key is not in the address, where it would be logged');
        $this->assertStringContainsString('"args":{},"', str_replace('"args":{}}', '"args":{},"', $sent[1]->body()));
        $this->assertStringContainsString('"thoughtSignature":"abc"', $sent[1]->body(), 'sent back unchanged');
        $this->assertStringContainsString('Secret tower', $sent[1]->body());

        $page->set('chatQuestion', 'Which one is first?')->call('askChat')->assertSee('The bridge.');
        $this->assertStringContainsString('How many projects?', Http::recorded()->last()[0]->body());

        $id = AiConversation::where('user_id', $this->admin->id)->sole()->id;
        $this->actingAs($this->user('company_admin'));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(AiAssistant::class)->call('openConversation', $id);
    }

    public function test_another_model_answers_when_the_first_cannot_and_problems_are_explained(): void
    {
        Http::fake(['*gemini-flash-latest*' => Http::response(['error' => ['message' => 'gone']], 404), '*flash-lite-latest*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'thinking', 'thought' => true], ['text' => 'Hello']]]]]])]);
        $this->assertSame('Hello', app(AiClient::class)->text('Hi'));
        $this->assertSame('Hello', app(AiClient::class)->text('Hi'));
        Http::assertSentCount(3); // the one that failed is not asked first again
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response([], 429)]);
        Livewire::test(AiAssistant::class)->set('chatQuestion', 'Hi')->call('askChat')->assertSee('reached its limit')->assertSet('chatQuestion', 'Hi');

        for ($i = 0; $i < ProjectAssistant::QUESTIONS_PER_HOUR; $i++) {
            \Illuminate\Support\Facades\RateLimiter::hit('ai:'.$this->admin->id, 3600);
        }
        Livewire::test(AiAssistant::class)->set('chatQuestion', 'Hi')->call('askChat')->assertSee('a lot of questions');
    }

    public function test_answers_cannot_run_or_link_anything_but_documents_the_reader_can_open(): void
    {
        $ours = $this->document('a', ['title' => 'Our "plan"', 'document_number' => 'OURS-1']);
        $theirs = $this->document('b', ['title' => 'Tower plan', 'document_number' => 'TOWER-1'], $this->closed);
        $this->actingAs($this->staff());

        $html = (string) AnswerFormatter::html("**Yes** <img src=x onerror=alert(1)> ![x](https://evil.test/?q=secret) [click](https://evil.test) [a](javascript:alert(1)) [D{$ours->id} p.3; D{$theirs->id} p.2] [D999999]");
        $this->assertStringContainsString('<strong>Yes</strong>', $html);
        $this->assertStringContainsString('OURS-1 p.3</a>', $html);
        $this->assertSame(1, substr_count($html, '<a '));
        foreach (['<img', 'href="https://evil', 'javascript:', 'TOWER-1', 'Tower plan', 'D999999'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_a_summary_is_kept_in_a_known_shape_and_shown_as_text(): void
    {
        $this->company->forceFill(['ai_reads_documents' => true])->save();
        $doc = $this->document('Completion by 1 June. Damages 5000 per day.');
        $this->answers([['text' => json_encode(['summary' => ['<b>Completion</b> date'], 'dates' => [['date' => '1 June', 'what' => 'Completion', 'page' => 1], 'junk'], 'extra' => 'x'])]], [['text' => "It is 5000 [D{$doc->id} p.1]."]]);

        $page = $this->page()->call('openDrawer', $doc->id, 'ai')->call('summariseDocument')->assertSee('1 June:')->assertSee('<b>Completion</b> date')->assertDontSeeHtml('<b>Completion</b>');
        $this->assertSame(['summary', 'clauses', 'dates', 'obligations', 'watch', 'read_to_page'], array_keys(CdeDocumentIndex::where('cde_document_id', $doc->id)->first()->insight));
        $page->set('documentQuestion', 'How much are damages?')->call('askDocument')->assertSee('It is 5000');
        foreach (['preview', 'attributes', 'versions', 'comments', 'audit'] as $tab) {
            $page->set('drawerTab', $tab)->assertOk();
        }
    }
}
