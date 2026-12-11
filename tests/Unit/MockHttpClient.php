<?php

declare(strict_types=1);

namespace Tassi\Tests\Unit;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class MockHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface|\Throwable> */
    private array $queue = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    /** Queues a response. An array is JSON-encoded. */
    public function respond(int $status, array|string|null $body = null, array $headers = []): self
    {
        $raw = is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : (string) $body;
        $this->queue[] = new Response($status, $headers + ['Content-Type' => 'application/json'], $raw);

        return $this;
    }

    /** Queues a network failure. */
    public function failNetwork(string $message = 'Connection timed out'): self
    {
        $this->queue[] = new class ($message) extends \RuntimeException implements NetworkExceptionInterface {
            public function getRequest(): RequestInterface
            {
                throw new \LogicException('not used');
            }
        };

        return $this;
    }

    /** Queues a client-side failure that is not a network error (e.g. too many redirects). */
    public function failClient(string $message = 'Too many redirects'): self
    {
        $this->queue[] = new class ($message) extends \RuntimeException implements ClientExceptionInterface {
        };

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? throw new \LogicException('No response queued');
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    public function last(): RequestInterface
    {
        return $this->requests[array_key_last($this->requests)];
    }

    /** JSON body of the last request, decoded. */
    public function lastJson(): ?array
    {
        $body = (string) $this->last()->getBody();

        return $body === '' ? null : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }
}
