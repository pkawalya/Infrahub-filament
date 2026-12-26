<?php

namespace Tests\Feature;

use App\Filament\App\Pages\OfflineForms;
use App\Models\Company;
use App\Models\CompanyWebhook;
use App\Models\SafetyIncident;
use App\Models\Task;
use App\Models\User;
use App\Services\Webhooks\WebhookDispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebhookAndOfflineSyncTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $s = uniqid();
        $this->company = Company::create([
            'name' => "Webhook Co {$s}",
            'slug' => "webhook-co-{$s}",
            'is_active' => true,
        ]);

        $this->user = User::create([
            'name' => 'Field Admin',
            'email' => "field-admin-{$s}@test.com",
            'password' => bcrypt('secret123'),
            'company_id' => $this->company->id,
            'user_type' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();
    }

    public function test_ssrf_url_blocking_rejects_private_loopback_metadata_and_bad_schemes(): void
    {
        $dispatcher = app(WebhookDispatcher::class);

        $unsafeUrls = [
            'http://127.0.0.1/webhook',
            'https://127.0.0.1:8443/hook',
            'http://localhost/webhook',
            'https://sub.localhost/hook',
            'http://[::1]/webhook',
            'https://10.0.0.1/internal',
            'https://172.16.0.5/internal',
            'https://192.168.1.10/internal',
            'http://169.254.169.254/latest/meta-data/',
            'https://metadata.google.internal/computeMetadata/v1/',
            'ftp://hooks.example.com/file',
            'file:///etc/passwd',
            'not-a-url',
        ];

        foreach ($unsafeUrls as $url) {
            $this->assertFalse($dispatcher->isSafeUrl($url), "Expected unsafe URL to be blocked: {$url}");
        }

        $this->assertTrue($dispatcher->isSafeUrl('https://hooks.example.com/infrahub'));
    }

    public function test_company_webhook_auto_generates_and_hides_secret(): void
    {
        $webhook = CompanyWebhook::create([
            'company_id' => $this->company->id,
            'name' => 'ERP Hook',
            'url' => 'https://hooks.example.com/erp',
            'events' => ['invoice.issued'],
        ]);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $webhook->secret);
        $this->assertArrayNotHasKey('secret', $webhook->toArray());
    }

    public function test_dispatch_signs_payload_with_hmac_sha256_and_records_telemetry(): void
    {
        Http::fake([
            'https://hooks.example.com/*' => Http::response(['received' => true], 200),
        ]);

        $webhook = CompanyWebhook::create([
            'company_id' => $this->company->id,
            'name' => 'Safety Alerts',
            'url' => 'https://hooks.example.com/safety',
            'events' => ['sheq.incident_reported'],
            'is_active' => true,
        ]);

        // Unrelated event webhook should not be called
        CompanyWebhook::create([
            'company_id' => $this->company->id,
            'name' => 'Invoice Only',
            'url' => 'https://hooks.example.com/invoices',
            'events' => ['invoice.issued'],
            'is_active' => true,
        ]);

        // Unsafe URL webhook should be blocked and not dispatched over HTTP
        $unsafeWebhook = CompanyWebhook::create([
            'company_id' => $this->company->id,
            'name' => 'Blocked Local',
            'url' => 'http://127.0.0.1/internal',
            'events' => ['sheq.incident_reported'],
            'is_active' => true,
        ]);

        $dispatcher = app(WebhookDispatcher::class);
        $delivered = $dispatcher->dispatch($this->company->id, 'sheq.incident_reported', [
            'incident_number' => 'INC-0042',
            'severity' => 'high',
        ]);

        $this->assertSame(1, $delivered);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $request) use ($webhook): bool {
            $expectedSignature = 'sha256='.hash_hmac('sha256', $request->body(), $webhook->secret);
            $decoded = json_decode($request->body(), true);

            return $request->url() === 'https://hooks.example.com/safety'
                && $request->header('X-InfraHub-Signature')[0] === $expectedSignature
                && $request->header('X-InfraHub-Event')[0] === 'sheq.incident_reported'
                && ($decoded['event'] ?? null) === 'sheq.incident_reported'
                && ($decoded['data']['incident_number'] ?? null) === 'INC-0042';
        });

        $webhook->refresh();
        $this->assertSame(200, $webhook->last_status_code);
        $this->assertNull($webhook->last_error);
        $this->assertNotNull($webhook->last_triggered_at);

        $unsafeWebhook->refresh();
        $this->assertNull($unsafeWebhook->last_status_code);
        $this->assertSame('Blocked unsafe webhook URL.', $unsafeWebhook->last_error);
    }

    public function test_ping_sends_test_event_and_returns_result_shape(): void
    {
        Http::fake([
            'https://hooks.example.com/*' => Http::response('pong', 202),
        ]);

        $webhook = CompanyWebhook::create([
            'company_id' => $this->company->id,
            'name' => 'Ping Target',
            'url' => 'https://hooks.example.com/ping',
            'events' => ['document.approved'],
            'is_active' => true,
        ]);

        $result = app(WebhookDispatcher::class)->ping($webhook);

        $this->assertSame(['ok' => true, 'status' => 202, 'error' => null], $result);
        Http::assertSent(fn (HttpClientRequest $request): bool => ($request->header('X-InfraHub-Event')[0] ?? null) === 'webhook.ping');
    }

    public function test_offline_sync_deduplicates_retries_via_idempotency_header(): void
    {
        Sanctum::actingAs($this->user);

        $idempotencyKey = 'field-inc-'.uniqid();
        $payload = [
            'title' => 'Loose guardrail on Pier 4',
            'severity' => 'medium',
            'location' => 'KM 12+400',
        ];

        $first = $this->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->postJson('/api/v1/offline-sync/safety-incidents', $payload);

        $first->assertStatus(201)->assertJson(['success' => true]);
        $createdId = $first->json('id');
        $this->assertNotNull($createdId);

        // Simulated flaky network retry with same X-Idempotency-Key
        $retry = $this->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->postJson('/api/v1/offline-sync/safety-incidents', $payload);

        $retry->assertStatus(201)
            ->assertHeader('X-Idempotency-Replayed', 'true')
            ->assertJson([
                'success' => true,
                'id' => $createdId,
            ]);

        $this->assertSame(
            1,
            SafetyIncident::withoutGlobalScopes()
                ->where('company_id', $this->company->id)
                ->where('title', 'Loose guardrail on Pier 4')
                ->count()
        );
    }

    public function test_offline_sync_generic_deduplicates_via_client_id_and_scopes_per_user(): void
    {
        Sanctum::actingAs($this->user);

        $clientId = 'task-client-'.uniqid();
        $body = [
            'resource' => 'tasks',
            'action' => 'create',
            'client_id' => $clientId,
            'data' => [
                'title' => 'Inspect culvert drainage',
                'priority' => 'high',
            ],
        ];

        $first = $this->postJson('/api/v1/offline-sync/generic', $body);
        $first->assertStatus(201)->assertJson(['success' => true]);
        $firstId = $first->json('id');

        $second = $this->postJson('/api/v1/offline-sync/generic', $body);
        $second->assertStatus(201)
            ->assertHeader('X-Idempotency-Replayed', 'true')
            ->assertJson(['success' => true, 'id' => $firstId]);

        $this->assertSame(
            1,
            Task::withoutGlobalScopes()
                ->where('company_id', $this->company->id)
                ->where('title', 'Inspect culvert drainage')
                ->count()
        );

        // A different user reusing the same client_id gets their own scoped record
        $otherUser = User::create([
            'name' => 'Second Engineer',
            'email' => 'eng-'.uniqid().'@test.com',
            'password' => bcrypt('secret123'),
            'company_id' => $this->company->id,
            'user_type' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        Sanctum::actingAs($otherUser);

        $otherResponse = $this->postJson('/api/v1/offline-sync/generic', $body);
        $otherResponse->assertStatus(201)->assertJson(['success' => true]);
        $this->assertNotSame($firstId, $otherResponse->json('id'));
    }

    public function test_offline_forms_page_is_accessible_and_visible_in_navigation_for_company_users(): void
    {
        auth()->logout();
        $this->assertFalse(OfflineForms::canAccess());
        $this->assertFalse(OfflineForms::shouldRegisterNavigation());

        $this->actingAs($this->user);
        $this->assertTrue(OfflineForms::canAccess());
        $this->assertTrue(OfflineForms::shouldRegisterNavigation());
    }
}
