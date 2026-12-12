<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Module;
use App\Models\User;
use App\Support\RecordUrl;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Notification / email / cross-module links must open a working page for
 * every kind of record — never an error page.
 */
class RecordUrlTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $company = Company::create(['name' => "Links {$s}", 'code' => "LK{$s}", 'status' => 'active', 'is_active' => true]);
        $this->admin = User::create(['name' => 'Links admin', 'email' => "links_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => 'company_admin', 'is_active' => true, 'email_verified_at' => now(), 'bypass_2fa' => true]);
        $this->project = CdeProject::create(['name' => 'Links project', 'code' => "LP{$s}", 'company_id' => $company->id, 'status' => 'active']);

        foreach (array_keys(Module::$availableModules) as $code) {
            $company->enableModule($code);
            $this->project->enableModule($code);
        }
    }

    /** @return array<string, array{class-string}> */
    public static function moduleRecords(): array
    {
        $classes = (new \ReflectionClassConstant(RecordUrl::class, 'MODULE_PAGES'))->getValue();

        return collect(array_keys($classes))->mapWithKeys(fn ($c) => [class_basename($c) => [$c]])->all();
    }

    /** @dataProvider moduleRecords */
    public function test_records_without_their_own_page_link_to_their_project_module(string $class): void
    {
        $record = (new $class)->forceFill(['id' => 1, 'cde_project_id' => $this->project->id]);

        // RFIs and submittals open their own record page, so they need a real record.
        if ($class === \App\Models\Rfi::class) {
            $record = \App\Models\Rfi::create(['company_id' => $this->project->company_id, 'cde_project_id' => $this->project->id, 'rfi_number' => 'RFI-L1', 'subject' => 'Link', 'question' => '?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $this->admin->id]);
        } elseif ($class === \App\Models\Submittal::class) {
            $record = \App\Models\Submittal::create(['company_id' => $this->project->company_id, 'cde_project_id' => $this->project->id, 'submittal_number' => 'SUB-L1', 'title' => 'Link', 'type' => array_key_first(\App\Models\Submittal::$types), 'status' => 'pending', 'submitted_by' => $this->admin->id]);
        }

        $url = RecordUrl::for($record);

        $this->assertStringContainsString($this->project->getRouteKey(), $url, 'must use the project\'s URL key, not its raw id');
        $this->actingAs($this->admin)->get($url)->assertOk();
    }

    public function test_records_with_their_own_page_link_to_it(): void
    {
        $asset = Asset::create(['company_id' => $this->admin->company_id, 'name' => 'Excavator']);

        foreach ([$asset, $this->project] as $record) {
            $url = RecordUrl::for($record);
            $this->assertStringContainsString($record->getRouteKey(), $url);
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    public function test_no_record_falls_back_to_the_dashboard(): void
    {
        $this->assertSame(url('/app'), RecordUrl::for(null));
    }
}
