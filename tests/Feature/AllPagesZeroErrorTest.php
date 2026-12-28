<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages as AdminPages;
use App\Filament\App\Pages as AppPages;
use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Resources\CdeProjectResource\Pages\Modules;
use App\Filament\Client\Pages as ClientPages;
use App\Filament\Client\Resources\ClientDocumentResource;
use App\Filament\Client\Resources\ClientInvoiceResource;
use App\Filament\Client\Resources\ClientProjectResource;
use App\Models\CdeDocument;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\Client;
use App\Models\Company;
use App\Models\CrewAttendance;
use App\Models\Invoice;
use App\Models\Module;
use App\Models\Ncr;
use App\Models\SafetyIncident;
use App\Models\SheqRiskAssessment;
use App\Models\ToolboxTalk;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Full Page & Route Zero-Error Verification Suite.
 *
 * Proves that every Filament App page, App resource index, Project module page
 * (including all 8 SHEQ tabs), printable SHEQ Safety Pack, Client portal page,
 * Admin panel page/resource, and Mobile PWA route renders with HTTP 200 and
 * zero Blade/Livewire exceptions.
 */
class AllPagesZeroErrorTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $superAdmin;

    private User $companyAdmin;

    private User $clientUser;

    private Client $client;

    private CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();

        $this->company = Company::create([
            'name' => "ZeroErr Co {$s}",
            'slug' => "zeroerr-{$s}",
            'code' => "ZE{$s}",
            'status' => 'active',
            'is_active' => true,
            'billing_cycle' => 'unlimited',
        ]);

        foreach (array_keys(Module::$availableModules) as $code) {
            $this->company->enableModule($code);
        }

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => "super_{$s}@test.com",
            'password' => bcrypt('password'),
            'user_type' => 'super_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        $this->companyAdmin = User::create([
            'name' => 'Company Admin',
            'email' => "cadmin_{$s}@test.com",
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'user_type' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        $this->clientUser = User::create([
            'name' => 'Client User',
            'email' => "client_{$s}@test.com",
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'user_type' => 'client',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        $this->client = Client::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'user_id' => $this->clientUser->id,
            'name' => "Acme Client {$s}",
            'email' => "acme_{$s}@test.com",
            'is_active' => true,
        ]);

        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'client_id' => $this->client->id,
            'name' => "Highway Interchange {$s}",
            'code' => "HWY{$s}",
            'status' => 'active',
        ]);

        foreach (array_keys(Module::$availableModules) as $code) {
            $this->project->enableModule($code);
        }

        // Seed representative domain records so tables, widgets, and printable reports render real rows
        SafetyIncident::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'incident_number' => "INC-{$s}",
            'title' => 'Sample Near Miss',
            'type' => 'near_miss',
            'severity' => 'minor',
            'status' => 'reported',
            'incident_date' => now(),
            'reported_by' => $this->companyAdmin->id,
        ]);

        SafetyIncident::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'incident_number' => "PTW-{$s}",
            'ptw_number' => "PTW-{$s}",
            'title' => 'Hot Work Permit Bay 1',
            'type' => 'other',
            'severity' => 'minor',
            'status' => 'reported',
            'incident_date' => now(),
            'reported_by' => $this->companyAdmin->id,
            'is_ptw' => true,
            'ptw_type' => 'hot_work',
            'ptw_status' => 'active',
            'ptw_valid_from' => now()->subHour(),
            'ptw_valid_until' => now()->addHours(8),
        ]);

        Ncr::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'ncr_number' => "NCR-{$s}",
            'title' => 'Concrete Slump Variance',
            'type' => 'product',
            'severity' => 'minor',
            'status' => 'open',
            'due_date' => today()->addDays(5),
            'reported_by' => $this->companyAdmin->id,
        ]);

        SheqRiskAssessment::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'risk_number' => "RSK-{$s}",
            'title' => 'Deep Trench Excavation',
            'category' => 'safety',
            'hazard' => 'Wall collapse',
            'likelihood' => 3,
            'severity' => 4,
            'controls' => 'Shoring & daily inspection',
            'residual_likelihood' => 1,
            'residual_severity' => 3,
            'created_by' => $this->companyAdmin->id,
        ]);

        ToolboxTalk::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Morning Working at Height Briefing',
            'topic' => 'working_at_height',
            'conducted_date' => now(),
            'conducted_by' => $this->companyAdmin->id,
            'attendees' => ['Alice', 'Bob'],
        ]);

        CrewAttendance::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'user_id' => $this->companyAdmin->id,
            'attendance_date' => today(),
            'hours_worked' => 8,
            'overtime_hours' => 0,
            'status' => 'present',
        ]);

        $folder = CdeFolder::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'name' => 'General',
            'suitability_code' => 'WIP',
        ]);

        CdeDocument::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'cde_folder_id' => $folder->id,
            'document_number' => "DOC-{$s}",
            'title' => 'Foundation Layout Rev A',
            'discipline' => 'civil',
            'status' => 'approved',
            'revision' => 'A',
            'uploaded_by' => $this->companyAdmin->id,
        ]);

        Invoice::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'client_id' => $this->client->id,
            'invoice_number' => "INV-{$s}",
            'status' => 'sent',
            'issue_date' => today(),
            'due_date' => today()->addDays(30),
            'subtotal' => 10000,
            'tax_amount' => 1500,
            'total_amount' => 11500,
            'created_by' => $this->companyAdmin->id,
        ]);
    }

    public function test_every_filament_app_page_renders_http_200(): void
    {
        Filament::setCurrentPanel('app');
        $this->actingAs($this->companyAdmin);

        $pages = [
            AppPages\Dashboard::class,
            AppPages\AiAssistant::class,
            AppPages\AccessLevelsPage::class,
            AppPages\OfflineForms::class,
            AppPages\WorkflowSettingsPage::class,
            AppPages\CompanyConfigOptions::class,
            AppPages\CompanyBackups::class,
            AppPages\CompanyTrash::class,
            AppPages\ActivityLogPage::class,
            AppPages\ActiveSessions::class,
            AppPages\ChangePassword::class,
            AppPages\ClientPortalSettings::class,
            AppPages\CompanyBranding::class,
            AppPages\UpgradePlan::class,
            AppPages\ProjectStandardsPage::class,
            \App\Filament\Pages\SystemSettings::class,
        ];

        $failures = [];
        foreach ($pages as $pageClass) {
            try {
                // ChangePassword intentionally redirects to dashboard unless must_change_password is true
                $forced = $pageClass === AppPages\ChangePassword::class;
                if ($forced) {
                    $this->companyAdmin->forceFill(['must_change_password' => true])->save();
                    $this->actingAs($this->companyAdmin->fresh());
                }

                $url = $pageClass::getUrl(panel: 'app');
                $response = $this->get($url);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = class_basename($pageClass)." ({$url}) -> HTTP {$response->getStatusCode()}{$exception}";
                }

                if ($forced) {
                    $this->companyAdmin->forceFill(['must_change_password' => false])->save();
                    $this->actingAs($this->companyAdmin->fresh());
                }
            } catch (\Throwable $e) {
                $failures[] = class_basename($pageClass).' -> EXCEPTION: '.strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "App pages failed:\n- ".implode("\n- ", $failures));
    }

    public function test_every_filament_app_resource_index_renders_http_200(): void
    {
        Filament::setCurrentPanel('app');
        $this->actingAs($this->companyAdmin);

        $resources = Filament::getPanel('app')->getResources();
        $this->assertNotEmpty($resources);

        $failures = [];
        foreach ($resources as $resource) {
            $pages = $resource::getPages();
            if (! isset($pages['index'])) {
                continue;
            }

            try {
                $url = $resource::getUrl('index', panel: 'app');
                $response = $this->get($url);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = class_basename($resource)." ({$url}) -> HTTP {$response->getStatusCode()}{$exception}";
                }
            } catch (\Throwable $e) {
                $failures[] = class_basename($resource).' -> EXCEPTION: '.strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "App resource index pages failed:\n- ".implode("\n- ", $failures));
    }

    public function test_every_project_module_page_renders_http_200(): void
    {
        Filament::setCurrentPanel('app');
        $this->actingAs($this->companyAdmin);

        $moduleKeys = [
            'view',
            'data-health',
            'my-actions',
            'module-sheq',
            'module-boq-management',
            'module-cde',
            'module-inventory',
            'module-planning-progress',
            'module-cost-contracts',
            'module-financials',
            'module-task-workflow',
            'module-rfi-submittals',
            'module-field-management',
            'module-reporting',
            'module-core',
            'module-subcontractors',
            'module-equipment',
            'module-bidding',
            'module-suggestion-box',
        ];

        $failures = [];
        foreach ($moduleKeys as $key) {
            try {
                $url = CdeProjectResource::getUrl($key, ['record' => $this->project], panel: 'app');
                $response = $this->get($url);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = "{$key} ({$url}) -> HTTP {$response->getStatusCode()}{$exception}";
                }
            } catch (\Throwable $e) {
                $failures[] = "{$key} -> EXCEPTION: ".strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "Project module pages failed:\n- ".implode("\n- ", $failures));
    }

    public function test_sheq_page_renders_all_8_tabs_with_zero_errors(): void
    {
        Filament::setCurrentPanel('app');
        $this->actingAs($this->companyAdmin);

        $tabs = ['incidents', 'inspections', 'snags', 'social', 'ncrs', 'permits', 'risks', 'toolbox'];
        $baseUrl = CdeProjectResource::getUrl('module-sheq', ['record' => $this->project], panel: 'app');

        $failures = [];
        foreach ($tabs as $tab) {
            try {
                $url = "{$baseUrl}?tab={$tab}";
                $response = $this->get($url);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = "HTTP tab={$tab} ({$url}) -> HTTP {$response->getStatusCode()}{$exception}";
                }

                Livewire::test(Modules\SheqPage::class, ['record' => $this->project->getRouteKey()])
                    ->set('activeTab', $tab)
                    ->call('$refresh')
                    ->assertOk();
            } catch (\Throwable $e) {
                $failures[] = "tab={$tab} -> EXCEPTION: ".strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "SHEQ tabs failed:\n- ".implode("\n- ", $failures));
    }

    public function test_financials_and_rfi_submittal_tabs_render_with_zero_errors(): void
    {
        Filament::setCurrentPanel('app');
        $this->actingAs($this->companyAdmin);

        $multiTabPages = [
            'module-financials' => [Modules\FinancialsPage::class, ['invoices', 'receipts', 'expenses', 'quotations']],
            'module-rfi-submittals' => [Modules\RfiSubmittalPage::class, ['rfis', 'submittals']],
        ];

        $failures = [];
        foreach ($multiTabPages as $key => [$pageClass, $tabs]) {
            $baseUrl = CdeProjectResource::getUrl($key, ['record' => $this->project], panel: 'app');
            foreach ($tabs as $tab) {
                try {
                    $response = $this->get("{$baseUrl}?tab={$tab}");
                    if ($response->getStatusCode() !== 200) {
                        $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                        $failures[] = "{$key} tab={$tab} -> HTTP {$response->getStatusCode()}{$exception}";
                    }

                    Livewire::test($pageClass, ['record' => $this->project->getRouteKey()])
                        ->set('activeTab', $tab)
                        ->call('$refresh')
                        ->assertOk();
                } catch (\Throwable $e) {
                    $failures[] = "{$key} tab={$tab} -> EXCEPTION: ".strtok($e->getMessage(), "\n");
                }
            }
        }

        $this->assertSame([], $failures, "Multi-tab module pages failed:\n- ".implode("\n- ", $failures));
    }

    public function test_printable_sheq_safety_pack_renders_http_200(): void
    {
        $this->actingAs($this->companyAdmin);

        $response = $this->get(route('projects.sheq-report', $this->project));
        $response->assertOk();
    }

    public function test_client_panel_pages_and_resources_render_http_200(): void
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->clientUser);

        $urls = [
            'Client Dashboard' => ClientPages\Dashboard::getUrl(panel: 'client'),
            'Client Help' => ClientPages\ClientHelp::getUrl(panel: 'client'),
            'Client ChangePassword' => ClientPages\ChangePassword::getUrl(panel: 'client'),
            'ClientProjectResource' => ClientProjectResource::getUrl('index', panel: 'client'),
            'ClientDocumentResource' => ClientDocumentResource::getUrl('index', panel: 'client'),
            'ClientInvoiceResource' => ClientInvoiceResource::getUrl('index', panel: 'client'),
        ];

        $failures = [];
        foreach ($urls as $label => $url) {
            try {
                $forced = $label === 'Client ChangePassword';
                if ($forced) {
                    $this->clientUser->forceFill(['must_change_password' => true])->save();
                    $this->actingAs($this->clientUser->fresh());
                }

                $response = $this->get($url);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = "{$label} ({$url}) -> HTTP {$response->getStatusCode()}{$exception}";
                }

                if ($forced) {
                    $this->clientUser->forceFill(['must_change_password' => false])->save();
                    $this->actingAs($this->clientUser->fresh());
                }
            } catch (\Throwable $e) {
                $failures[] = "{$label} -> EXCEPTION: ".strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "Client panel pages failed:\n- ".implode("\n- ", $failures));
    }

    public function test_admin_panel_dashboard_pages_and_resources_render_http_200(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->superAdmin);

        $pages = [
            AdminPages\Dashboard::class,
            AdminPages\AddonPricing::class,
            AdminPages\ActiveSessions::class,
            AdminPages\ChangePassword::class,
            AdminPages\AccessControlSettings::class,
            AdminPages\SecurityDashboard::class,
            AdminPages\ServerMonitor::class,
            AdminPages\EditUserManual::class,
            AdminPages\EmailSettings::class,
            \App\Filament\Pages\SystemSettings::class,
        ];

        $failures = [];
        foreach ($pages as $pageClass) {
            try {
                $forced = $pageClass === AdminPages\ChangePassword::class;
                if ($forced) {
                    $this->superAdmin->forceFill(['must_change_password' => true])->save();
                    $this->actingAs($this->superAdmin->fresh());
                }

                $url = $pageClass::getUrl(panel: 'admin');
                $response = $this->get($url);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = 'Admin/'.class_basename($pageClass)." ({$url}) -> HTTP {$response->getStatusCode()}{$exception}";
                }

                if ($forced) {
                    $this->superAdmin->forceFill(['must_change_password' => false])->save();
                    $this->actingAs($this->superAdmin->fresh());
                }
            } catch (\Throwable $e) {
                $failures[] = 'Admin/'.class_basename($pageClass).' -> EXCEPTION: '.strtok($e->getMessage(), "\n");
            }
        }

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            if (! isset($resource::getPages()['index'])) {
                continue;
            }

            try {
                $url = $resource::getUrl('index', panel: 'admin');
                $response = $this->get($url);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = 'Admin/'.class_basename($resource)." ({$url}) -> HTTP {$response->getStatusCode()}{$exception}";
                }
            } catch (\Throwable $e) {
                $failures[] = 'Admin/'.class_basename($resource).' -> EXCEPTION: '.strtok($e->getMessage(), "\n");
            }
        }

        $this->assertSame([], $failures, "Admin panel pages/resources failed:\n- ".implode("\n- ", $failures));
    }

    public function test_mobile_pwa_routes_render_http_200(): void
    {
        $this->actingAs($this->companyAdmin);

        $routes = [
            '/mobile/login',
            '/mobile',
            '/mobile/projects',
            "/mobile/projects/{$this->project->id}",
            '/mobile/safety',
            '/mobile/tasks',
            '/mobile/attendance',
            '/mobile/profile',
            '/mobile/notifications',
            '/mobile/materials',
            '/mobile/report',
            '/mobile/reports',
        ];

        $failures = [];
        foreach ($routes as $uri) {
            try {
                $response = $this->get($uri);
                if ($response->getStatusCode() !== 200) {
                    $exception = $response->exception ? ' :: '.$response->exception->getMessage() : '';
                    $failures[] = "{$uri} -> HTTP {$response->getStatusCode()}{$exception}";
                }
            } catch (\Throwable $e) {
                $failures[] = "{$uri} -> EXCEPTION: ".strtok($e->getMessage(), "\n");
            }
        }

        // Moved pages: old links must still end on a page that works.
        $moved = ['/mobile/forms' => '/mobile/report', '/mobile/diaries' => '/mobile/reports'];
        foreach (['equipment', 'drawings', 'documents', 'financials', 'subcontractors', 'tenders', 'rfis', 'change-orders', 'work-orders', 'quality', 'approvals', 'boq', 'planning', 'suggestions', 'reporting'] as $page) {
            $moved["/mobile/{$page}"] = '/app';
        }
        foreach ($moved as $uri => $target) {
            $this->get($uri)->assertRedirect($target);
        }
        foreach (array_unique($moved) as $target) {
            $status = $this->followingRedirects()->get($target)->getStatusCode();
            if ($status !== 200) {
                $failures[] = "{$target} -> HTTP {$status}";
            }
        }

        $this->assertSame([], $failures, "Mobile PWA routes failed:\n- ".implode("\n- ", $failures));
    }
}
