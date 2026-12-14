
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        int $ttl = 86400,
        int $lockSeconds = 30
    ): Response {
        if (! in_array($request->method(), [
            'POST',
            'PUT',
            'PATCH',
            'DELETE',
        ], true)) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');

        if (
            ! is_string($key) ||
            ! preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $key)
        ) {
            return response()->json([
                'message' => 'A valid Idempotency-Key header is required.',
            ], 400);
        }

        if ($ttl < 1 || $lockSeconds < 1) {
            return response()->json([
                'message' => 'Invalid idempotency configuration.',
            ], 500);
        }

        $scope = $request->user()?->getAuthIdentifier()
            ?? $request->ip()
            ?? 'unknown';

        $operation = implode('|', [
            $scope,
            $request->method(),
            $request->path(),
            $key,
        ]);

        $cacheKey = 'idempotency:' . hash('sha256', $operation);

        $fingerprint = hash('sha256', implode('|', [
            $request->method(),
            $request->getRequestUri(),
            $request->getContent(),
        ]));

        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            return $this->replay($cached, $fingerprint);
        }

        $lock = Cache::lock(
            $cacheKey . ':lock',
            $lockSeconds
        );

        if (! $lock->get()) {
            return response()->json([
                'message' => 'A request with this key is already being processed.',
            ], 409);
        }

        try {
            // Check again after acquiring the lock.
            $cached = Cache::get($cacheKey);

            if ($cached !== null) {
                return $this->replay($cached, $fingerprint);
            }

            $response = $next($request);

            $content = $response->getContent();

            // Streamed responses cannot be safely replayed here.
            if ($content === false || $response->getStatusCode() >= 500) {
                return $response;
            }

            $headers = $response->headers->all();

            unset(
                $headers['set-cookie'],
                $headers['content-length'],
                $headers['transfer-encoding']
            );

            Cache::put($cacheKey, [
                'fingerprint' => $fingerprint,
                'content' => $content,
                'status' => $response->getStatusCode(),
                'headers' => $headers,
            ], $ttl);

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function replay(
        array $cached,
        string $fingerprint
    ): Response {
        if (! hash_equals(
            $cached['fingerprint'],
            $fingerprint
        )) {
            return response()->json([
                'message' => 'This idempotency key was already used with a different request.',
            ], 422);
        }

        $response = response(
            $cached['content'],
            $cached['status'],
            $cached['headers']
        );

        $response->headers->set(
            'Idempotency-Replayed',
            'true'
        );

        return $response;
    }
}
