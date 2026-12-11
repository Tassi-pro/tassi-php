<?php

declare(strict_types=1);

namespace Tassi;

use Http\Discovery\Psr17FactoryDiscovery;
use Tassi\Http\HttpClientFactory;
use Tassi\Http\HttpTransport;
use Tassi\Service\Wallet;
use Tassi\Service\Labels;
use Tassi\Service\PickupPoints;
use Tassi\Service\Rates;
use Tassi\Service\Shipments;
use Tassi\Service\Tracking;
use Tassi\Service\WebhookEndpoints;

/**
 * Entry point. One client per merchant account, no global state.
 */
final class TassiClient
{
    // Sent in the User-Agent. Bump it in the release PR, before tagging.
    public const VERSION = '0.2.0';

    /** Only secret keys can call the API. */
    public const SECRET_KEY_PREFIX = 'tassi_sec_';

    public const DEFAULT_TIMEOUT = 10.0;
    public const DEFAULT_MAX_RETRIES = 2;

    /** Aliases of Environment::SANDBOX and Environment::PRODUCTION. */
    public const ENV_SANDBOX = Environment::SANDBOX;
    public const ENV_PRODUCTION = Environment::PRODUCTION;

    // The API URL is internal: integrators pick an environment.
    private const SANDBOX_URL = 'https://sandbox-api.tassi.pro';
    private const PRODUCTION_URL = 'https://api.tassi.pro';

    private const ENVIRONMENTS = [
        Environment::SANDBOX => self::SANDBOX_URL,
        Environment::PRODUCTION => self::PRODUCTION_URL,
    ];

    /** Secret key format: prefix, then URL-safe characters. */
    private const SECRET_KEY_PATTERN = '/^tassi_sec_[A-Za-z0-9_-]+$/';

    private const DEFAULT_OPTIONS = [
        'environment' => Environment::SANDBOX,
        // Internal override (Tassi staging, tests). Integrators pick `environment` instead.
        'base_url' => null,
        'timeout' => self::DEFAULT_TIMEOUT,
        'http_client' => null,
        'request_factory' => null,
        'stream_factory' => null,
        'user_agent_suffix' => null,
        'max_retries' => self::DEFAULT_MAX_RETRIES,
        'sleeper' => null,
    ];

    public readonly Wallet $wallet;
    public readonly PickupPoints $pickupPoints;
    public readonly Rates $rates;
    public readonly Shipments $shipments;
    public readonly Labels $labels;
    public readonly Tracking $tracking;
    public readonly WebhookEndpoints $webhookEndpoints;

    private readonly HttpTransport $transport;

    /**
     * @param string $apiKey Secret key tassi_sec_…, read it from the environment.
     * @param array{
     *     environment?: 'sandbox'|'production',
     *     timeout?: float,
     *     max_retries?: int,
     *     user_agent_suffix?: string|null,
     *     http_client?: \Psr\Http\Client\ClientInterface|null,
     *     request_factory?: \Psr\Http\Message\RequestFactoryInterface|null,
     *     stream_factory?: \Psr\Http\Message\StreamFactoryInterface|null,
     *     base_url?: string|null,
     *     sleeper?: callable(float): void|null,
     * } $options environment defaults to "sandbox", timeout to 10 seconds, max_retries to 2.
     *           http_client is any PSR-18 client (found automatically if omitted); you set its timeout.
     *           base_url and sleeper are internal (Tassi staging, tests).
     */
    public function __construct(string $apiKey, array $options = [])
    {
        // A typo in an option name must not go unnoticed.
        $unknown = array_diff_key($options, self::DEFAULT_OPTIONS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('Unknown option(s): ' . implode(', ', array_keys($unknown)));
        }
        $options += self::DEFAULT_OPTIONS;

        $apiKey = trim($apiKey);
        if (!preg_match(self::SECRET_KEY_PATTERN, $apiKey)) {
            throw new \InvalidArgumentException(
                'Invalid API key: only a "tassi_sec_…" secret key is accepted.'
            );
        }

        $environment = $options['environment'];
        if (!is_string($environment) || !isset(self::ENVIRONMENTS[$environment])) {
            throw new \InvalidArgumentException('environment must be "sandbox" or "production".');
        }

        $baseUrl = rtrim((string) ($options['base_url'] ?? self::ENVIRONMENTS[$environment]), '/');
        if (parse_url($baseUrl, PHP_URL_SCHEME) !== 'https' || !is_string(parse_url($baseUrl, PHP_URL_HOST))) {
            throw new \InvalidArgumentException('base_url must be an https URL.');
        }

        $timeout = (float) $options['timeout'];
        if ($timeout <= 0) {
            throw new \InvalidArgumentException('timeout must be positive.');
        }

        $maxRetries = (int) $options['max_retries'];
        if ($maxRetries < 0) {
            throw new \InvalidArgumentException('max_retries cannot be negative.');
        }

        $userAgent = 'tassi-php/' . self::VERSION . ' PHP/' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        if (!empty($options['user_agent_suffix'])) {
            $userAgent .= ' ' . $options['user_agent_suffix'];
        }

        $this->transport = new HttpTransport(
            apiKey: $apiKey,
            baseUrl: $baseUrl,
            httpClient: $options['http_client'] ?? HttpClientFactory::createClient($timeout),
            requestFactory: $options['request_factory'] ?? Psr17FactoryDiscovery::findRequestFactory(),
            streamFactory: $options['stream_factory'] ?? Psr17FactoryDiscovery::findStreamFactory(),
            userAgent: $userAgent,
            maxRetries: $maxRetries,
            sleeper: $options['sleeper'],
        );

        $this->wallet = new Wallet($this->transport);
        $this->pickupPoints = new PickupPoints($this->transport);
        $this->rates = new Rates($this->transport);
        $this->shipments = new Shipments($this->transport);
        $this->labels = new Labels($this->transport);
        $this->tracking = new Tracking($this->transport);
        $this->webhookEndpoints = new WebhookEndpoints($this->transport);
    }

    /**
     * Direct call to an operation the library does not expose yet.
     *
     * @param array<string, scalar|null> $query
     * @param array<mixed>|null          $body
     * @param string|null $idempotencyKey Makes a write retryable. Not generated here: pass one for POST.
     *
     * @return array<mixed>
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?string $idempotencyKey = null,
    ): array {
        if ($idempotencyKey !== null) {
            IdempotencyKey::check($idempotencyKey);
        }

        return $this->transport->request(
            strtoupper($method),
            '/' . ltrim($path, '/'),
            $query,
            $body,
            $idempotencyKey,
        );
    }
}
