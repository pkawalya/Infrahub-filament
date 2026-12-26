<?php

namespace App\Services\Webhooks;

use App\Models\CompanyWebhook;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WebhookDispatcher
{
    private const TIMEOUT_SECONDS = 5;

    /**
     * Validate a webhook URL against SSRF vectors.
     *
     * Allows only https (or http in local/testing) and rejects loopback,
     * link-local, private, and reserved IP ranges.
     */
    public function isSafeUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);
        $allowedSchemes = app()->environment(['local', 'testing'])
            ? ['https', 'http']
            : ['https'];

        if (! in_array($scheme, $allowedSchemes, true)) {
            return false;
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === '' || $this->isBlockedHostname($host)) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicIp($host);
        }

        $ips = $this->resolveHostIps($host);
        if ($ips === []) {
            // In testing, fake domains (e.g. hooks.example.test) may not exist in DNS
            // while Http::fake() intercepts delivery before any socket is opened.
            return app()->environment('testing');
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Dispatch an event to all active webhooks for the given company subscribed to it.
     *
     * @return int Number of webhooks that accepted the delivery (2xx).
     */
    public function dispatch(int $companyId, string $event, array $payload): int
    {
        $webhooks = CompanyWebhook::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->get();

        $delivered = 0;

        foreach ($webhooks as $webhook) {
            if (! $webhook->subscribesTo($event)) {
                continue;
            }

            $result = $this->deliver($webhook, $event, $payload);
            if ($result['ok']) {
                $delivered++;
            }
        }

        return $delivered;
    }

    /**
     * Send a test webhook.ping event to a specific webhook endpoint.
     *
     * @return array{ok: bool, status: ?int, error: ?string}
     */
    public function ping(CompanyWebhook $webhook): array
    {
        return $this->deliver($webhook, 'webhook.ping', [
            'message' => 'Test ping from InfraHub',
            'webhook_id' => $webhook->id,
            'webhook_name' => $webhook->name,
        ]);
    }

    /**
     * Sign and POST the webhook payload, recording delivery telemetry on the model.
     *
     * @return array{ok: bool, status: ?int, error: ?string}
     */
    private function deliver(CompanyWebhook $webhook, string $event, array $payload): array
    {
        if (! $this->isSafeUrl((string) $webhook->url)) {
            $error = 'Blocked unsafe webhook URL.';
            $this->recordOutcome($webhook, null, $error);

            return ['ok' => false, 'status' => null, 'error' => $error];
        }

        $body = json_encode([
            'event' => $event,
            'timestamp' => now()->toIso8601String(),
            'company_id' => $webhook->company_id,
            'data' => $payload,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            $error = 'Failed to encode webhook payload as JSON.';
            $this->recordOutcome($webhook, null, $error);

            return ['ok' => false, 'status' => null, 'error' => $error];
        }

        $signature = 'sha256='.hash_hmac('sha256', $body, (string) $webhook->secret);

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'X-InfraHub-Signature' => $signature,
                    'X-InfraHub-Event' => $event,
                    'User-Agent' => 'InfraHub-Webhooks/1.0',
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url);

            $status = $response->status();
            $ok = $response->successful();
            $error = $ok ? null : Str::limit("HTTP {$status}: ".trim($response->body()), 1000);

            $this->recordOutcome($webhook, $status, $error);

            return [
                'ok' => $ok,
                'status' => $status,
                'error' => $error,
            ];
        } catch (\Throwable $e) {
            $error = Str::limit($e->getMessage(), 1000);
            $this->recordOutcome($webhook, null, $error);

            Log::warning('Webhook delivery failed', [
                'webhook_id' => $webhook->id,
                'company_id' => $webhook->company_id,
                'event' => $event,
                'error' => $error,
            ]);

            return [
                'ok' => false,
                'status' => null,
                'error' => $error,
            ];
        }
    }

    private function recordOutcome(CompanyWebhook $webhook, ?int $statusCode, ?string $error): void
    {
        // Only when it breaks, not on every failed delivery after that.
        if ($error && ! $webhook->last_error) {
            app(\App\Services\ModuleNotificationService::class)->notifyCompanyAdmins('webhook-failing', (int) $webhook->company_id, [
                'webhook' => $webhook->name, 'message' => Str::limit($error, 160),
            ], \App\Support\RecordUrl::for($webhook));
        }

        $webhook->forceFill([
            'last_triggered_at' => now(),
            'last_status_code' => $statusCode,
            'last_error' => $error,
        ])->saveQuietly();
    }

    private function isBlockedHostname(string $host): bool
    {
        if (in_array($host, ['localhost', 'localhost.localdomain', 'metadata.google.internal'], true)) {
            return true;
        }

        return str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal');
    }

    private function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Explicitly reject IPv4-mapped IPv6 addresses pointing to non-public IPv4 (e.g. ::ffff:127.0.0.1).
        if (str_contains($ip, ':')) {
            $packed = @inet_pton($ip);
            if ($packed === false) {
                return false;
            }
            if (str_starts_with($packed, str_repeat("\x00", 10)."\xff\xff")) {
                $ipv4 = inet_ntop(substr($packed, 12, 4));

                return $ipv4 !== false
                    && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function resolveHostIps(string $host): array
    {
        $ips = [];

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                } elseif (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }

        return array_values(array_unique($ips));
    }
}
