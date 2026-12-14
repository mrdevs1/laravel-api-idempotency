
<?php

namespace Tests\Feature;

use App\Http\Middleware\IdempotencyMiddleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class IdempotencyMiddlewareTest extends TestCase
{
    protected static int $executionCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);

        Cache::store('array')->flush();

        self::$executionCount = 0;

        Route::post('/idempotency-test', function () {
            self::$executionCount++;

            return response()->json([
                'execution' => self::$executionCount,
            ]);
        })->middleware(IdempotencyMiddleware::class);
    }

    public function test_first_request_is_processed(): void
    {
        $response = $this->postJson(
            '/idempotency-test',
            ['amount' => 100],
            ['Idempotency-Key' => 'request-12345678']
        );

        $response->assertOk()
            ->assertJson(['execution' => 1]);

        $this->assertSame(1, self::$executionCount);
    }

    public function test_repeated_request_returns_cached_response(): void
    {
        $headers = [
            'Idempotency-Key' => 'request-12345678',
        ];

        $this->postJson(
            '/idempotency-test',
            ['amount' => 100],
            $headers
        );

        $response = $this->postJson(
            '/idempotency-test',
            ['amount' => 100],
            $headers
        );

        $response->assertOk()
            ->assertJson(['execution' => 1])
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame(1, self::$executionCount);
    }

    public function test_different_payload_with_same_key_is_rejected(): void
    {
        $headers = [
            'Idempotency-Key' => 'request-12345678',
        ];

        $this->postJson(
            '/idempotency-test',
            ['amount' => 100],
            $headers
        );

        $response = $this->postJson(
            '/idempotency-test',
            ['amount' => 200],
            $headers
        );

        $response->assertStatus(422);

        $this->assertSame(1, self::$executionCount);
    }

    public function test_missing_idempotency_key_is_rejected(): void
    {
        $response = $this->postJson(
            '/idempotency-test',
            ['amount' => 100]
        );

        $response->assertStatus(400);

        $this->assertSame(0, self::$executionCount);
    }

    public function test_invalid_idempotency_key_is_rejected(): void
    {
        $response = $this->postJson(
            '/idempotency-test',
            ['amount' => 100],
            ['Idempotency-Key' => 'short']
        );

        $response->assertStatus(400);

        $this->assertSame(0, self::$executionCount);
    }

    public function test_server_error_response_is_not_cached(): void
    {
        Route::post('/idempotency-error', function () {
            self::$executionCount++;

            return response()->json([
                'message' => 'Temporary error',
            ], 500);
        })->middleware(IdempotencyMiddleware::class);

        $headers = [
            'Idempotency-Key' => 'error-12345678',
        ];

        $this->postJson('/idempotency-error', [], $headers)
            ->assertStatus(500);

        $this->postJson('/idempotency-error', [], $headers)
            ->assertStatus(500);

        $this->assertSame(2, self::$executionCount);
    }
}
