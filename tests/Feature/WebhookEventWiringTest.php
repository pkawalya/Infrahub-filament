<?php

namespace Tests\Feature;

use App\Models\Boq;
use App\Models\BoqItem;
use App\Models\BoqMaterialUsage;
use App\Models\BoqVarianceAlert;
use App\Models\CdeDocument;
use App\Models\CdeFolder;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\CompanyWebhook;
use App\Models\ProjectParty;
use App\Models\SafetyIncident;
use App\Models\User;
use App\Services\BoqVarianceService;
use App\Services\Documents\DocumentReview;
use App\Services\ProjectVisibility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebhookEventWiringTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private Company $otherCompany;

    private CdeProject $project;

    private User $admin;

    private User $contractor;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create([
            'name' => "Webhook Co {$s}",
            'slug' => "webhook-co-{$s}",
            'is_active' => true,
        ]);
        $this->otherCompany = Company::create([
            'name' => "Other Co {$s}",
            'slug' => "other-co-{$s}",
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => "admin-{$s}@test.com",
            'password' => bcrypt('x'),
            'company_id' => $this->company->id,
            'user_type' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        $this->contractor = User::create([
            'name' => 'Contractor',
            'email' => "contractor-{$s}@test.com",
            'password' => bcrypt('x'),
            'company_id' => $this->company->id,
            'user_type' => 'manager',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Webhook Bridge',
            'code' => 'WB',
            'status' => 'active',
        ]);

        foreach (['cde', 'task_workflow', 'core'] as $module) {
            $this->company->enableModule($module);
            $this->project->enableModule($module);
        }

        $contractorParty = ProjectParty::withoutGlobalScopes()->create([
            'cde_project_id' => $this->project->id,
            'company_id' => $this->company->id,
            'role' => 'main_contractor',
            'name' => 'Main Contractor',
        ]);

        DB::table('cde_project_members')->insert([
            'cde_project_id' => $this->project->id,
            'user_id' => $this->contractor->id,
            'role' => 'member',
            'project_party_id' => $contractorParty->id,
        ]);

        ProjectVisibility::forget();
        $this->actingAs($this->admin);
    }

    private function createWebhook(Company $company, string $url, array $events, bool $active = true, string $secret = 'test-secret-123'): CompanyWebhook
    {
        return CompanyWebhook::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Hook '.uniqid(),
            'url' => $url,
            'secret' => $secret,
            'events' => $events,
            'is_active' => $active,
        ]);
    }

    public function test_creating_safety_incident_dispatches_signed_webhook_only_to_matching_active_endpoints(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $activeUrl = 'https://hooks.example.test/sheq-active';
        $inactiveUrl = 'https://hooks.example.test/sheq-inactive';
        $otherCompanyUrl = 'https://hooks.example.test/sheq-other';
        $unsubscribedUrl = 'https://hooks.example.test/sheq-unsubscribed';

        $secret = 'sheq-signing-secret';
        $this->createWebhook($this->company, $activeUrl, ['sheq.incident_reported'], true, $secret);
        $this->createWebhook($this->company, $inactiveUrl, ['sheq.incident_reported'], false, $secret);
        $this->createWebhook($this->otherCompany, $otherCompanyUrl, ['sheq.incident_reported'], true, $secret);
        $this->createWebhook($this->company, $unsubscribedUrl, ['document.approved'], true, $secret);

        $incident = SafetyIncident::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'incident_number' => 'INC-'.uniqid(),
            'title' => 'Scaffolding slip',
            'type' => 'near_miss',
            'severity' => 'high',
            'status' => 'reported',
            'incident_date' => now(),
            'reported_by' => $this->admin->id,
            'is_ptw' => false,
        ]);

        // PTW records must NOT fire sheq.incident_reported
        SafetyIncident::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'incident_number' => 'PTW-'.uniqid(),
            'title' => 'Hot work permit',
            'type' => 'other',
            'severity' => 'low',
            'status' => 'reported',
            'incident_date' => now(),
            'reported_by' => $this->admin->id,
            'is_ptw' => true,
        ]);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($activeUrl, $secret, $incident): bool {
            if ($request->url() !== $activeUrl) {
                return false;
            }

            $body = $request->body();
            $expectedSignature = 'sha256='.hash_hmac('sha256', $body, $secret);
            $decoded = json_decode($body, true);

            return $request->header('X-InfraHub-Event')[0] === 'sheq.incident_reported'
                && $request->header('X-InfraHub-Signature')[0] === $expectedSignature
                && $decoded['event'] === 'sheq.incident_reported'
                && $decoded['company_id'] === $this->company->id
                && $decoded['data'] === [
                    'id' => $incident->id,
                    'incident_number' => $incident->incident_number,
                    'title' => $incident->title,
                    'severity' => $incident->severity,
                    'type' => $incident->type,
                    'project_id' => $this->project->id,
                ];
        });
        Http::assertNotSent(fn (Request $r) => in_array($r->url(), [$inactiveUrl, $otherCompanyUrl, $unsubscribedUrl], true));
    }

    public function test_new_boq_variance_alert_dispatches_signed_webhook_once_per_new_alert(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $activeUrl = 'https://hooks.example.test/boq-active';
        $inactiveUrl = 'https://hooks.example.test/boq-inactive';
        $otherCompanyUrl = 'https://hooks.example.test/boq-other';

        $secret = 'boq-signing-secret';
        $this->createWebhook($this->company, $activeUrl, ['boq.variance_alert'], true, $secret);
        $this->createWebhook($this->company, $inactiveUrl, ['boq.variance_alert'], false, $secret);
        $this->createWebhook($this->otherCompany, $otherCompanyUrl, ['boq.variance_alert'], true, $secret);

        $boq = Boq::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'boq_number' => 'BOQ-'.uniqid(),
            'name' => 'Main Works',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        $item = BoqItem::create([
            'boq_id' => $boq->id,
            'description' => 'Concrete m3',
            'unit' => 'm3',
            'quantity' => 100,
            'unit_rate' => 50,
            'amount' => 5000,
            'category' => 'material',
        ]);

        BoqMaterialUsage::create([
            'boq_item_id' => $item->id,
            'quantity_used' => 125,
            'usage_date' => today(),
            'recorded_by' => $this->admin->id,
        ]);

        $service = app(BoqVarianceService::class);
        $service->syncBoq($boq->fresh('items'));

        $alert = BoqVarianceAlert::where('boq_item_id', $item->id)->firstOrFail();

        // Subsequent escalation updates the existing alert in place and must NOT dispatch again
        BoqMaterialUsage::create([
            'boq_item_id' => $item->id,
            'quantity_used' => 10,
            'usage_date' => today(),
            'recorded_by' => $this->admin->id,
        ]);
        $service->syncBoq($boq->fresh('items'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($activeUrl, $secret, $boq, $item, $alert): bool {
            if ($request->url() !== $activeUrl) {
                return false;
            }

            $body = $request->body();
            $expectedSignature = 'sha256='.hash_hmac('sha256', $body, $secret);
            $decoded = json_decode($body, true);

            return $request->header('X-InfraHub-Event')[0] === 'boq.variance_alert'
                && $request->header('X-InfraHub-Signature')[0] === $expectedSignature
                && $decoded['event'] === 'boq.variance_alert'
                && $decoded['company_id'] === $this->company->id
                && $decoded['data']['id'] === $alert->id
                && $decoded['data']['boq_id'] === $boq->id
                && $decoded['data']['boq_item_id'] === $item->id
                && $decoded['data']['project_id'] === $this->project->id
                && $decoded['data']['severity'] === 'high'
                && $decoded['data']['alert_type'] === 'quantity_exceeded'
                && (float) $decoded['data']['variance_percent'] === 25.0;
        });
        Http::assertNotSent(fn (Request $r) => in_array($r->url(), [$inactiveUrl, $otherCompanyUrl], true));
    }

    public function test_approving_document_dispatches_signed_webhook_and_failures_do_not_break_approval(): void
    {
        Http::fake(['*' => Http::response('Upstream failure', 500)]);

        $activeUrl = 'https://hooks.example.test/doc-active';
        $inactiveUrl = 'https://hooks.example.test/doc-inactive';
        $otherCompanyUrl = 'https://hooks.example.test/doc-other';

        $secret = 'doc-signing-secret';
        $this->createWebhook($this->company, $activeUrl, ['document.approved'], true, $secret);
        $this->createWebhook($this->company, $inactiveUrl, ['document.approved'], false, $secret);
        $this->createWebhook($this->otherCompany, $otherCompanyUrl, ['document.approved'], true, $secret);

        $folder = CdeFolder::withoutGlobalScopes()->firstOrCreate([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'name' => 'Specs',
        ]);

        $doc = CdeDocument::withoutGlobalScopes()->create([
            'cde_folder_id' => $folder->id,
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Foundation Spec',
            'document_number' => 'DOC-'.uniqid(),
            'status' => 'wip',
            'revision' => 'P01',
            'discipline' => 'civil',
            'file_type' => 'pdf',
            'uploaded_by' => $this->contractor->id,
        ]);

        $review = app(DocumentReview::class);
        $this->actingAs($this->contractor);
        $review->submit($doc, $this->contractor);

        $this->actingAs($this->admin);
        $review->approve($doc, $this->admin);

        // Even with HTTP 500 from webhook receiver, approval persists cleanly
        $this->assertSame('approved', CdeDocument::withoutGlobalScopes()->findOrFail($doc->id)->status);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($activeUrl, $secret, $doc): bool {
            if ($request->url() !== $activeUrl) {
                return false;
            }

            $body = $request->body();
            $expectedSignature = 'sha256='.hash_hmac('sha256', $body, $secret);
            $decoded = json_decode($body, true);

            return $request->header('X-InfraHub-Event')[0] === 'document.approved'
                && $request->header('X-InfraHub-Signature')[0] === $expectedSignature
                && $decoded['event'] === 'document.approved'
                && $decoded['company_id'] === $this->company->id
                && $decoded['data'] === [
                    'id' => $doc->id,
                    'number' => $doc->document_number,
                    'title' => $doc->title,
                    'project_id' => $this->project->id,
                    'approved_by' => $this->admin->id,
                ];
        });
        Http::assertNotSent(fn (Request $r) => in_array($r->url(), [$inactiveUrl, $otherCompanyUrl], true));
    }
}
