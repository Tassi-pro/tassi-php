<?php

declare(strict_types=1);

namespace Tassi\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Tassi\Exception\ApiException;
use Tassi\Exception\NetworkException;
use Tassi\Exception\TassiException;

/**
 * Sends requests to the Tassi API.
 *
 * @internal
 */
final class HttpTransport
{
    /** Backoff between retries: 0.5 s, 1 s, 2 s… capped at 8 s, ±20 % jitter. */
    private const BACKOFF_BASE_SECONDS = 0.5;
    private const BACKOFF_MAX_SECONDS = 8.0;
    private const BACKOFF_JITTER = 0.2;
    /** Upper bound for any wait, including a server-sent Retry-After. */
    private const MAX_WAIT_SECONDS = 30.0;

    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    /** @var callable(float): void */
    private $sleeper;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly string $userAgent,
        private readonly int $maxRetries = 0,
        ?callable $sleeper = null,
    ) {
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            usleep((int) ($seconds * 1_000_000));
        };
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<mixed>|null          $body
     * @param bool|null $retryable True if the call can be safely replayed.
     *                             Default: GET, or a write with an Idempotency-Key.
     *
     * @return array<mixed>
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?string $idempotencyKey = null,
        bool $authenticated = true,
        ?bool $retryable = null,
    ): array {
        $retryable ??= $method === 'GET' || $idempotencyKey !== null;
        $request = $this->buildRequest($method, $path, $query, $body, $idempotencyKey, $authenticated);

        $attempt = 0;
        while (true) {
            $attempt++;
            $canRetry = $retryable && $attempt <= $this->maxRetries;

            try {
                $response = $this->httpClient->sendRequest($request);
            } catch (NetworkExceptionInterface $e) {
                // Only transport failures (timeout, DNS, connection reset) are worth retrying.
                if ($canRetry) {
                    $this->wait($attempt, null);
                    continue;
                }
                throw new NetworkException('Could not reach the Tassi API: ' . $e->getMessage(), 0, $e);
            } catch (ClientExceptionInterface $e) {
                // Malformed request, too many redirects…: sending it again would fail the same way.
                throw new TassiException('Request rejected by the HTTP client: ' . $e->getMessage(), 0, $e);
            }

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return $this->decode($response);
            }

            // A retried DELETE that answers 404 means an earlier attempt already deleted the
            // resource and only its response was lost.
            if ($status === 404 && $method === 'DELETE' && $attempt > 1) {
                return [];
            }

            // 409 = same Idempotency-Key still in progress: worth waiting for, but only then.
            $retryableStatus = in_array($status, self::RETRYABLE_STATUSES, true)
                || ($status === 409 && $idempotencyKey !== null);
            if ($canRetry && $retryableStatus) {
                $this->wait($attempt, $response);
                continue;
            }

            throw ApiException::fromResponse($status, (string) $response->getBody(), $idempotencyKey !== null);
        }
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<mixed>|null          $body
     */
    private function buildRequest(
        string $method,
        string $path,
        array $query,
        ?array $body,
        ?string $idempotencyKey,
        bool $authenticated,
    ): RequestInterface {
        $query = array_filter($query, static fn ($value) => $value !== null);
        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $request = $this->requestFactory->createRequest($method, $url)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', $this->userAgent);

        if ($authenticated) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $this->apiKey);
        }
        if ($idempotencyKey !== null) {
            $request = $request->withHeader('Idempotency-Key', $idempotencyKey);
        }

        if ($body !== null) {
            try {
                $json = json_encode(
                    $body,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
                );
            } catch (\JsonException $e) {
                throw new TassiException('Request body could not be encoded as JSON: ' . $e->getMessage(), 0, $e);
            }
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }

        return $request;
    }

    /** @return array<mixed> */
    private function decode(ResponseInterface $response): array
    {
        $raw = (string) $response->getBody();
        if (trim($raw) === '') {
            return [];
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new TassiException('Unreadable API response (invalid JSON): ' . $e->getMessage(), 0, $e);
        }

        return is_array($data) ? $data : ['value' => $data];
    }

    private function wait(int $attempt, ?ResponseInterface $response): void
    {
        $delay = null;
        if ($response !== null && ctype_digit($response->getHeaderLine('Retry-After'))) {
            $delay = (float) $response->getHeaderLine('Retry-After');
        }
        $jitter = 1 - self::BACKOFF_JITTER + mt_rand() / mt_getrandmax() * 2 * self::BACKOFF_JITTER;
        $delay ??= min(self::BACKOFF_MAX_SECONDS, self::BACKOFF_BASE_SECONDS * 2 ** ($attempt - 1)) * $jitter;

        ($this->sleeper)(min($delay, self::MAX_WAIT_SECONDS));
    }
}
