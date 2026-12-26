<?php

namespace Tests\Feature;

use App\Models\BoqVarianceAlert;
use App\Models\Company;
use App\Models\DailySiteDiary;
use App\Models\Rfi;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiModuleHelpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Tests\TestCase;

class AiModuleHelpersTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $s = uniqid();
        $company = Company::create(['name' => "Helper {$s}", 'slug' => "helper-{$s}", 'is_active' => true]);
        $this->user = User::create([
            'name' => 'Eng', 'email' => "eng-{$s}@test.com", 'password' => bcrypt('x'),
            'company_id' => $company->id, 'user_type' => 'manager', 'is_active' => true,
            'email_verified_at' => now(), 'bypass_2fa' => true,
        ])->fresh();
        $this->actingAs($this->user);
    }

    public function test_module_helpers_draft_jsa_rfi_diary_and_boq_explanations(): void
    {
        $client = Mockery::mock(AiClient::class);
        $client->shouldReceive('json')->twice()->andReturn(
            ['hazard' => 'Trench collapse', 'controls' => 'Use shoring', 'ppe_required' => 'Hard hat, boots', 'likelihood' => 4, 'severity' => 5, 'residual_likelihood' => 2, 'residual_severity' => 2],
            ['risks' => ['Open trench'], 'delays' => ['Rain 2h'], 'tasks' => ['Inspect shoring']],
        );
        $client->shouldReceive('text')->twice()->andReturn(
            'Draft RFI response: please confirm rebar cover on drawing S-102.',
            'Top overrun driver: cement issued +25% over BOQ. Check wastage and delivery logs.',
        );
        $helpers = new AiModuleHelpers($client);

        $jsa = $helpers->draftJsa($this->user, 'Deep trench excavation', 'safety');
        $this->assertSame('Trench collapse', $jsa['hazard']);
        $this->assertSame(5, $jsa['severity']);

        $diary = new DailySiteDiary(['diary_date' => today(), 'weather' => 'rainy', 'work_performed' => 'Excavation', 'delays' => 'Rain 2h', 'safety_observations' => 'Open trench']);
        $actions = $helpers->extractDiaryActions($this->user, $diary);
        $this->assertSame(['Inspect shoring'], $actions['tasks']);

        $rfi = new Rfi(['rfi_number' => 'RFI-001', 'subject' => 'Rebar cover', 'question' => 'What cover is required?']);
        $this->assertStringContainsString('S-102', $helpers->draftRfiResponse($this->user, $rfi));

        $alert = new BoqVarianceAlert(['severity' => 'high', 'title' => 'Cement', 'budgeted_value' => 1000, 'actual_value' => 1250, 'variance_percent' => 25]);
        $this->assertStringContainsString('cement', $helpers->explainBoqVariance($this->user, [$alert]));
    }

    public function test_weekly_ai_brief_command_exits_cleanly_when_key_missing(): void
    {
        config(['services.gemini.key' => '']);

        $this->artisan('ai:weekly-brief')
            ->assertSuccessful();
    }
}
