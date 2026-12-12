<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\SheqPage;
use App\Filament\App\Resources\CdeProjectResource\Pages\MyActionsPage;
use App\Filament\App\Support\JumpToSearchProvider;
use App\Filament\App\Support\ProjectNavigation;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectParty;
use App\Models\Rfi;
use App\Models\Submittal;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The regrouped project sidebar, My actions, linkable tabs and Ctrl+K jump-to. */
class ProjectNavigationTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $company;

    protected User $admin;

    protected User $consultant;

    protected CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create(['name' => "Nav {$s}", 'slug' => "nav-{$s}", 'is_active' => true]);
        $this->admin = User::create(['name' => 'Admin', 'email' => "nav_a_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $this->consultant = User::create(['name' => 'Consultant', 'email' => "nav_c_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Jinja Fiber', 'code' => "JF{$s}", 'status' => 'active']);

        foreach (['cde', 'inventory', 'sheq', 'financials'] as $code) {
            $this->company->enableModule($code);
            $this->project->enableModule($code);
        }

        $party = ProjectParty::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => 'EngConsult', 'role' => 'consultant', 'lead_user_id' => $this->consultant->id]);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $this->consultant->id, 'role' => 'member', 'project_party_id' => $party->id]);

        Filament::setCurrentPanel('app');
        $this->actingAs($this->admin);
    }

    protected function nav(): array
    {
        $page = new MyActionsPage;
        $page->record = $this->project->fresh();

        return CdeProjectResource::getRecordSubNavigation($page);
    }

    public function test_sidebar_puts_my_actions_first_and_groups_by_daily_work(): void
    {
        $nav = $this->nav();

        $this->assertSame(['Overview', 'My actions'], [$nav[0]->getLabel(), $nav[1]->getLabel()]);
        $groups = collect($nav)->filter(fn ($n) => $n instanceof NavigationGroup)->map(fn ($g) => $g->getLabel())->values()->all();
        $this->assertSame(['Collaborate', 'Plan & build', 'Resources', 'Money', 'Project control'], $groups);

        $collaborate = collect($nav)->first(fn ($n) => $n instanceof NavigationGroup && $n->getLabel() === 'Collaborate');
        $this->assertSame(['Documents', 'RFIs & Submittals'], collect($collaborate->getItems())->map(fn (NavigationItem $i) => $i->getLabel())->all(), 'only enabled modules');
    }

    public function test_my_actions_lists_what_waits_on_my_party_and_badges_it(): void
    {
        Submittal::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'submittal_number' => 'SUB-77', 'title' => 'Duct spec', 'status' => 'pending', 'submitted_by' => $this->admin->id]);

        $this->assertSame(1, ProjectNavigation::badges($this->project, $this->consultant)['my-actions'][0]);
        $this->assertArrayNotHasKey('my-actions', ProjectNavigation::badges($this->project, $this->admin), 'not the admin\'s turn');

        // The admin joins the consultant's party: now it waits on them too.
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $this->admin->id, 'role' => 'member', 'project_party_id' => DB::table('project_parties')->where('cde_project_id', $this->project->id)->value('id')]);

        Livewire::test(MyActionsPage::class, ['record' => $this->project->getRouteKey()])
            ->assertOk()
            ->assertSee('SUB-77')
            ->assertSee('Your party: EngConsult');
    }

    public function test_module_tabs_open_from_the_url(): void
    {
        Livewire::withQueryParams(['tab' => 'ncrs'])
            ->test(SheqPage::class, ['record' => $this->project->getRouteKey()])
            ->assertSet('activeTab', 'ncrs');
    }

    public function test_jump_to_finds_tabs_by_the_words_people_type(): void
    {
        request()->headers->set('Referer', CdeProjectResource::getUrl('view', ['record' => $this->project]));
        $places = app(JumpToSearchProvider::class)->places('grn');

        $this->assertNotEmpty($places);
        $this->assertSame('Goods received notes (GRN)', $places->first()->title);
        $this->assertStringEndsWith('/inventory?tab=grn', $places->first()->url);

        $this->assertTrue(app(JumpToSearchProvider::class)->places('workflows')->contains(fn ($r) => $r->title === 'Workflows & responsibilities'), 'company pages too');
    }

    public function test_jump_to_finds_records_only_in_projects_the_user_can_open(): void
    {
        Rfi::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'rfi_number' => 'RFI-4242', 'subject' => 'Duct depth', 'question' => '?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $this->admin->id]);
        $other = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Private', 'code' => 'PV'.uniqid(), 'status' => 'active']);
        Rfi::create(['company_id' => $this->company->id, 'cde_project_id' => $other->id, 'rfi_number' => 'RFI-4243', 'subject' => 'Secret', 'question' => '?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $this->admin->id]);

        $this->assertCount(2, app(JumpToSearchProvider::class)->records('RFI-424'), 'admins see every project');

        $this->actingAs($this->consultant); // member of the first project only
        $found = app(JumpToSearchProvider::class)->records('RFI-424');
        $this->assertSame(['RFI-4242 — Duct depth'], $found->map(fn ($r) => $r->title)->all());
        $this->assertStringContainsString('/rfi-submittals/rfi/', $found->first()->url, 'RFIs open their own record page');
    }

    public function test_project_pages_show_the_project_card_and_needs_attention(): void
    {
        $this->project->update(['manager_id' => $this->admin->id]);

        $this->get(CdeProjectResource::getUrl('view', ['record' => $this->project]))
            ->assertOk()
            ->assertSee('ih-project-card', false)
            ->assertSee($this->project->code)
            ->assertSee('Project manager')
            ->assertSee('Nothing waiting on you')
            ->assertSee('Needs attention')
            ->assertSee('required records missing')
            ->assertDontSee('Enabled Modules');
    }

    public function test_inventory_tabs_are_grouped_and_follow_the_url(): void
    {
        $this->get(CdeProjectResource::getUrl('module-inventory', ['record' => $this->project]).'?tab=grn')
            ->assertOk()
            ->assertSee('Request → order → receive')
            ->assertSee('Purchase Orders')
            ->assertDontSee('Delivery Notes'); // other groups' tabs stay out of the way
    }

    /** @return array{0: array<string>, 1: array<string>} [group labels, "Your work" labels] */
    protected function menuFor(User $user): array
    {
        $this->actingAs($user);
        $nav = $this->nav();
        $groups = collect($nav)->filter(fn ($n) => $n instanceof NavigationGroup);
        $work = $groups->first(fn ($g) => $g->getLabel() === 'Your work');

        return [$groups->map(fn ($g) => $g->getLabel())->values()->all(),
            $work ? collect($work->getItems())->map(fn ($i) => $i->getLabel())->all() : []];
    }

    protected function inParty(string $role): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $role.'_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $party = ProjectParty::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => ucfirst($role).' Co', 'role' => $role]);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $u->id, 'role' => 'member', 'project_party_id' => $party->id]);

        return $u;
    }

    public function test_the_menu_follows_the_persons_party(): void
    {
        Submittal::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'submittal_number' => 'SUB-9', 'title' => 'Mix', 'status' => 'pending', 'submitted_by' => $this->admin->id]);

        // Consultant: review work first, with the count of what waits on them.
        [$groups, $work] = $this->menuFor($this->consultant);
        $this->assertSame('Your work', $groups[0]);
        $this->assertSame(['RFIs to answer', 'Submittals to review'], $work);
        $this->assertSame('Collaborate', $groups[1]);
        $review = collect(collect($this->nav())->first(fn ($n) => $n instanceof NavigationGroup && $n->getLabel() === 'Your work')->getItems())
            ->first(fn ($i) => $i->getLabel() === 'Submittals to review');
        $this->assertSame('1', $review->getBadge());

        // Main contractor: submit/raise/action first, site groups first.
        [$groups, $work] = $this->menuFor($this->inParty('main_contractor'));
        $this->assertSame(['My submittals', 'My RFIs', 'NCRs to close out'], $work);
        $this->assertSame(['Your work', 'Plan & build', 'Resources', 'Collaborate', 'Money', 'Project control'], $groups);

        // Auditor: read-only shortcuts, no Settings.
        $auditor = $this->inParty('auditor');
        [$groups, $work] = $this->menuFor($auditor);
        $this->assertSame(['Documents (read-only)', 'Records & gaps'], $work);
        $this->assertSame('Project control', $groups[1]);
        $control = collect($this->nav())->first(fn ($n) => $n instanceof NavigationGroup && $n->getLabel() === 'Project control');
        $this->assertNotContains('Settings', collect($control->getItems())->map(fn ($i) => $i->getLabel())->all());

        // A company admin with no party keeps the standard menu.
        [$groups, $work] = $this->menuFor($this->admin);
        $this->assertSame([], $work);
        $this->assertSame(['Collaborate', 'Plan & build', 'Resources', 'Money', 'Project control'], $groups);
    }
}
