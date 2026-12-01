<?php

namespace Tests\Feature;

use App\Filament\App\Pages\CompanyBackups;
use App\Models\CdeDocument;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\CompanyBackup;
use App\Models\User;
use App\Services\CompanyBackup\CompanyBackupService;
use App\Services\CompanyBackup\CompanyRestoreService;
use App\Services\CompanyBackup\RestoreException;
use App\Services\CompanyBackup\TenantDataMap;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * Company self-service backup & restore.
 *
 * Core promises: a company's backup holds all of ITS records and files and
 * nothing of anyone else's; a restore rolls only that company back, keeps
 * every other company untouched, and refuses tampered or foreign archives.
 */
class CompanyBackupRestoreTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $companyA;

    protected Company $companyB;

    protected User $adminA;

    protected User $adminB;

    protected CdeProject $projectA;

    protected CdeDocument $docA;

    protected CdeDocument $docB;

    protected int $boqA;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        Storage::fake('public');
        Storage::fake('company_backups');

        $s = uniqid();

        [$this->companyA, $this->adminA] = $this->makeCompany("Backup A {$s}", "ba_{$s}");
        [$this->companyB, $this->adminB] = $this->makeCompany("Backup B {$s}", "bb_{$s}");

        $this->projectA = CdeProject::create(['name' => "A Project {$s}", 'code' => "AP{$s}", 'company_id' => $this->companyA->id, 'status' => 'active', 'created_by' => $this->adminA->id]);
        $projectB = CdeProject::create(['name' => "B Project {$s}", 'code' => "BP{$s}", 'company_id' => $this->companyB->id, 'status' => 'active', 'created_by' => $this->adminB->id]);

        $folderA = CdeFolder::create(['company_id' => $this->companyA->id, 'cde_project_id' => $this->projectA->id, 'name' => 'A Folder', 'created_by' => $this->adminA->id]);
        $folderB = CdeFolder::create(['company_id' => $this->companyB->id, 'cde_project_id' => $projectB->id, 'name' => 'B Folder', 'created_by' => $this->adminB->id]);

        // A: one file in the company folder, one in a shared legacy folder.
        $pathA = "companies/{$this->companyA->id}/projects/{$this->projectA->id}/documents/spec-{$s}.pdf";
        Storage::disk('documents')->put($pathA, 'A-SPEC-CONTENT');
        Storage::disk('public')->put("assets/images/legacy-{$s}.png", 'A-LEGACY-IMAGE');

        $this->docA = CdeDocument::create(['company_id' => $this->companyA->id, 'cde_project_id' => $this->projectA->id, 'cde_folder_id' => $folderA->id, 'title' => 'A Spec', 'document_number' => "A-{$s}", 'status' => 'S0', 'revision' => 'P01', 'file_path' => $pathA]);
        DB::table('assets')->insert(['company_id' => $this->companyA->id, 'name' => 'A Excavator', 'image' => "assets/images/legacy-{$s}.png", 'created_at' => now(), 'updated_at' => now()]);

        Storage::disk('documents')->put("companies/{$this->companyB->id}/secret-{$s}.pdf", 'B-SECRET');
        $this->docB = CdeDocument::create(['company_id' => $this->companyB->id, 'cde_project_id' => $projectB->id, 'cde_folder_id' => $folderB->id, 'title' => 'B Secret', 'document_number' => "B-{$s}", 'status' => 'S0', 'revision' => 'P01', 'file_path' => "companies/{$this->companyB->id}/secret-{$s}.pdf"]);

        // A child table (company_id inherited from its BOQ).
        $this->boqA = DB::table('boqs')->insertGetId(['company_id' => $this->companyA->id, 'cde_project_id' => $this->projectA->id, 'name' => 'A BOQ', 'boq_number' => "BOQ-{$s}", 'created_at' => now(), 'updated_at' => now()]);
        DB::table('boq_items')->insert(['company_id' => $this->companyA->id, 'boq_id' => $this->boqA, 'item_code' => '1.1', 'description' => 'Concrete', 'unit' => 'm3', 'quantity' => 10, 'unit_rate' => 100, 'amount' => 1000, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function makeCompany(string $name, string $email): array
    {
        $company = Company::create(['name' => $name, 'code' => strtoupper(substr(md5($name), 0, 8)), 'status' => 'active', 'is_active' => true]);
        $admin = User::create(['name' => "{$name} Admin", 'email' => "{$email}@test.com", 'password' => bcrypt('secret-pass'), 'company_id' => $company->id, 'user_type' => 'company_admin', 'is_active' => true]);

        return [$company, $admin];
    }

    protected function backup(Company $company): CompanyBackup
    {
        return app(CompanyBackupService::class)->create($company, CompanyBackup::TYPE_MANUAL, null);
    }

    protected function manifestOf(CompanyBackup $backup): array
    {
        $zip = new ZipArchive;
        $zip->open(Storage::disk($backup->disk)->path($backup->path));
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $manifest['_users'] = $zip->getFromName('data/users.jsonl');
        $zip->close();

        return $manifest;
    }

    public function test_child_tables_are_mapped_to_their_company(): void
    {
        $map = app(TenantDataMap::class);

        $this->assertTrue($map->owns('boq_items'));
        $this->assertTrue($map->owns('cde_document_versions'));
        $this->assertTrue($map->owns('lookahead_items'), 'tables without company_id are still resolved through their parents');
        $this->assertFalse($map->owns('billing_records'), 'billing must stay under platform control');
        $this->assertFalse($map->owns('users'), 'users are handled separately');
        $this->assertSame(1, $map->ownedQuery('boq_items', $this->companyA->id)->count());
        $this->assertSame(0, $map->ownedQuery('boq_items', $this->companyB->id)->count());
    }

    public function test_backup_contains_own_records_and_files_only(): void
    {
        $backup = $this->backup($this->companyA);
        $manifest = $this->manifestOf($backup);

        $this->assertSame(CompanyBackup::STATUS_COMPLETED, $backup->status);
        $this->assertSame(1, $manifest['tables']['cde_documents']['rows']);
        $this->assertSame(1, $manifest['tables']['boq_items']['rows']);

        $paths = array_column($manifest['files'], 'path');
        $this->assertContains($this->docA->file_path, $paths);
        $this->assertContains(DB::table('assets')->where('company_id', $this->companyA->id)->value('image'), $paths, 'legacy shared-folder uploads are included via their upload column');
        $this->assertNotContains($this->docB->file_path, $paths);

        // Password hashes and tokens never leave the platform.
        $this->assertStringNotContainsString('"password"', $manifest['_users']);
        $this->assertStringContainsString($this->adminA->email, $manifest['_users']);
        $this->assertStringNotContainsString($this->adminB->email, $manifest['_users']);
    }

    public function test_referencing_another_companys_file_does_not_pull_it_into_a_backup(): void
    {
        $folderA = DB::table('cde_folders')->where('company_id', $this->companyA->id)->value('id');

        // B owns files in shared legacy folders (referenced from B's upload columns).
        Storage::disk('public')->put('drawings/b-only.pdf', 'B-SHARED-DRAWING');
        Storage::disk('public')->put('assets/images/b-truck.png', 'B-TRUCK');
        DB::table('cde_documents')->where('id', $this->docB->id)->update(['file_path' => 'drawings/b-only.pdf']);
        DB::table('assets')->insert(['company_id' => $this->companyB->id, 'name' => 'B Truck', 'image' => 'assets/images/b-truck.png', 'created_at' => now(), 'updated_at' => now()]);

        // A points its OWN upload column at B's shared file (tampered form state).
        DB::table('assets')->insert(['company_id' => $this->companyA->id, 'name' => 'A Steal', 'image' => 'assets/images/b-truck.png', 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('documents')->put("companies/{$this->companyB->id}/other.pdf", 'B-PRIVATE');

        // A user in company A types B's paths into A's own records.
        foreach (["companies/{$this->companyB->id}/other.pdf", 'drawings/b-only.pdf', '.env', 'manual-images/x.png'] as $i => $stolen) {
            CdeDocument::create(['company_id' => $this->companyA->id, 'cde_project_id' => $this->projectA->id, 'cde_folder_id' => $folderA, 'title' => "Steal {$i}", 'document_number' => "S{$i}-".uniqid(), 'status' => 'S0', 'revision' => 'P01', 'file_path' => $stolen]);
        }

        $paths = array_column($this->manifestOf($this->backup($this->companyA))['files'], 'path');

        $this->assertNotContains("companies/{$this->companyB->id}/other.pdf", $paths);
        $this->assertNotContains('drawings/b-only.pdf', $paths);
        $this->assertNotContains('assets/images/b-truck.png', $paths, 'a file another company references is never collected');
        $this->assertNotContains('manual-images/x.png', $paths);
        $this->assertContains($this->docA->file_path, $paths, 'own files are still backed up');
    }

    public function test_restore_rolls_company_back_and_leaves_other_companies_untouched(): void
    {
        $backup = $this->backup($this->companyA);

        // Company A changes after the snapshot…
        $this->docA->update(['title' => 'A Spec EDITED']);
        DB::table('boq_items')->where('boq_id', $this->boqA)->delete();
        DB::table('boqs')->insert(['company_id' => $this->companyA->id, 'cde_project_id' => $this->projectA->id, 'name' => 'A BOQ created later', 'boq_number' => 'LATE', 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('documents')->delete($this->docA->file_path);
        $lateUser = User::create(['name' => 'Late joiner', 'email' => 'late_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->companyA->id, 'user_type' => 'member', 'is_active' => true]);

        // …and so does company B.
        $this->docB->update(['title' => 'B Secret EDITED']);

        $report = app(CompanyRestoreService::class)->restore($backup, $this->adminA->id);

        $this->assertSame('A Spec', DB::table('cde_documents')->where('id', $this->docA->id)->value('title'));
        $this->assertSame(1, DB::table('boq_items')->where('boq_id', $this->boqA)->count());
        $this->assertFalse(DB::table('boqs')->where('boq_number', 'LATE')->exists());
        $this->assertSame('A-SPEC-CONTENT', Storage::disk('documents')->get($this->docA->file_path));

        // Other company: untouched.
        $this->assertSame('B Secret EDITED', DB::table('cde_documents')->where('id', $this->docB->id)->value('title'));
        $this->assertTrue(Storage::disk('documents')->exists($this->docB->file_path));

        // Users are never deleted by a restore.
        $this->assertTrue(DB::table('users')->where('id', $lateUser->id)->exists());

        // A safety backup of the pre-restore state exists.
        $safety = CompanyBackup::withoutGlobalScopes()->find($report['safety_backup_id']);
        $this->assertSame(CompanyBackup::TYPE_PRE_RESTORE, $safety->type);
        $this->assertSame($this->companyA->id, $safety->company_id);
        $this->assertSame(CompanyBackup::STATUS_RESTORED, $backup->fresh()->status);
    }

    public function test_users_removed_since_backup_come_back_inactive_with_new_password(): void
    {
        $member = User::create(['name' => 'Site engineer', 'email' => 'eng_'.uniqid().'@test.com', 'password' => bcrypt('old-pass'), 'company_id' => $this->companyA->id, 'user_type' => 'member', 'is_active' => true]);
        $backup = $this->backup($this->companyA);

        DB::table('users')->where('id', $member->id)->delete();

        $report = app(CompanyRestoreService::class)->restore($backup);

        $restored = User::withoutGlobalScopes()->withTrashed()->find($member->id);
        $this->assertSame(1, $report['users_recreated']);
        $this->assertFalse((bool) $restored->is_active);
        $this->assertFalse(password_verify('old-pass', $restored->password));
    }

    public function test_archive_for_another_company_is_rejected(): void
    {
        $backup = $this->backup($this->companyA);
        $backup->update(['company_id' => $this->companyB->id]); // try to restore A's archive into B

        $this->expectException(RestoreException::class);
        $this->expectExceptionMessage('different company');

        app(CompanyRestoreService::class)->restore($backup);
    }

    public function test_tampered_archive_is_rejected_and_nothing_changes(): void
    {
        $backup = $this->backup($this->companyA);

        // Rewrite a row to point at company B, keeping the manifest as-is.
        $zipPath = Storage::disk($backup->disk)->path($backup->path);
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $docs = str_replace('"company_id":'.$this->companyA->id, '"company_id":'.$this->companyB->id, $zip->getFromName('data/cde_documents.jsonl'));
        $zip->addFromString('data/cde_documents.jsonl', $docs);
        $zip->close();

        $this->docA->update(['title' => 'Changed after backup']);

        try {
            app(CompanyRestoreService::class)->restore($backup);
            $this->fail('Tampered archive was accepted.');
        } catch (RestoreException $e) {
            $this->assertStringContainsString('damaged', $e->getMessage());
        }

        $this->assertSame('Changed after backup', DB::table('cde_documents')->where('id', $this->docA->id)->value('title'));
    }

    public function test_only_company_admins_reach_the_page_and_only_their_own_archives(): void
    {
        $member = User::create(['name' => 'Member', 'email' => 'm_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->companyA->id, 'user_type' => 'member', 'is_active' => true]);

        $this->actingAs($member);
        $this->assertFalse(CompanyBackups::canAccess());

        $this->actingAs($this->adminA);
        $this->assertTrue(CompanyBackups::canAccess());

        $backupB = $this->backup($this->companyB);

        $this->actingAs($this->adminA)
            ->get(route('company-backups.download', $backupB->id))
            ->assertForbidden(); // app/* 404s render as 403 (bootstrap/app.php)

        $this->actingAs($this->adminB)
            ->get(route('company-backups.download', $backupB->id))
            ->assertOk();
    }

    public function test_company_users_are_locked_out_while_a_restore_runs(): void
    {
        cache()->put(CompanyRestoreService::lockKey($this->companyA->id), true, 60);

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/v1/auth/me')
            ->assertStatus(503);

        $this->actingAs($this->adminB, 'sanctum')
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        cache()->forget(CompanyRestoreService::lockKey($this->companyA->id));
    }

    public function test_admin_can_start_a_backup_from_the_page(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        \Filament\Facades\Filament::setCurrentPanel('app');

        $this->actingAs($this->adminA);

        \Livewire\Livewire::test(CompanyBackups::class)
            ->assertOk()
            ->callAction('backupNow');

        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\CreateCompanyBackupJob::class);
        $this->assertTrue(CompanyBackup::where('company_id', $this->companyA->id)->where('status', CompanyBackup::STATUS_PENDING)->exists());
    }

    public function test_relocation_moves_legacy_uploads_under_the_company_folder(): void
    {
        $image = DB::table('assets')->where('company_id', $this->companyA->id)->value('image');

        $this->artisan('company-files:relocate-shared')->assertSuccessful();

        $newPath = "companies/{$this->companyA->id}/{$image}";
        $this->assertSame($newPath, DB::table('assets')->where('company_id', $this->companyA->id)->value('image'));
        $this->assertTrue(Storage::disk('public')->exists($newPath));
        $this->assertTrue(Storage::disk('public')->exists($image), 'originals are copied, never moved');

        // Re-running is a no-op.
        $this->artisan('company-files:relocate-shared')->assertSuccessful();
        $this->assertSame($newPath, DB::table('assets')->where('company_id', $this->companyA->id)->value('image'));
    }

    public function test_relocation_skips_files_referenced_by_another_company(): void
    {
        // B's own drawing in a shared folder, referenced from a non-upload column…
        Storage::disk('public')->put('assets/images/b-plan.png', 'B-PLAN');
        DB::table('cde_documents')->where('id', $this->docB->id)->update(['file_path' => 'assets/images/b-plan.png']);
        // …which company A claims through its own upload column.
        DB::table('assets')->insert(['company_id' => $this->companyA->id, 'name' => 'A claim', 'image' => 'assets/images/b-plan.png', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('company-files:relocate-shared')->assertSuccessful();

        $this->assertSame('assets/images/b-plan.png', DB::table('assets')->where('name', 'A claim')->value('image'));
        $this->assertFalse(Storage::disk('public')->exists("companies/{$this->companyA->id}/assets/images/b-plan.png"));
        $this->assertTrue(Storage::disk('public')->exists('assets/images/b-plan.png'));
    }
}
