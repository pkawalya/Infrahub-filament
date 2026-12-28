<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** A phone with a bad connection may send the same thing twice; it is saved once. */
trait HandlesRepeatedRequests
{
    private static int $idempotencyHours = 24;

    private function extractIdempotencyKey(Request $request): ?string
    {
        $key = $request->header('X-Idempotency-Key')
            ?? $request->input('idempotency_key')
            ?? $request->input('client_id')
            ?? data_get($request->input('data'), 'idempotency_key')
            ?? data_get($request->input('data'), 'client_id');

        if (! is_string($key) && ! is_int($key)) {
            return null;
        }

        $key = trim((string) $key);

        return $key !== '' ? mb_substr($key, 0, 128) : null;
    }

    private function idempotencyCacheKey(int $userId, string $resource, string $idempotencyKey): string
    {
        return sprintf('offline_sync:idempotency:%d:%s:%s', $userId, $resource, hash('sha256', $idempotencyKey));
    }

    /**
     * Deduplicate flaky field retries using a 24h cache-backed idempotency key
     * scoped per authenticated user and resource.
     */
    private function withIdempotency(Request $request, User $user, string $resource, callable $callback): JsonResponse
    {
        $idempotencyKey = $this->extractIdempotencyKey($request);
        if ($idempotencyKey === null) {
            return $callback();
        }

        $cacheKey = $this->idempotencyCacheKey((int) $user->id, $resource, $idempotencyKey);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && array_key_exists('body', $cached) && isset($cached['status'])) {
            return response()
                ->json($cached['body'], (int) $cached['status'])
                ->header('X-Idempotency-Replayed', 'true');
        }

        /** @var JsonResponse $response */
        $response = $callback();

        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            Cache::put($cacheKey, [
                'status' => $response->getStatusCode(),
                'body' => json_decode($response->getContent(), true),
            ], now()->addHours(self::$idempotencyHours));
        }

        return $response;
    }
}
