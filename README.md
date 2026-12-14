
# Laravel API Idempotency

A reusable middleware implementation for preventing duplicate API operations in Laravel applications.

It uses an idempotency key to identify repeated requests and returns the previously stored response instead of executing the same operation again.

## Features

- Prevent duplicate API operations.
- Support POST, PUT, PATCH, and DELETE requests.
- Cache successful and client-error responses.
- Detect requests with different payloads using fingerprints.
- Use atomic cache locks to prevent concurrent execution.
- Return the original response for repeated requests.
- Configurable response expiration.
- No additional package dependencies.

## Requirements

- PHP 8.3+
- Laravel 13.x
- A cache driver that supports atomic locks.

## Installation

Copy the middleware into:

`app/Http/Middleware/IdempotencyMiddleware.php`

Copy the test file into:

`tests/Feature/IdempotencyMiddlewareTest.php`

No service provider registration is required.

## Usage

### Apply middleware to an API route

```php
use App\Http\Middleware\IdempotencyMiddleware;
use Illuminate\Support\Facades\Route;

Route::post('/orders', [OrderController::class, 'store'])
    ->middleware(IdempotencyMiddleware::class);
```

### Send an idempotency key

Include an `Idempotency-Key` header in the request.

```http
POST /api/orders
Content-Type: application/json
Idempotency-Key: order-request-12345678
```

Example request body:

```json
{
    "product_id": 10,
    "quantity": 2
}
```

### Response behavior

The first request is processed normally.

A repeated request with the same key and payload receives the previously stored response.

The replayed response includes:

```http
Idempotency-Replayed: true
```

If the same key is used with a different payload, the middleware returns HTTP 422.

If another request with the same key is currently being processed, the middleware returns HTTP 409.

## Configure expiration

The default response retention period is 24 hours.

You can change the expiration and lock duration using middleware parameters:

```php
Route::post('/orders', [OrderController::class, 'store'])
    ->middleware(
        IdempotencyMiddleware::class . ':3600,30'
    );
```

In this example:

- Response retention: 3600 seconds.
- Lock duration: 30 seconds.

## Cache configuration

Laravel's atomic locks require a cache driver that supports locking.

For multiple application servers, use a shared cache backend such as Redis or a properly configured database cache.

Do not rely on the array cache driver for distributed production applications.

## Important considerations

- Generate a unique idempotency key for each new operation.
- Reuse the same key when retrying the same operation.
- Scope keys to the authenticated user or client.
- Keep the lock duration longer than the expected request processing time.
- Configure response retention according to your application's needs.
- Do not use this middleware as a replacement for database transactions or payment-provider safeguards.
- Exclude streamed responses from response caching.
- A cached response does not guarantee that an external payment provider will not process a duplicate transaction.

## Testing

Run the tests:

```bash
php artisan test --filter=IdempotencyMiddlewareTest
```

## License

MIT
