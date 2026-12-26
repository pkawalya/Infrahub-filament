<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\ReportingPage;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Milestone;
use App\Models\ProjectParty;
use App\Models\Task;
use App\Models\User;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ReportingPackTest extends TestCase
{
    use DatabaseTransactions;

    private Company $companyA;

    private Company $companyB;

    private CdeProject $project;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();

        $this->companyA = Company::create([
            'name' => "Report Co A {$s}",
            'slug' => "report-co-a-{$s}",
            'is_active' => true,
        ]);

        $this->companyB = Company::create([
            'name' => "Report Co B {$s}",
            'slug' => "report-co-b-{$s}",
            'is_active' => true,
        ]);

        $this->adminA = $this->makeUser($this->companyA, 'company_admin');
        $this->adminB = $this->makeUser($this->companyB, 'company_admin');

        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => "Highway Interchange {$s}",
            'code' => 'HWY-01',
            'status' => 'active',
            'budget' => 500000,
        ]);

        $this->companyA->enableModule('reporting');
        $this->companyA->enableModule('sheq');
        $this->project->enableModule('reporting');
        $this->project->enableModule('sheq');

        ProjectResponsibilityMatrix::forget();
        ProjectVisibility::forget();
    }

    private function makeUser(Company $company, string $userType): User
    {
        return User::create([
            'name' => ucfirst($userType).' '.uniqid(),
            'email' => uniqid().'@reportpack.test',
            'password' => bcrypt('secret123'),
            'company_id' => $company->id,
            'user_type' => $userType,
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();
    }

    public function test_authorized_admin_gets_200_on_executive_and_commercial_reports(): void
    {
        $this->actingAs($this->adminA);

        $this->get(route('projects.executive-report', $this->project))
            ->assertOk()
            ->assertSee($this->project->name)
            ->assertSee('Executive Status Pack')
            ->assertSee('Earned Value Management (EVM)');

        $this->get(route('projects.commercial-report', $this->project))
            ->assertOk()
            ->assertSee($this->project->name)
            ->assertSee('Commercial &amp; Financial Pack', false)
            ->assertSee('Contracts Register');
    }

    public function test_cross_company_user_is_blocked_on_both_report_packs(): void
    {
        $this->actingAs($this->adminB);

        $execResponse = $this->get(route('projects.executive-report', $this->project));
        $this->assertContains(
            $execResponse->getStatusCode(),
            [403, 404],
            'Expected 403 or 404 for cross-company user on executive-report.'
        );

        $commResponse = $this->get(route('projects.commercial-report', $this->project));
        $this->assertContains(
            $commResponse->getStatusCode(),
            [403, 404],
            'Expected 403 or 404 for cross-company user on commercial-report.'
        );
    }

    public function test_subcontractor_party_gets_403_on_commercial_report(): void
    {
        $subParty = ProjectParty::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->project->id,
            'role' => 'subcontractor',
            'name' => 'Steelworks Subcontractor',
        ]);

        $subUser = $this->makeUser($this->companyA, 'member');
        DB::table('cde_project_members')->insert([
            'cde_project_id' => $this->project->id,
            'user_id' => $subUser->id,
            'role' => 'member',
            'project_party_id' => $subParty->id,
        ]);

        ProjectResponsibilityMatrix::forget();
        ProjectVisibility::forget();

        $this->actingAs($subUser);

        $this->get(route('projects.commercial-report', $this->project))
            ->assertForbidden();
    }

    public function test_supervisor_party_without_contracts_or_boq_gets_200_on_executive_and_403_on_commercial(): void
    {
        $supervisorParty = ProjectParty::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->project->id,
            'role' => 'supervisor',
            'name' => 'Resident Engineer',
        ]);

        $supervisorUser = $this->makeUser($this->companyA, 'member');
        DB::table('cde_project_members')->insert([
            'cde_project_id' => $this->project->id,
            'user_id' => $supervisorUser->id,
            'role' => 'supervisor',
            'project_party_id' => $supervisorParty->id,
        ]);

        ProjectResponsibilityMatrix::forget();
        ProjectVisibility::forget();

        $this->actingAs($supervisorUser);

        $this->get(route('projects.executive-report', $this->project))
            ->assertOk()
            ->assertSee($this->project->name);

        $this->get(route('projects.commercial-report', $this->project))
            ->assertForbidden();
    }

    public function test_reporting_page_renders_evm_and_sheq_tabs_cleanly_via_livewire(): void
    {
        Task::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Foundation Pouring',
            'status' => 'in_progress',
            'priority' => 'high',
            'start_date' => now()->subDays(10),
            'due_date' => now()->subDays(2),
            'progress_percent' => 40,
        ]);

        Milestone::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->project->id,
            'name' => 'Substructure Sign-off',
            'status' => 'delayed',
            'target_date' => now()->subDays(3),
        ]);

        $this->actingAs($this->adminA);
        Filament::setCurrentPanel(Filament::getPanel('app'));

        Livewire::test(ReportingPage::class, ['record' => $this->project->getRouteKey()])
            ->assertOk()
            ->assertSee('Printable Packs')
            ->assertSee('Executive Pack (PDF)')
            ->assertSee('Commercial Pack (PDF)')
            ->assertSee('SHEQ Safety Pack (PDF)')
            ->set('activeReport', 'evm')
            ->assertOk()
            ->assertSee('SPI (Schedule Index)')
            ->assertSee('Planned vs Earned')
            ->assertSee('BAC (Budget at Completion)')
            ->assertSee('Foundation Pouring')
            ->assertSee('Substructure Sign-off')
            ->set('activeReport', 'sheq')
            ->assertOk()
            ->assertSee('Man-Hours')
            ->assertSee('TRIR (per 200k hrs)')
            ->assertSee('LTIFR (per 1M hrs)')
            ->assertSee('Near-Miss Ratio')
            ->assertSee('Overdue CAPAs')
            ->assertSee('Toolbox Talks');
    }
}
