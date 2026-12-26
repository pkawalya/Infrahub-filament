<?php

namespace Tests\Feature;

use App\Filament\App\Pages\AccessLevelsPage;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyMembership;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConfigurableAccessLevelsTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private Company $other;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('app');
        $s = uniqid();
        $this->company = Company::create(['name' => "Alpha {$s}", 'slug' => "alpha-{$s}", 'is_active' => true]);
        $this->other = Company::create(['name' => "Beta {$s}", 'slug' => "beta-{$s}", 'is_active' => true]);
        $this->admin = User::create([
            'name' => 'Admin', 'email' => "admin-{$s}@test.com", 'password' => bcrypt('x'),
            'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'bypass_2fa' => true,
        ])->fresh();
        $this->actingAs($this->admin);
    }

    public function test_company_defaults_fall_back_to_built_in_levels(): void
    {
        $this->assertSame(CompanyMembership::LEVELS, CompanyMembership::levelsFor($this->company));
        $this->assertSame('Field / technician', CompanyMembership::levelLabel('technician', $this->company));
    }

    public function test_custom_labels_descriptions_and_default_roles_are_scoped_per_company(): void
    {
        $service = app(CompanyMembership::class);
        $ownRole = Role::create(['name' => 'Site QA '.uniqid(), 'guard_name' => 'web', 'company_id' => $this->company->id]);
        $otherRole = Role::create(['name' => 'Other QA '.uniqid(), 'guard_name' => 'web', 'company_id' => $this->other->id]);
        $superRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web', 'company_id' => null]);

        $service->saveLevels($this->company, [
            'technician' => [
                'label' => 'Site Engineer',
                'description' => 'Handles site inspections and diaries.',
                'role_ids' => [$ownRole->id, $otherRole->id, $superRole->id],
            ],
        ]);

        $this->company->refresh();
        $this->assertSame('Site Engineer', CompanyMembership::levelLabel('technician', $this->company));
        $this->assertSame('Handles site inspections and diaries.', CompanyMembership::levelDescriptions($this->company)['technician']);
        // Other company is unaffected
        $this->assertSame('Field / technician', CompanyMembership::levelLabel('technician', $this->other));
        // Only this company's custom role is kept (never other company's or super_admin)
        $this->assertSame([$ownRole->id], $service->defaultRoleIdsFor('technician', $this->company));

        // Granting the level attaches the default custom role
        $person = User::create([
            'name' => 'Sam', 'email' => 'sam-'.uniqid().'@test.com', 'password' => bcrypt('x'),
            'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true,
            'email_verified_at' => now(), 'bypass_2fa' => true,
        ]);
        $service->grant($person, $this->company, 'technician');
        $this->assertTrue($person->fresh()->hasRole($ownRole->name));
    }

    public function test_access_levels_page_saves_and_restores_defaults(): void
    {
        Livewire::test(AccessLevelsPage::class)
            ->assertOk()
            ->set('data.manager.label', 'Project Director')
            ->set('data.manager.description', 'Leads all project delivery.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Project Director', CompanyMembership::levelLabel('manager', $this->company->fresh()));

        Livewire::test(AccessLevelsPage::class)
            ->callAction('reset');

        $this->assertSame('Manager', CompanyMembership::levelLabel('manager', $this->company->fresh()));
        $this->assertArrayNotHasKey('access_levels', $this->company->fresh()->settings ?? []);
    }

    public function test_non_admin_cannot_open_access_levels_page(): void
    {
        $member = User::create([
            'name' => 'Member', 'email' => 'mem-'.uniqid().'@test.com', 'password' => bcrypt('x'),
            'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true,
            'email_verified_at' => now(), 'bypass_2fa' => true,
        ])->fresh();
        $this->actingAs($member);

        $this->assertFalse(AccessLevelsPage::canAccess());
    }
}
