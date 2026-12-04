# tassi-php

Official PHP library for the [Tassi logistics API](https://docs.tassi.pro/en/api).

## Installation

```bash
composer require tassi/tassi-php symfony/http-client nyholm/psr7
```

Any PSR-18 HTTP client and PSR-7/PSR-17 implementation works. If your project already has one, the library finds it automatically.

## Quick start

```php
use Tassi\TassiClient;

$tassi = new TassiClient(getenv('TASSI_API_KEY'), ['environment' => TassiClient::ENV_SANDBOX]); // or ENV_PRODUCTION
```

Use your secret key (`tassi_sec_…`), read it from the environment, and call the API from your server only.

## Order flow

```php
use Tassi\Currency;
use Tassi\IdempotencyKey;
use Tassi\OptionType;
use Tassi\Service\Shipments;

$order = '1042';

// 1. Shipping rates at checkout
$rates = $tassi->rates->get([
    'pickup_point_id' => 109,
    'destination' => ['latitude' => 9.3514, 'longitude' => 2.6305, 'city' => 'Parakou', 'country_code' => 'BJ'],
    'package' => ['weight' => 1.2, 'dimensions' => '20x15x10'],
]);

// 2. Create the shipment (the idempotency key comes from the order)
$created = $tassi->shipments->create([
    'pickup_point_id' => 109,
    'customer' => [
        'firstname' => 'Awa', 'lastname' => 'Diallo', 'email' => 'awa@example.com',
        'phone_prefix' => '+229', 'phone_number' => '97000000',
        'address' => 'Carrefour Banikanni', 'city' => 'Parakou', 'country_code' => 'BJ',
    ],
    'package' => [
        'weight' => 1.2,
        'currency' => Currency::EUR,
        'order_reference' => $order,
        'items' => [['description' => 'Cloth', 'quantity' => 2, 'unit_value' => 15]],
    ],
], IdempotencyKey::forOrder($order, 'create'), international: $rates['international']);

// 3. Confirm the chosen option: the funds are held on your wallet
$option = Shipments::findOption($created, OptionType::ECONOMY);
$tassi->shipments->confirm($option['route']['id'], IdempotencyKey::forOrder($order, 'confirm'));
```

Show customers the `total_price` from `rates->get()`. It is the exact amount held, commission included.

## Webhooks

```php
use Tassi\Exception\SignatureVerificationException;
use Tassi\Webhook;

$payload = file_get_contents('php://input'); // raw body, before json_decode
$header  = $_SERVER['HTTP_TASSI_SIGNATURE'] ?? '';

try {
    $event = Webhook::constructEvent($payload, $header, getenv('TASSI_WEBHOOK_SECRET'));
} catch (SignatureVerificationException) {
    http_response_code(400);
    exit;
}
```

During a secret rotation, pass both secrets as an array.

## Constants

API values are available as constants: `OptionType`, `PackageStatus`, `LabelStatus`, `WalletMovementType`, `WebhookEndpointStatus`, `Currency`.

## Errors

All exceptions extend `Tassi\Exception\TassiException`.

| Exception | When |
|---|---|
| `InvalidParametersException` | Rejected before the call; `getProblems()` lists the issues |
| `InvalidRequestException` | HTTP 400 |
| `AuthenticationException` | HTTP 401 |
| `PermissionException` | HTTP 403 |
| `NotFoundException` | HTTP 404 |
| `ConflictException` | HTTP 409 |
| `IdempotencyException` | HTTP 409, same idempotency key still in progress |
| `UnprocessableEntityException` | HTTP 422 |
| `RateLimitException` | HTTP 429 |
| `ServerException` | HTTP 5xx, after retries |
| `NetworkException` | No response, after retries |

API exceptions expose `getStatusCode()`, `getMessages()`, `getErrors()` and `getResponseBody()`.

## Retries

Network errors, `429` and `5xx` are retried up to `max_retries` times (default 2). Writes are retried only with an idempotency key, which the library generates for you if you don't pass one.

## Requirements

PHP 8.1 or higher.

## License

MIT
