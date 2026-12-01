<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\CdePage;
use App\Models\CdeDocument;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectModuleAccess;
use App\Models\Rfi;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * TENANT ISOLATION — cross-company leakage tests.
 *
 * Guardrails for the BelongsToCompany global scope and the project-scoped
 * CDE page actions. Every rule here encodes a real incident class (IDOR):
 * if one starts failing, another company's data is reachable.
 */
class TenantIsolationTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $companyA;

    protected Company $companyB;

    protected User $userA;

    protected User $userB;

    protected CdeProject $projectA;

    protected CdeProject $projectB;

    protected CdeFolder $folderA;

    protected CdeDocument $documentA;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = uniqid();

        $this->companyA = Company::create([
            'name' => "Tenancy A {$suffix}",
            'code' => "TA{$suffix}",
            'status' => 'active',
        ]);

        $this->userA = User::create([
            'name' => 'Tenant A Engineer',
            'email' => "a_engineer_{$suffix}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->companyA->id,
            'user_type' => 'company_admin',
            'is_active' => true,
        ]);

        $this->projectA = CdeProject::create([
            'name' => "Tenant A Project {$suffix}",
            'code' => "TAP{$suffix}",
            'company_id' => $this->companyA->id,
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $this->companyB = Company::create([
            'name' => "Tenancy B {$suffix}",
            'code' => "TB{$suffix}",
            'status' => 'active',
        ]);

        $this->userB = User::create([
            'name' => 'Tenant B Engineer',
            'email' => "b_engineer_{$suffix}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->companyB->id,
            'user_type' => 'company_admin',
            'is_active' => true,
        ]);

        $this->projectB = CdeProject::create([
            'name' => "Tenant B Project {$suffix}",
            'code' => "TBP{$suffix}",
            'company_id' => $this->companyB->id,
            'status' => 'active',
            'created_by' => $this->userB->id,
        ]);

        $this->folderA = CdeFolder::create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'name' => 'Tenant A Folder',
            'created_by' => $this->userA->id,
        ]);

        $this->documentA = CdeDocument::create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'cde_folder_id' => $this->folderA->id,
            'title' => 'Tenant A Sensitive Drawing',
            'document_number' => "TA-DOC-{$suffix}",
            'status' => 'S0',
            'revision' => 'P01',
        ]);

        Rfi::create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'rfi_number' => "RFI-{$suffix}",
            'subject' => 'Tenant A internal question',
            'question' => 'Confidential coordination question',
            'priority' => 'medium',
            'raised_by' => $this->userA->id,
            'status' => 'open',
        ]);
    }

    protected function makeSuperAdmin(): User
    {
        return User::create([
            'name' => 'Platform Super Admin',
            'email' => 'super_'.uniqid().'@test.com',
            'password' => bcrypt('secret'),
            'company_id' => null,
            'user_type' => 'super_admin',
            'is_active' => true,
        ]);
    }

    // ── Model-level isolation (web session guard) ─────────────────────

    public function test_tenant_user_cannot_read_other_companies_documents(): void
    {
        $this->actingAs($this->userB);

        $this->assertNull(
            CdeDocument::find($this->documentA->id),
            'Tenant B must not be able to find tenant A documents by id.'
        );
        $this->assertSame(0, CdeDocument::count(), 'Tenant B must see zero documents.');
        $this->assertSame(0, CdeProject::where('id', $this->projectA->id)->count());
        $this->assertSame(0, CdeFolder::where('id', $this->folderA->id)->count());
        $this->assertSame(0, Rfi::count());
    }

    public function test_tenant_user_sees_own_companies_records(): void
    {
        $this->actingAs($this->userA);

        $this->assertSame(1, CdeDocument::count());
        $this->assertSame(1, CdeProject::count());
        $this->assertSame(1, CdeFolder::count());
        $this->assertSame(1, Rfi::count());
    }

    public function test_super_admin_bypasses_the_company_scope(): void
    {
        $this->actingAs($this->makeSuperAdmin());

        $this->assertSame(1, CdeDocument::count());
        $this->assertSame(2, CdeProject::count());
        $this->assertSame(2, Company::count());
    }

    public function test_authenticated_user_without_company_sees_nothing(): void
    {
        $orphan = User::create([
            'name' => 'Orphaned Account',
            'email' => 'orphan_'.uniqid().'@test.com',
            'password' => bcrypt('secret'),
            'company_id' => null,
            'user_type' => 'member',
            'is_active' => true,
        ]);

        $this->actingAs($orphan);

        // `whereRaw('1 = 0')` fail-closed path of the global scope.
        $this->assertSame(0, CdeProject::count());
        $this->assertSame(0, CdeDocument::count());
    }

    // ── API isolation (Sanctum token guard — was a real gap) ──────────

    public function test_sanctum_api_user_is_scoped_to_their_company(): void
    {
        // Simulates a Bearer-token API request: the default `web` guard
        // has no session user, the acting user resolves via Sanctum.
        $this->actingAs($this->userB, 'sanctum');

        $this->assertNull(CdeDocument::find($this->documentA->id));
        $this->assertSame(0, CdeDocument::count());
        $this->assertSame(0, CdeProject::where('id', $this->projectA->id)->count());
    }

    // ── CDE page actions (forged cross-project ids) ────────────────────

    public function test_cde_page_download_rejects_cross_project_document_ids(): void
    {
        $this->actingAs($this->userB);

        $page = new CdePage;
        $page->record = $this->projectB;

        // Tenant A's document id forged onto tenant B's project page.
        $response = $page->downloadDocument($this->documentA->id);

        $this->assertNull(
            $response,
            'downloadDocument must not return a download for a foreign document id.'
        );
    }

    public function test_cde_page_drawer_rejects_cross_project_document_ids(): void
    {
        $this->actingAs($this->userB);

        $page = new CdePage;
        $page->record = $this->projectB;

        $page->openDrawer($this->documentA->id);

        $this->assertFalse($page->drawerOpen, 'The drawer must stay closed for foreign document ids.');
        $this->assertNull($page->selectedDocId);
    }

    public function test_cde_page_sharing_rejects_foreign_documents_users_and_permissions(): void
    {
        $this->actingAs($this->userB);

        $page = new CdePage;
        $page->record = $this->projectB;

        // Tampered Livewire property: share company A's document.
        $page->sharingDocumentId = $this->documentA->id;
        $page->shareWithUser($this->userB->id);

        // Public link for company A's document.
        $this->assertSame('', $page->generateShareLink($this->documentA->id));

        $this->assertSame(0, \App\Models\DocumentShare::where('cde_document_id', $this->documentA->id)->count());

        // Own document, but recipient from another company / bogus permission.
        $folderB = CdeFolder::create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB->id,
            'name' => 'B Folder',
            'created_by' => $this->userB->id,
        ]);
        $docB = CdeDocument::create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB->id,
            'cde_folder_id' => $folderB->id,
            'title' => 'B doc',
            'document_number' => 'B-'.uniqid(),
            'status' => 'S0',
            'revision' => 'P01',
        ]);
        $page->sharingDocumentId = $docB->id;
        $page->shareWithUser($this->userA->id);
        $page->shareWithUser($this->userB->id, 'owner');
        $this->assertSame('', $page->generateShareLink($docB->id, 'owner'));

        $this->assertSame(0, \App\Models\DocumentShare::where('cde_document_id', $docB->id)->count());

        // The legitimate path still works.
        $page->shareWithUser($this->userB->id, 'view');
        $this->assertSame(1, \App\Models\DocumentShare::where('cde_document_id', $docB->id)->count());
    }

    public function test_document_storage_refuses_traversal_and_internal_paths(): void
    {
        \Illuminate\Support\Facades\Storage::fake('documents');
        \Illuminate\Support\Facades\Storage::disk('documents')->put('livewire-tmp/secret.zip', 'x');
        \Illuminate\Support\Facades\Storage::disk('documents')->put('companies/1/a.pdf', 'x');

        $this->assertFalse(\App\Services\DocumentStorage::exists('livewire-tmp/secret.zip'));
        $this->assertFalse(\App\Services\DocumentStorage::exists('companies/1/../../.env'));
        $this->assertFalse(\App\Services\DocumentStorage::exists('/etc/passwd'));
        $this->assertNull(\App\Services\DocumentStorage::readStream('company-backups/1/x.zip'));
        $this->assertTrue(\App\Services\DocumentStorage::exists('companies/1/a.pdf'));
    }

    public function test_cde_page_get_selected_document_scopes_to_project(): void
    {
        $this->actingAs($this->userB);

        $page = new CdePage;
        $page->record = $this->projectB;
        $page->selectedDocId = $this->documentA->id;

        $this->assertNull(
            $page->getSelectedDocument(),
            'The detail drawer must never render a foreign document.'
        );
    }

    public function test_cde_page_folder_actions_scope_to_project(): void
    {
        $this->actingAs($this->userB);

        $page = new CdePage;
        $page->record = $this->projectB;

        // Tenant B must not touch tenant A folders through public actions:
        // the project-scoped lookup throws ModelNotFound for foreign ids.
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $page->openRenameFolderModal($this->folderA->id);
    }

    public function test_cde_page_own_project_still_works_after_hardening(): void
    {
        $this->actingAs($this->userA);

        $page = new CdePage;
        $page->record = $this->projectA;

        // Same public action against the tenant's OWN folder works.
        $page->openRenameFolderModal($this->folderA->id);
        $this->assertTrue($page->showRenameFolderModal);
        $this->assertSame($this->folderA->id, $page->renameFolderId);
    }

    // ── Creation auto-stamp + console context ──────────────────────────

    public function test_new_records_are_automatically_stamped_with_the_tenant_company(): void
    {
        $this->actingAs($this->userA);

        $doc = CdeDocument::create([
            'cde_project_id' => $this->projectA->id,
            'cde_folder_id' => $this->folderA->id,
            'title' => 'Auto-stamped document',
            'document_number' => 'AUTO-'.uniqid(),
            'status' => 'S0',
            'revision' => 'P01',
        ]);

        $this->assertSame($this->companyA->id, $doc->company_id);
    }

    public function test_console_context_is_unscoped_so_jobs_and_commands_work(): void
    {
        // No acting user — queue jobs, schedulers and artisan commands
        // must keep operating across all companies.
        $this->assertSame(2, CdeProject::count());
        $this->assertSame(1, CdeDocument::count());
        $this->assertNotNull(CdeDocument::find($this->documentA->id));
    }

    public function test_module_access_rows_are_company_scoped(): void
    {
        ProjectModuleAccess::create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'module_code' => 'cde',
            'is_enabled' => true,
        ]);

        $this->actingAs($this->userB);

        $this->assertSame(0, ProjectModuleAccess::count());
    }
}
