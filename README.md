# tassi-php

Official PHP library for the [Tassi logistics API](https://docs.tassi.pro). Install with `composer require tassi/tassi-php symfony/http-client nyholm/psr7` (PHP 8.1+). Any PSR-18 client with PSR-7/PSR-17 works; an installed one is found automatically.

## Client

Use your secret key (`tassi_sec_…`), from your server only.
```php
use Tassi\Environment;
use Tassi\TassiClient;
$tassi = new TassiClient(getenv('TASSI_API_KEY'), [
    'environment' => Environment::SANDBOX, // default; or Environment::PRODUCTION
    'timeout' => 10,                       // seconds
    'max_retries' => 2,
    'user_agent_suffix' => 'my-shop/1.0',
    'http_client' => $psr18Client,         // your own PSR-18 client (set its timeout yourself)
]);
```

## Order flow

```php
use Tassi\Currency;
use Tassi\IdempotencyKey;
use Tassi\OptionType;
use Tassi\Service\Shipments;

// 1. Rates at checkout (show customers `total_price`: the exact amount held, commission included)
$rates = $tassi->rates->get([
    'pickup_point_id' => 109,
    'destination' => ['latitude' => 9.3514, 'longitude' => 2.6305, 'city' => 'Parakou', 'country_code' => 'BJ'],
    'package' => ['weight' => 1.2, 'dimensions' => '20x15x10'],
]);

// 2. Create the shipment; the key comes from the order, so a retry never duplicates it
$created = $tassi->shipments->create([
    'pickup_point_id' => 109,
    'customer' => ['firstname' => 'Awa', 'lastname' => 'Diallo', 'email' => 'awa@example.com', 'phone_number' => '97000000', 'address' => 'Carrefour Banikanni'], // all five are required
    'package' => [
        'weight' => 1.2,
        'currency' => Currency::EUR,
        'items' => [['description' => 'Cloth', 'quantity' => 2, 'unit_value' => 15]],
    ],
], IdempotencyKey::forOrder('1042', 'create'), international: $rates['international']);

// 3. Confirm the chosen option: the funds are held on your wallet
$option = Shipments::findOption($created, OptionType::ECONOMY);
$tassi->shipments->confirm($option['route']['id'], IdempotencyKey::forOrder('1042', 'confirm'));
```

Resources: `rates`, `shipments`, `labels`, `tracking`, `pickupPoints`, `webhookEndpoints`, `wallet`, plus `request()` for endpoints not covered yet.

Helpers: `Amount` (amounts are decimal strings, never floats), `IdempotencyKey`, and constants such as `OptionType`, `PackageStatus`, `LabelStatus`, `WalletMovementType`, `Currency`.

## Errors and retries

Everything extends `TassiException`. `ApiException` has one subclass per status and exposes `getStatusCode()`, `getMessages()`, `getErrors()`, `getResponseBody()` and `isTemporary()`. `InvalidParametersException` is thrown before the call, with every problem in `getProblems()`. `NetworkException` means no answer after the retries.

Every create, confirm, cancel and rollSecret call (pickup points and webhook endpoints included) sends an Idempotency-Key, random unless you pass one. Network errors, 429 and 5xx are retried; writes only with a key.

## Webhooks

```php
use Tassi\Exception\SignatureVerificationException;
use Tassi\Webhook;

try {
    $event = Webhook::constructEvent(
        file_get_contents('php://input'),       // raw body, before json_decode
        $_SERVER['HTTP_TASSI_SIGNATURE'] ?? '',
        getenv('TASSI_WEBHOOK_SECRET'),         // during a rotation: [$old, $new]
    );
} catch (SignatureVerificationException) {
    http_response_code(400);
    exit;
}
```

Full reference: <https://docs.tassi.pro>. MIT license.
