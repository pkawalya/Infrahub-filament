<?php

namespace Tests\Feature;

use App\Filament\App\Pages\AiAssistant;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\ProjectReportGenerator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class AiProgressReportTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('app');
        $s = uniqid();
        $this->company = Company::create(['name' => "AI {$s}", 'slug' => "ai-{$s}", 'is_active' => true]);
        $this->admin = User::create([
            'name' => 'Director', 'email' => "dir-{$s}@test.com", 'password' => bcrypt('x'),
            'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'bypass_2fa' => true,
        ])->fresh();
        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'name' => 'Highway Phase 1', 'code' => 'HW1', 'status' => 'active',
        ]);
        $this->company->enableModule('task_workflow');
        $this->project->enableModule('task_workflow');
        $this->actingAs($this->admin);
    }

    public function test_gather_snapshot_includes_own_project_and_excludes_other_company(): void
    {
        $other = Company::create(['name' => 'Other '.uniqid(), 'slug' => 'other-'.uniqid(), 'is_active' => true]);
        CdeProject::withoutGlobalScopes()->create([
            'company_id' => $other->id, 'name' => 'Secret Project', 'code' => 'SEC', 'status' => 'active',
        ]);

        Task::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id,
            'title' => 'Pour bridge pier', 'status' => 'in_progress', 'due_date' => today()->subDays(3),
        ]);

        $snapshot = app(ProjectReportGenerator::class)->gatherSnapshot($this->admin);
        $names = array_column($snapshot['projects'], 'name');

        $this->assertContains('Highway Phase 1', $names);
        $this->assertNotContains('Secret Project', $names);
    }

    public function test_progress_report_and_analysis_use_ai_client_and_render_in_page(): void
    {
        $client = Mockery::mock(AiClient::class);
        $client->shouldReceive('withModel')->twice()->andReturnUsing(fn (\Closure $fn) => $fn('gemini-2.5-flash'));
        $client->shouldReceive('generate')->once()->andReturn([
            'text' => "## Executive Summary\n**Overall Status:** AMBER — Highway Phase 1 has overdue items.",
            'tokens' => 420,
            'calls' => [],
            'content' => [],
        ]);
        $client->shouldReceive('generate')->once()->andReturn([
            'text' => "## Overall Health Verdict\n**Health:** AMBER — Focus on overdue tasks.",
            'tokens' => 310,
            'calls' => [],
            'content' => [],
        ]);
        $this->app->instance(AiClient::class, $client);

        Livewire::test(AiAssistant::class)
            ->call('switchTool', 'report')
            ->set('reportProjectId', $this->project->id)
            ->set('reportPeriod', 'weekly')
            ->set('reportAudience', 'client')
            ->call('generateReport')
            ->assertSee('AMBER')
            ->call('switchTool', 'analysis')
            ->set('analysisProjectId', $this->project->id)
            ->call('runProjectAnalysis')
            ->assertSee('Overall Health Verdict');
    }
}
