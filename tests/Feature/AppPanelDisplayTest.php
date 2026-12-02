<?php

namespace Tests\Feature;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * App panel display: table defaults, navigation layout and global search.
 */
class AppPanelDisplayTest extends TestCase
{
    use DatabaseTransactions;

    protected User $adminA;

    protected Company $companyA;

    protected Company $companyB;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->companyA = Company::create(['name' => "Display A {$s}", 'code' => "DA{$s}", 'status' => 'active', 'is_active' => true]);
        $this->companyB = Company::create(['name' => "Display B {$s}", 'code' => "DB{$s}", 'status' => 'active', 'is_active' => true]);
        $this->adminA = User::create(['name' => 'Display admin', 'email' => "display_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->companyA->id, 'user_type' => 'company_admin', 'is_active' => true, 'email_verified_at' => now()]);

        // A fully-provisioned company: every module enabled, so every page is reachable.
        foreach (array_keys(\App\Models\Module::$availableModules) as $code) {
            $this->companyA->enableModule($code);
        }

        Filament::setCurrentPanel('app');
        $this->actingAs($this->adminA);
    }

    public function test_every_resource_list_page_renders(): void
    {
        $failures = [];

        foreach (Filament::getPanel('app')->getResources() as $resource) {
            $index = $resource::getPages()['index'] ?? null;
            if (! $index) {
                continue;
            }

            try {
                Livewire::test($index->getPage())->assertOk();
            } catch (\Throwable $e) {
                $failures[] = class_basename($resource).': '.strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "List pages failing to render:\n- ".implode("\n- ", $failures));
    }

    /**
     * Create and edit forms are where components link to each other
     * (client, asset, assignee, project pickers). Each must render, and a
     * company's dropdowns must never offer another company's records.
     */
    public function test_every_create_and_edit_form_renders(): void
    {
        $failures = [];

        foreach (Filament::getPanel('app')->getResources() as $resource) {
            $pages = $resource::getPages();

            if (isset($pages['create'])) {
                try {
                    Livewire::test($pages['create']->getPage())->assertOk();
                } catch (\Throwable $e) {
                    $failures[] = class_basename($resource).' create: '.strtok($e->getMessage(), "\n");
                }
            }

            $record = isset($pages['edit']) ? $resource::getEloquentQuery()->first() : null;
            if ($record) {
                try {
                    Livewire::test($pages['edit']->getPage(), ['record' => $record->getRouteKey()])->assertOk();
                } catch (\Throwable $e) {
                    $failures[] = class_basename($resource).' edit: '.strtok($e->getMessage(), "\n");
                }
            }
        }

        $this->assertSame([], $failures, "Forms failing to render:\n- ".implode("\n- ", $failures));
    }

    public function test_work_order_assignee_dropdown_lists_own_company_only(): void
    {
        $other = Company::create(['name' => 'Other '.uniqid(), 'code' => 'OT'.uniqid(), 'status' => 'active', 'is_active' => true]);
        $outsider = User::create(['name' => 'Outsider '.uniqid(), 'email' => 'out_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $other->id, 'user_type' => 'member', 'is_active' => true]);

        $page = Livewire::test(\App\Filament\App\Resources\WorkOrderResource\Pages\CreateWorkOrder::class);
        $field = $page->instance()->form->getComponent(fn ($c) => $c instanceof \Filament\Forms\Components\Select && $c->getName() === 'assigned_to');
        $options = $field->getOptions();

        $this->assertArrayHasKey($this->adminA->id, $options);
        $this->assertArrayNotHasKey($outsider->id, $options, 'assignee dropdown must not list other companies\' users');
    }

    public function test_admin_and_client_panel_list_pages_render(): void
    {
        $super = User::create(['name' => 'Super', 'email' => 'super_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'user_type' => 'super_admin', 'is_active' => true, 'email_verified_at' => now()]);
        $client = User::create(['name' => 'Client', 'email' => 'client_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->companyA->id, 'user_type' => 'client', 'is_active' => true, 'email_verified_at' => now()]);

        $failures = [];
        foreach (['admin' => $super, 'client' => $client] as $panel => $user) {
            Filament::setCurrentPanel($panel);
            $this->actingAs($user);

            foreach (Filament::getPanel($panel)->getResources() as $resource) {
                $index = $resource::getPages()['index'] ?? null;
                if (! $index) {
                    continue;
                }

                try {
                    Livewire::test($index->getPage())->assertOk();
                } catch (\Throwable $e) {
                    $failures[] = "{$panel}/".class_basename($resource).': '.strtok($e->getMessage(), "\n");
                }
            }
        }

        $this->assertSame([], $failures, "List pages failing to render:\n- ".implode("\n- ", $failures));
    }

    public function test_every_project_module_page_renders(): void
    {
        $project = CdeProject::create(['name' => 'Display project', 'code' => 'DP'.uniqid(), 'company_id' => $this->companyA->id, 'status' => 'active']);
        foreach (array_keys(\App\Models\Module::$availableModules) as $code) {
            $this->companyA->enableModule($code);
            $project->enableModule($code);
        }

        $failures = [];
        foreach (\App\Filament\App\Resources\CdeProjectResource::getPages() as $key => $page) {
            if (! str_starts_with($key, 'module-') && $key !== 'view') {
                continue;
            }

            try {
                Livewire::test($page->getPage(), ['record' => $project->getRouteKey()])->assertOk();
            } catch (\Throwable $e) {
                $failures[] = "{$key}: ".strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "Module pages failing to render:\n- ".implode("\n- ", $failures));
    }

    public function test_table_defaults_apply_and_explicit_settings_win(): void
    {
        $table = Table::make(Livewire::test(\App\Filament\App\Pages\CompanyBackups::class)->instance());

        $this->assertTrue($table->isStriped());
        $this->assertSame(25, $table->getDefaultPaginationPageOption());

        $this->assertTrue(TextColumn::make('created_at')->isToggledHiddenByDefault());
        $this->assertFalse(TextColumn::make('name')->isToggledHiddenByDefault());
        $this->assertTrue(TextColumn::make('name')->isToggleable());
        $this->assertSame('lg', TextColumn::make('client.email')->getVisibleFrom());

        // A table's own choice overrides the default.
        $this->assertFalse(TextColumn::make('created_at')->toggleable(isToggledHiddenByDefault: false)->isToggledHiddenByDefault());
    }

    public function test_navigation_groups_are_short_and_ordered(): void
    {
        $groups = collect(Filament::getPanel('app')->getNavigation())
            ->mapWithKeys(fn ($group) => [(string) $group->getLabel() => count($group->getItems())]);

        $order = $groups->keys()->filter()->values()->all();
        $expected = array_values(array_intersect(['Dashboard', 'Projects', 'Site', 'Commercial', 'Setup', 'Admin'], $order));
        $this->assertSame($expected, $order, 'Navigation groups must follow the declared order');

        foreach ($groups as $label => $count) {
            $this->assertLessThanOrEqual(8, $count, "Navigation group '{$label}' has {$count} items — split it");
        }
    }

    public function test_global_search_finds_own_records_only(): void
    {
        $term = 'Zebra'.uniqid();

        CdeProject::create(['name' => "{$term} Bridge", 'code' => 'A'.uniqid(), 'company_id' => $this->companyA->id, 'status' => 'active']);
        CdeProject::withoutGlobalScopes()->create(['name' => "{$term} Tunnel", 'code' => 'B'.uniqid(), 'company_id' => $this->companyB->id, 'status' => 'active']);

        $results = Filament::getPanel('app')->getGlobalSearchProvider()->getResults($term);
        $titles = collect($results?->getCategories() ?? [])->flatten()->map(fn ($r) => (string) $r->title)->all();

        $this->assertContains("{$term} Bridge", $titles);

        // Every searchable resource must be company-scoped (Shield's global roles are not).
        foreach (Filament::getPanel('app')->getResources() as $resource) {
            if ($resource::canGloballySearch()) {
                $this->assertContains(\App\Models\Concerns\BelongsToCompany::class, class_uses_recursive($resource::getModel()), class_basename($resource).' is globally searchable but its model is not company-scoped');
            }
        }
        $this->assertNotContains("{$term} Tunnel", $titles);
    }
}
