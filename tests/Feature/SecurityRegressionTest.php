<?php

namespace Tests\Feature;

use App\Filament\App\Pages\AccessLevelsPage;
use App\Filament\App\Resources\CompanyWebhookResource;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\CompanyWebhook;
use App\Models\Drawing;
use App\Models\DrawingPin;
use App\Models\ProjectParty;
use App\Models\User;
use App\Services\Ai\ProjectReportGenerator;
use App\Services\CompanyMembership;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use App\Services\Webhooks\WebhookDispatcher;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private Company $companyA;

    private Company $companyB;

    private User $adminA;

    private User $adminB;

    private CdeProject $projectA;

    private CdeProject $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('app');
        $suffix = uniqid();

        $this->companyA = Company::create([
            'name' => "SecReg Alpha {$suffix}",
            'slug' => "secreg-alpha-{$suffix}",
            'is_active' => true,
        ]);

        $this->companyB = Company::create([
            'name' => "SecReg Beta {$suffix}",
            'slug' => "secreg-beta-{$suffix}",
            'is_active' => true,
        ]);

        $this->adminA = $this->makeUser($this->companyA, 'company_admin');
        $this->adminB = $this->makeUser($this->companyB, 'company_admin');

        $this->projectA = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => "Alpha Tower {$suffix}",
            'code' => 'AT-'.substr($suffix, -5),
            'status' => 'active',
            'manager_id' => $this->adminA->id,
        ]);

        $this->projectB = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'name' => "Beta Plant {$suffix}",
            'code' => 'BP-'.substr($suffix, -5),
            'status' => 'active',
            'manager_id' => $this->adminB->id,
        ]);

        foreach (['core', 'cde', 'sheq', 'task_workflow'] as $module) {
            $this->companyA->enableModule($module);
            $this->projectA->enableModule($module);
            $this->companyB->enableModule($module);
            $this->projectB->enableModule($module);
        }

        ProjectVisibility::forget();
        ProjectResponsibilityMatrix::forget();
    }

    private function makeUser(Company $company, string $userType): User
    {
        return User::create([
            'name' => ucfirst($userType).' '.uniqid(),
            'email' => uniqid().'@secreg.test',
            'password' => bcrypt('secret123'),
            'company_id' => $company->id,
            'user_type' => $userType,
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();
    }

    // ── SheqReportController ────────────────────────────────────────

    public function test_sheq_report_redirects_unauthenticated_user_to_login(): void
    {
        $response = $this->get(route('projects.sheq-report', $this->projectA));

        $response->assertStatus(302);
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }

    public function test_sheq_report_blocks_user_from_another_company(): void
    {
        $this->actingAs($this->adminB);

        $response = $this->get(route('projects.sheq-report', $this->projectA));

        $this->assertContains(
            $response->getStatusCode(),
            [403, 404],
            'Expected 403 or 404 when a user from another company requests the SHEQ report.'
        );
    }

    public function test_sheq_report_blocks_external_party_without_see_site(): void
    {
        $clientParty = ProjectParty::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'role' => 'client',
            'name' => 'External Client Org',
        ]);

        $externalClient = $this->makeUser($this->companyA, 'external');
        DB::table('cde_project_members')->insert([
            'cde_project_id' => $this->projectA->id,
            'user_id' => $externalClient->id,
            'role' => 'member',
            'project_party_id' => $clientParty->id,
        ]);

        ProjectVisibility::forget();
        ProjectResponsibilityMatrix::forget();

        $this->assertFalse(
            app(ProjectResponsibilityMatrix::class)->can($externalClient, $this->projectA, 'see_site'),
            'Precondition: external client party should not have see_site.'
        );

        $this->actingAs($externalClient);

        $this->get(route('projects.sheq-report', $this->projectA))
            ->assertForbidden();
    }

    public function test_sheq_report_allows_authorized_company_admin(): void
    {
        $this->actingAs($this->adminA);

        $this->get(route('projects.sheq-report', $this->projectA))
            ->assertOk()
            ->assertSee($this->projectA->name);
    }

    // ── AccessLevelsPage & CompanyMembership::saveLevels() ──────────

    public function test_access_levels_page_denies_non_admin_users(): void
    {
        foreach (['manager', 'technician', 'member', 'external'] as $level) {
            $user = $this->makeUser($this->companyA, $level);
            $this->actingAs($user);

            $this->assertFalse(
                AccessLevelsPage::canAccess(),
                "Expected AccessLevelsPage::canAccess() to be false for {$level}."
            );
        }

        $this->actingAs($this->adminA);
        $this->assertTrue(AccessLevelsPage::canAccess());
    }

    public function test_save_levels_strips_super_admin_and_other_company_role_ids(): void
    {
        $service = app(CompanyMembership::class);
        $suffix = uniqid();

        $ownRole = Role::create([
            'name' => "Alpha QA {$suffix}",
            'guard_name' => 'web',
            'company_id' => $this->companyA->id,
        ]);
        $otherCompanyRole = Role::create([
            'name' => "Beta QA {$suffix}",
            'guard_name' => 'web',
            'company_id' => $this->companyB->id,
        ]);
        $superAdminRole = Role::firstOrCreate([
            'name' => 'super_admin',
            'guard_name' => 'web',
            'company_id' => null,
        ]);
        $panelUserRole = Role::firstOrCreate([
            'name' => 'panel_user',
            'guard_name' => 'web',
            'company_id' => null,
        ]);

        $service->saveLevels($this->companyA, [
            'member' => [
                'label' => 'Project Staff',
                'description' => 'Standard project team member.',
                'role_ids' => [
                    $ownRole->id,
                    $otherCompanyRole->id,
                    $superAdminRole->id,
                    $panelUserRole->id,
                ],
            ],
            'technician' => [
                'label' => 'Field / technician',
                'description' => 'Site work on their projects: tasks, diaries, attendance, safety.',
                'role_ids' => [$superAdminRole->id, $otherCompanyRole->id],
            ],
        ]);

        $this->companyA->refresh();

        $this->assertSame(
            [$ownRole->id],
            $service->defaultRoleIdsFor('member', $this->companyA),
            'Only the company\'s own custom role should survive saveLevels().'
        );
        $this->assertSame(
            [],
            $service->defaultRoleIdsFor('technician', $this->companyA),
            'Forbidden role IDs should be stripped completely.'
        );

        $storedMemberRoles = $this->companyA->settings['access_levels']['member']['role_ids'] ?? [];
        $this->assertNotContains($superAdminRole->id, $storedMemberRoles);
        $this->assertNotContains($panelUserRole->id, $storedMemberRoles);
        $this->assertNotContains($otherCompanyRole->id, $storedMemberRoles);
        $this->assertArrayNotHasKey('technician', $this->companyA->settings['access_levels'] ?? []);
    }

    // ── CompanyWebhookResource & WebhookDispatcher ──────────────────

    public function test_company_webhook_resource_denies_non_admin_and_scopes_to_company(): void
    {
        foreach (['manager', 'technician', 'member', 'external'] as $level) {
            $user = $this->makeUser($this->companyA, $level);
            $this->actingAs($user);

            $this->assertFalse(
                CompanyWebhookResource::canAccess(),
                "Expected CompanyWebhookResource::canAccess() to be false for {$level}."
            );
        }

        $hookA = CompanyWebhook::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => 'Alpha Hook',
            'url' => 'https://hooks.example.com/alpha',
            'events' => ['invoice.issued'],
        ]);
        $hookB = CompanyWebhook::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'name' => 'Beta Hook',
            'url' => 'https://hooks.example.com/beta',
            'events' => ['invoice.issued'],
        ]);

        $this->actingAs($this->adminA);
        $this->assertTrue(CompanyWebhookResource::canAccess());

        $visibleIds = CompanyWebhookResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($hookA->id, $visibleIds);
        $this->assertNotContains($hookB->id, $visibleIds);
    }

    public function test_webhook_dispatcher_rejects_ssrf_urls_and_refuses_delivery(): void
    {
        $dispatcher = app(WebhookDispatcher::class);

        $ssrfUrls = [
            'http://169.254.169.254/latest/meta-data',
            'http://127.0.0.1/admin',
            'http://localhost:8080',
            'file:///etc/passwd',
            'http://[::1]/admin',
            'http://10.0.0.1/internal',
            'https://metadata.google.internal/computeMetadata/v1/',
        ];

        foreach ($ssrfUrls as $url) {
            $this->assertFalse(
                $dispatcher->isSafeUrl($url),
                "Expected SSRF URL to be rejected by isSafeUrl(): {$url}"
            );
        }

        Http::fake();

        $unsafeHook = CompanyWebhook::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => 'SSRF Probe',
            'url' => 'http://169.254.169.254/latest/meta-data',
            'events' => ['invoice.issued'],
            'is_active' => true,
        ]);

        $result = $dispatcher->ping($unsafeHook);

        $this->assertFalse($result['ok']);
        $this->assertNull($result['status']);
        Http::assertNothingSent();
    }

    // ── DrawingPin cross-company isolation ──────────────────────────

    public function test_drawing_pins_are_isolated_across_companies(): void
    {
        $suffix = uniqid();

        $drawingA = Drawing::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'drawing_number' => "DRW-A-{$suffix}",
            'title' => 'Alpha Structural Plan',
            'discipline' => 'structural',
            'drawing_type' => 'plan',
            'current_revision' => 'A',
            'status' => 'wip',
        ]);

        $drawingB = Drawing::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB->id,
            'drawing_number' => "DRW-B-{$suffix}",
            'title' => 'Beta Civil Plan',
            'discipline' => 'civil',
            'drawing_type' => 'plan',
            'current_revision' => 'A',
            'status' => 'wip',
        ]);

        $pinA = DrawingPin::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'drawing_id' => $drawingA->id,
            'page_number' => 1,
            'x_percent' => 42.5,
            'y_percent' => 61.0,
            'pin_type' => 'note',
            'title' => 'Confidential Alpha Pin',
            'status' => 'open',
            'created_by' => $this->adminA->id,
        ]);

        $pinB = DrawingPin::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB->id,
            'drawing_id' => $drawingB->id,
            'page_number' => 1,
            'x_percent' => 15.0,
            'y_percent' => 25.0,
            'pin_type' => 'note',
            'title' => 'Beta Pin',
            'status' => 'open',
            'created_by' => $this->adminB->id,
        ]);

        $this->actingAs($this->adminB);

        $this->assertNull(
            DrawingPin::find($pinA->id),
            'Company B must not be able to find Company A\'s drawing pin by ID.'
        );
        $this->assertSame(
            0,
            DrawingPin::where('drawing_id', $drawingA->id)->count(),
            'Company B must see zero pins when querying Company A\'s drawing.'
        );

        $visibleIds = DrawingPin::pluck('id')->all();
        $this->assertNotContains($pinA->id, $visibleIds);
        $this->assertContains($pinB->id, $visibleIds);
    }

    // ── ProjectReportGenerator tenant isolation ─────────────────────

    public function test_project_report_generator_snapshot_never_includes_other_company_projects(): void
    {
        $this->actingAs($this->adminA);
        $generator = app(ProjectReportGenerator::class);

        // Portfolio snapshot for Company A
        $portfolioSnapshot = $generator->gatherSnapshot($this->adminA);
        $portfolioNames = array_column($portfolioSnapshot['projects'], 'name');

        $this->assertContains($this->projectA->name, $portfolioNames);
        $this->assertNotContains($this->projectB->name, $portfolioNames);

        // Direct IDOR attempt: explicitly passing Company B's project to Company A's user
        $targetedSnapshot = $generator->gatherSnapshot($this->adminA, $this->projectB);

        $this->assertSame(
            [],
            $targetedSnapshot['projects'],
            'gatherSnapshot() must return no project data when given another company\'s project.'
        );
    }
}
