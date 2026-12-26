<?php

namespace Tests\Feature;

use App\Filament\App\Resources\DrawingResource\Pages\ViewDrawing;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Drawing;
use App\Models\DrawingPin;
use App\Models\Ncr;
use App\Models\Rfi;
use App\Models\User;
use App\Services\ProjectVisibility;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DrawingPinTest extends TestCase
{
    use DatabaseTransactions;

    private Company $companyA;

    private Company $companyB;

    private CdeProject $projectA;

    private CdeProject $projectA2;

    private CdeProject $projectB;

    private User $adminA;

    private User $viewerA;

    private User $adminB;

    private Drawing $drawingA;

    private Drawing $drawingB;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('drawing_pins')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_12_26_200000_create_drawing_pins_table.php',
                '--force' => true,
            ]);
        }

        Filament::setCurrentPanel('app');
        $suffix = uniqid();

        $this->companyA = Company::create([
            'name' => "PinCo A {$suffix}",
            'slug' => "pinco-a-{$suffix}",
            'is_active' => true,
        ]);

        $this->companyB = Company::create([
            'name' => "PinCo B {$suffix}",
            'slug' => "pinco-b-{$suffix}",
            'is_active' => true,
        ]);

        $this->projectA = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => "Project Alpha {$suffix}",
            'code' => 'PA-'.substr($suffix, -4),
            'status' => 'active',
        ]);

        $this->projectA2 = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => "Project Alpha Two {$suffix}",
            'code' => 'PA2-'.substr($suffix, -4),
            'status' => 'active',
        ]);

        $this->projectB = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'name' => "Project Beta {$suffix}",
            'code' => 'PB-'.substr($suffix, -4),
            'status' => 'active',
        ]);

        foreach (['cde', 'core', 'sheq'] as $module) {
            $this->companyA->enableModule($module);
            $this->projectA->enableModule($module);
            $this->projectA2->enableModule($module);
            $this->companyB->enableModule($module);
            $this->projectB->enableModule($module);
        }

        $this->adminA = $this->makeUser($this->companyA, 'company_admin');
        $this->viewerA = $this->makeUser($this->companyA, 'member');
        $this->adminB = $this->makeUser($this->companyB, 'company_admin');

        foreach (['view_any_drawing', 'view_drawing', 'update_drawing'] as $perm) {
            $this->adminA->givePermissionTo(Permission::findOrCreate($perm, 'web'));
            $this->adminB->givePermissionTo(Permission::findOrCreate($perm, 'web'));
        }

        foreach (['view_any_drawing', 'view_drawing'] as $perm) {
            $this->viewerA->givePermissionTo(Permission::findOrCreate($perm, 'web'));
        }

        DB::table('cde_project_members')->insert([
            'cde_project_id' => $this->projectA->id,
            'user_id' => $this->viewerA->id,
            'role' => 'viewer',
        ]);

        $this->drawingA = Drawing::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'drawing_number' => "DRW-A-{$suffix}",
            'title' => 'Ground Floor Slab Plan',
            'discipline' => 'structural',
            'drawing_type' => 'plan',
            'current_revision' => 'A',
            'status' => 'wip',
        ]);

        $this->drawingB = Drawing::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB->id,
            'drawing_number' => "DRW-B-{$suffix}",
            'title' => 'Tenant B Site Plan',
            'discipline' => 'civil',
            'drawing_type' => 'plan',
            'current_revision' => 'A',
            'status' => 'wip',
        ]);

        ProjectVisibility::forget();
    }

    private function makeUser(Company $company, string $type): User
    {
        return User::create([
            'name' => ucfirst($type).' '.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => bcrypt('secret'),
            'company_id' => $company->id,
            'user_type' => $type,
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();
    }

    public function test_pin_creation_and_relationships(): void
    {
        $this->actingAs($this->adminA);

        $rfi = Rfi::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'rfi_number' => 'RFI-'.uniqid(),
            'subject' => 'Rebar cover at column C3',
            'question' => 'Confirm minimum cover.',
            'status' => 'open',
            'priority' => 'high',
            'raised_by' => $this->adminA->id,
        ]);

        $pin = DrawingPin::create([
            'drawing_id' => $this->drawingA->id,
            'page_number' => 2,
            'x_percent' => 42.35,
            'y_percent' => 67.80,
            'pin_type' => 'rfi',
            'pinnable_type' => Rfi::class,
            'pinnable_id' => $rfi->id,
            'title' => 'Check cover at C3',
            'notes' => 'Verify against structural schedule',
        ]);

        $this->assertSame($this->companyA->id, $pin->company_id);
        $this->assertSame($this->projectA->id, $pin->cde_project_id);
        $this->assertSame($this->adminA->id, $pin->created_by);
        $this->assertSame('open', $pin->status);
        $this->assertSame(2, $pin->page_number);
        $this->assertEquals('42.35', $pin->x_percent);
        $this->assertEquals('67.80', $pin->y_percent);
        $this->assertTrue($pin->drawing->is($this->drawingA));
        $this->assertTrue($pin->project->is($this->projectA));
        $this->assertTrue($pin->creator->is($this->adminA));
        $this->assertTrue($pin->pinnable->is($rfi));
        $this->assertCount(1, $this->drawingA->fresh()->pins);
    }

    public function test_coordinates_and_page_number_are_clamped(): void
    {
        $this->actingAs($this->adminA);

        $lowPin = DrawingPin::create([
            'drawing_id' => $this->drawingA->id,
            'page_number' => 0,
            'x_percent' => -15.456,
            'y_percent' => -0.01,
            'pin_type' => 'note',
            'title' => 'Lower bound pin',
        ]);

        $highPin = DrawingPin::create([
            'drawing_id' => $this->drawingA->id,
            'page_number' => 1,
            'x_percent' => 145.999,
            'y_percent' => 100.5,
            'pin_type' => 'note',
            'title' => 'Upper bound pin',
        ]);

        $this->assertSame(1, $lowPin->page_number);
        $this->assertEquals('0.00', $lowPin->x_percent);
        $this->assertEquals('0.00', $lowPin->y_percent);

        $this->assertEquals('100.00', $highPin->x_percent);
        $this->assertEquals('100.00', $highPin->y_percent);
    }

    public function test_pin_status_resolution_and_reopening(): void
    {
        $this->actingAs($this->adminA);

        $pin = DrawingPin::create([
            'drawing_id' => $this->drawingA->id,
            'x_percent' => 25.00,
            'y_percent' => 50.00,
            'pin_type' => 'snag',
            'title' => 'Honeycombing near beam B2',
        ]);

        $this->assertFalse($pin->isResolved());
        $this->assertSame('open', $pin->status);

        $pin->resolve();
        $pin->refresh();
        $this->assertTrue($pin->isResolved());
        $this->assertSame('resolved', $pin->status);

        $pin->reopen();
        $pin->refresh();
        $this->assertFalse($pin->isResolved());
        $this->assertSame('open', $pin->status);
    }

    public function test_tenant_scoping_isolates_drawing_pins(): void
    {
        $this->actingAs($this->adminA);
        $pinA = DrawingPin::create([
            'drawing_id' => $this->drawingA->id,
            'x_percent' => 10,
            'y_percent' => 20,
            'pin_type' => 'note',
            'title' => 'Tenant A private pin',
        ]);

        $this->actingAs($this->adminB);
        $pinB = DrawingPin::create([
            'drawing_id' => $this->drawingB->id,
            'x_percent' => 80,
            'y_percent' => 90,
            'pin_type' => 'note',
            'title' => 'Tenant B private pin',
        ]);

        $this->actingAs($this->adminA);
        $visibleToA = DrawingPin::query()->pluck('id')->all();
        $this->assertContains($pinA->id, $visibleToA);
        $this->assertNotContains($pinB->id, $visibleToA);

        $this->actingAs($this->adminB);
        $visibleToB = DrawingPin::query()->pluck('id')->all();
        $this->assertContains($pinB->id, $visibleToB);
        $this->assertNotContains($pinA->id, $visibleToB);
    }

    public function test_view_drawing_livewire_pin_workflow_and_cross_project_guard(): void
    {
        $this->actingAs($this->adminA);

        $ncrInProject = Ncr::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA->id,
            'ncr_number' => 'NCR-'.uniqid(),
            'title' => 'Concrete cube strength failure',
            'status' => 'open',
            'type' => 'product',
            'severity' => 'major',
            'reported_by' => $this->adminA->id,
        ]);

        $ncrOtherProject = Ncr::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA2->id,
            'ncr_number' => 'NCR-OTHER-'.uniqid(),
            'title' => 'Other project NCR',
            'status' => 'open',
            'type' => 'product',
            'severity' => 'minor',
            'reported_by' => $this->adminA->id,
        ]);

        // Reject cross-project link tampering
        Livewire::test(ViewDrawing::class, ['record' => $this->drawingA->getRouteKey()])
            ->call('startPinAt', 33.4, 71.2)
            ->set('draftPinType', 'ncr')
            ->set('draftPinnableId', $ncrOtherProject->id)
            ->set('draftTitle', 'Cross-project attempt')
            ->call('createPin')
            ->assertHasErrors(['draftPinnableId']);

        $this->assertSame(0, $this->drawingA->pins()->count());

        // Create valid pin linked to same-project NCR, resolve it, then delete it
        Livewire::test(ViewDrawing::class, ['record' => $this->drawingA->getRouteKey()])
            ->call('startPinAt', 120.5, -5.2)
            ->assertSet('draftX', 100.0)
            ->assertSet('draftY', 0.0)
            ->set('draftPinType', 'ncr')
            ->set('draftPinnableId', $ncrInProject->id)
            ->set('draftTitle', 'Pour zone 2 NCR')
            ->set('draftNotes', 'Retest scheduled')
            ->call('createPin')
            ->assertHasNoErrors();

        $pin = $this->drawingA->pins()->first();
        $this->assertNotNull($pin);
        $this->assertEquals('100.00', $pin->x_percent);
        $this->assertEquals('0.00', $pin->y_percent);
        $this->assertSame(Ncr::class, $pin->pinnable_type);
        $this->assertSame($ncrInProject->id, $pin->pinnable_id);

        Livewire::test(ViewDrawing::class, ['record' => $this->drawingA->getRouteKey()])
            ->call('togglePinStatus', $pin->id);

        $this->assertSame('resolved', $pin->fresh()->status);

        Livewire::test(ViewDrawing::class, ['record' => $this->drawingA->getRouteKey()])
            ->call('deletePin', $pin->id);

        $this->assertSoftDeleted('drawing_pins', ['id' => $pin->id]);
    }

    public function test_viewer_without_update_permission_cannot_create_pins(): void
    {
        $this->actingAs($this->viewerA);

        Livewire::test(ViewDrawing::class, ['record' => $this->drawingA->getRouteKey()])
            ->call('startPinAt', 50, 50)
            ->assertForbidden();
    }

    public function test_print_design_sheet_renders_for_authorized_user_and_blocks_other_company(): void
    {
        $this->actingAs($this->adminA);
        DrawingPin::create([
            'drawing_id' => $this->drawingA->id,
            'x_percent' => 42.5,
            'y_percent' => 63.0,
            'pin_type' => 'rfi',
            'title' => 'Verify footing depth',
        ]);

        $this->get(route('drawings.print', ['drawing' => $this->drawingA, 'paper' => 'a3-landscape']))
            ->assertOk()
            ->assertSee($this->drawingA->drawing_number)
            ->assertSee($this->drawingA->title)
            ->assertSee('Verify footing depth')
            ->assertSee('A3 landscape');

        $this->actingAs($this->adminB);
        $status = $this->get(route('drawings.print', $this->drawingA))->status();
        $this->assertContains($status, [403, 404]);
    }
}
