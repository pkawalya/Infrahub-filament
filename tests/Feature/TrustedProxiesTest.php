<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The visitor IP drives login rate limits, IP blocking, geo restriction
 * and audit logs, so only Cloudflare may vouch for it.
 */
class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/ip', fn () => response()->json([
            'ip' => request()->ip(),
            'secure' => request()->isSecure(),
        ]));
    }

    public function test_a_direct_visitor_cannot_spoof_their_ip(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(['X-Forwarded-For' => '10.9.9.9'])
            ->getJson('/_test/ip')
            ->assertJson(['ip' => '203.0.113.9']);
    }

    public function test_cloudflare_passes_the_real_visitor_ip_and_https(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '104.16.1.1']) // Cloudflare edge
            ->withHeaders(['X-Forwarded-For' => '41.210.140.5', 'X-Forwarded-Proto' => 'https'])
            ->getJson('/_test/ip')
            ->assertJson(['ip' => '41.210.140.5', 'secure' => true]);
    }

    public function test_cloudflare_ipv6_edge_is_trusted(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '2606:4700::1111'])
            ->withHeaders(['X-Forwarded-For' => '41.210.140.5'])
            ->getJson('/_test/ip')
            ->assertJson(['ip' => '41.210.140.5']);
    }
}
